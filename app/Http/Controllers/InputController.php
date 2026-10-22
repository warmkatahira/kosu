<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\WorkRecord;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerException;
use App\Support\Jinjer\WorkingTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 工数入力。
 * 従業員を選ぶ → ジンジャーから稼働時間を取得 → 荷主に割り振る → 確定（稼働時間を全部割り振るまで確定できない）。
 */
class InputController extends Controller
{
    public function __construct(private JinjerClient $jinjer) {}

    /** 従業員を選ぶ画面（いまの拠点の有効な従業員だけ） */
    public function index(Request $request): View
    {
        $base = $this->currentBase($request);
        $date = $this->workDate($request);

        $employees = $base->employees()->active()->ordered()->get();

        // その日に確定済みの従業員（ボタンに「確定済」を出す）
        $records = WorkRecord::whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employee_id');

        // 未入力の人を上、確定済みの人を下に分けて出す（並び順はそれぞれの中で保つ）
        [$confirmedEmployees, $pendingEmployees] = $employees->partition(fn (Employee $employee) => $records->has($employee->id));

        return view('input.index', compact('base', 'date', 'employees', 'records', 'pendingEmployees', 'confirmedEmployees'));
    }

    /**
     * 割り振り画面。
     * 確定済みの日は、一般には内容を見せるだけ（直せるのは拠点責任者・管理者）。
     */
    public function show(Request $request, Employee $employee): View
    {
        $base = $this->currentBase($request);
        $this->ensureEmployeeInBase($request, $employee, $base);
        $date = $this->workDate($request);

        $record = $this->findRecord($employee, $date);
        $canEdit = ! $record || $record->canBeEditedBy($request->user());

        $workingTime = null;
        $jinjerError = null;

        if ($canEdit) {
            try {
                $workingTime = $this->jinjer->workingTime($employee->jinjer_employee_id, $date);
            } catch (JinjerException $e) {
                Log::warning($e->getMessage());
                $jinjerError = 'ジンジャーから稼働時間を取得できませんでした。時間をおいてやり直してください。';
            }
        }

        // 確定済みの内訳にある荷主は、その後に無効になっていてもボタンに出す（直すときに消えないように）
        $recordCustomerIds = $record?->details->pluck('customer_id')->all() ?? [];
        $customers = Customer::where('base_id', $base->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $recordCustomerIds))
            ->ordered()
            ->get();

        $tabs = $base->customerTabs()->ordered()->with('customers:id')->get();

        return view('input.show', [
            'base' => $base,
            'employee' => $employee,
            'date' => $date,
            'record' => $record,
            'canEdit' => $canEdit,
            'workingTime' => $workingTime,
            'jinjerError' => $jinjerError,
            'customers' => $customers,
            'tabs' => $tabs,
            // 前回の確定内容（修正するときの初期値）。入力エラーで戻ったときは入力したものを優先する
            'allocations' => old('allocations', $record?->details->pluck('minutes', 'customer_id')->all() ?? []),
        ]);
    }

    /** 確定（割り振りの合計がジンジャーの稼働時間とぴったり同じときだけ保存する） */
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $base = $this->currentBase($request);
        $this->ensureEmployeeInBase($request, $employee, $base);
        $date = $this->workDate($request);

        $record = $this->findRecord($employee, $date);

        if ($record && ! $record->canBeEditedBy($request->user())) {
            abort(403, '確定済みの工数は拠点責任者・管理者しか修正できません。');
        }

        $allocations = $this->validatedAllocations($request, $base);

        // 稼働時間は画面から受け取らず、確定する時点でジンジャーから取り直す
        // （画面を開いたあとに打刻が直された場合や、送信内容の書き換えに備える）
        try {
            $workingTime = $this->jinjer->workingTime($employee->jinjer_employee_id, $date);
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            throw ValidationException::withMessages([
                'allocations' => 'ジンジャーから稼働時間を取得できませんでした。時間をおいてやり直してください。',
            ]);
        }

        if (! $workingTime) {
            throw ValidationException::withMessages([
                'allocations' => 'ジンジャーにこの日の退勤の打刻がありません。',
            ]);
        }

        $total = array_sum($allocations);

        if ($total !== $workingTime->workingMinutes) {
            throw ValidationException::withMessages([
                'allocations' => '割り振った時間の合計が稼働時間と一致しません。すべての時間を割り振ってください。',
            ]);
        }

        DB::transaction(fn () => $this->saveRecord($request, $employee, $base, $date, $workingTime, $allocations));

        return redirect()
            ->route('input.index', ['date' => $date->toDateString()])
            ->with('status', "{$employee->name} さんの工数を確定しました。");
    }

    /**
     * 割り振りの入力チェック。allocations[荷主ID] = 分。
     * 荷主はいまの拠点のものに限る。0分の行は送られてこない前提だが、来ても捨てる。
     *
     * @return array<int, int> 荷主ID => 分
     */
    private function validatedAllocations(Request $request, Base $base): array
    {
        $request->validate([
            'allocations' => ['required', 'array'],
            'allocations.*' => ['required', 'integer', 'min:0', 'max:1440'],
        ], [
            'allocations.required' => '荷主に時間を割り振ってください。',
        ], [
            'allocations.*' => '時間',
        ]);

        $allocations = collect($request->input('allocations'))
            ->mapWithKeys(fn ($minutes, $customerId) => [(int) $customerId => (int) $minutes])
            ->filter(fn (int $minutes) => $minutes > 0);

        if ($allocations->isEmpty()) {
            throw ValidationException::withMessages(['allocations' => '荷主に時間を割り振ってください。']);
        }

        $validCount = Customer::where('base_id', $base->id)->whereIn('id', $allocations->keys())->count();

        if ($validCount !== $allocations->count()) {
            throw ValidationException::withMessages(['allocations' => 'この拠点の荷主ではないものが含まれています。']);
        }

        return $allocations->all();
    }

    /**
     * 実績と内訳を保存する。修正のときは内訳を入れ替える。
     *
     * @param  array<int, int>  $allocations
     */
    private function saveRecord(Request $request, Employee $employee, Base $base, CarbonImmutable $date, WorkingTime $workingTime, array $allocations): void
    {
        $record = WorkRecord::updateOrCreate(
            ['employee_id' => $employee->id, 'work_date' => $date->toDateString()],
            [
                'base_id' => $base->id,
                'attended_at' => $workingTime->attendedAt,
                'left_at' => $workingTime->leftAt,
                'break_minutes' => $workingTime->breakMinutes,
                'working_minutes' => $workingTime->workingMinutes,
                'confirmed_by' => $request->user()->id,
                'confirmed_at' => now(),
            ],
        );

        $record->details()->delete();
        $record->details()->createMany(
            collect($allocations)->map(fn (int $minutes, int $customerId) => [
                'customer_id' => $customerId,
                'minutes' => $minutes,
            ])->values()->all(),
        );
    }

    private function findRecord(Employee $employee, CarbonImmutable $date): ?WorkRecord
    {
        return WorkRecord::with('details', 'confirmedBy')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $date)
            ->first();
    }

    /** 対象日（省略時は今日。未来の日は選べない） */
    private function workDate(Request $request): CarbonImmutable
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], ['date' => '日付']);

        return CarbonImmutable::parse($validated['date'] ?? today())->startOfDay();
    }

    private function currentBase(Request $request): Base
    {
        return $request->attributes->get('currentBase');
    }

    /**
     * 他の拠点の従業員は開けない。
     * 無効な従業員も開けないが、拠点責任者・管理者は過去の実績を直せるように開ける。
     */
    private function ensureEmployeeInBase(Request $request, Employee $employee, Base $base): void
    {
        abort_unless($employee->base_id === $base->id, 404);
        abort_unless($employee->is_active || $request->user()->canManageBase(), 404);
    }
}
