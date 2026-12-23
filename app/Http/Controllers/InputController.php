<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\WorkRecord;
use App\Models\WorkRecordDetail;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerException;
use App\Support\Jinjer\WorkingTime;
use App\Support\Minutes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 工数入力。
 * 従業員を選ぶ → ジンジャーから稼働時間を取得（スケジュールに合わせてまるめる） → 残業した人は残業時間を追加 → 荷主に割り振る → 確定（稼働時間を全部割り振るまで確定できない）。
 * 他の拠点へ応援に行った時間は、「応援」タブで応援先の拠点に割り振る。
 *
 * 工数がつく拠点（work_records.base_id）は、その日の打刻の勤務地の拠点（勤務地IDを設定した拠点）。
 * 勤務地の拠点が無いときは、いまの拠点。異動の前の日を異動の後に入れても、異動の前の拠点につく。
 * 荷主・タブ・応援先も、工数がつく拠点のものを出す。
 */
class InputController extends Controller
{
    public function __construct(private JinjerClient $jinjer) {}

    /** 従業員を選ぶ画面（いまの拠点の、工数入力が必要な従業員だけ） */
    public function index(Request $request): View
    {
        $base = $this->currentBase($request);
        $date = $this->workDate($request);

        $employees = $base->employees()->requiresWorkInput()->ordered()->get();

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
        $date = $this->workDate($request);
        $record = $this->findRecord($employee, $date);
        $this->ensureEmployeeInBase($request, $employee, $base, $record);

        $canEdit = ! $record || $record->canBeEditedBy($request->user());

        $workingTime = null;
        $jinjerError = null;

        if ($canEdit) {
            try {
                $workingTime = $this->jinjer->workingTime($employee->jinjer_employee_id, $date);
            } catch (JinjerException $e) {
                Log::warning($e->getMessage());
                $jinjerError = '勤怠管理システムから稼働時間を取得できませんでした。時間をおいてやり直してください。';
            }
        }

        // 工数がつく拠点（その日の打刻の勤務地の拠点）。荷主・タブ・応援先はこの拠点のものを出す
        $recordBase = $workingTime
            ? $this->recordBase($base, $workingTime)
            : ($record?->base ?? $base);

        // 確定済みの内訳にある荷主は、その後に無効になっていてもボタンに出す（直すときに消えないように）
        $recordCustomerIds = $record?->details->pluck('customer_id')->all() ?? [];
        $customers = Customer::where('base_id', $recordBase->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $recordCustomerIds))
            ->ordered()
            ->get();

        $tabs = $recordBase->customerTabs()->ordered()->with('customers:id')->get();

        // 応援先（工数がつく拠点以外の有効な拠点）。確定済みの内訳にある拠点は、その後に無効になっていても出す
        $recordSupportBaseIds = $record?->details->pluck('support_base_id')->filter()->all() ?? [];
        $supportBases = Base::where('id', '!=', $recordBase->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $recordSupportBaseIds))
            ->ordered()
            ->get();

        return view('input.show', [
            'base' => $base,
            'recordBase' => $recordBase,
            'employee' => $employee,
            'date' => $date,
            'record' => $record,
            'canEdit' => $canEdit,
            'workingTime' => $workingTime,
            'jinjerError' => $jinjerError,
            'customers' => $customers,
            'tabs' => $tabs,
            'supportBases' => $supportBases,
            'allocations' => $this->initialAllocations($record),
            'overtimeMinutes' => $workingTime ? $this->initialOvertime($record, $workingTime) : 0,
        ]);
    }

    /** 確定（割り振りの合計が稼働時間＋追加した残業とぴったり同じときだけ保存する） */
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $base = $this->currentBase($request);
        $date = $this->workDate($request);
        $record = $this->findRecord($employee, $date);
        $this->ensureEmployeeInBase($request, $employee, $base, $record);

        if ($record && ! $record->canBeEditedBy($request->user())) {
            abort(403, '確定済みの工数は拠点責任者・管理者しか修正できません。');
        }

        $request->validate([
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['required', 'integer', 'min:0', 'max:1440'],
            'supports' => ['nullable', 'array'],
            'supports.*' => ['required', 'integer', 'min:0', 'max:1440'],
            'overtime_minutes' => ['nullable', 'integer', 'min:0', 'multiple_of:'.WorkingTime::OVERTIME_UNIT_MINUTES],
        ], [], [
            'allocations.*' => '時間',
            'supports.*' => '時間',
            'overtime_minutes' => '残業時間',
        ]);

        // 稼働時間は画面から受け取らず、確定する時点でジンジャーから取り直す
        // （画面を開いたあとに打刻が直された場合や、送信内容の書き換えに備える）
        try {
            $workingTime = $this->jinjer->workingTime($employee->jinjer_employee_id, $date);
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            throw ValidationException::withMessages([
                'allocations' => '勤怠管理システムから稼働時間を取得できませんでした。時間をおいてやり直してください。',
            ]);
        }

        if (! $workingTime) {
            throw ValidationException::withMessages([
                'allocations' => '勤怠管理システムにこの日の退勤の打刻がありません。',
            ]);
        }

        $overtimeMinutes = $request->integer('overtime_minutes');

        if ($overtimeMinutes > $workingTime->maxOvertimeMinutes()) {
            throw ValidationException::withMessages([
                'overtime_minutes' => '残業時間は、打刻の範囲内（'.Minutes::japanese($workingTime->maxOvertimeMinutes()).'まで）で追加してください。',
            ]);
        }

        // 荷主・応援先は、工数がつく拠点（その日の打刻の勤務地の拠点）で確かめる
        $recordBase = $this->recordBase($base, $workingTime);
        [$allocations, $supports] = $this->validatedAllocations($request, $recordBase);

        $total = array_sum($allocations) + array_sum($supports);

        if ($total !== $workingTime->workingMinutes + $overtimeMinutes) {
            throw ValidationException::withMessages([
                'allocations' => '割り振った時間の合計が稼働時間と一致しません。すべての時間を割り振ってください。',
            ]);
        }

        DB::transaction(fn () => $this->saveRecord($request, $employee, $recordBase, $date, $workingTime, $overtimeMinutes, $allocations, $supports));

        return redirect()
            ->route('input.index', ['date' => $date->toDateString()])
            ->with('status', "{$employee->name} さんの工数を確定しました。");
    }

    /**
     * 割り振りの入力チェック。allocations[荷主ID] = 分、supports[応援先の拠点ID] = 分（形のチェックは済んでいる前提）。
     * 荷主は工数がつく拠点のもの、応援先はそれ以外の拠点に限る。0分の行は送られてこない前提だが、来ても捨てる。
     *
     * @return array{0: array<int, int>, 1: array<int, int>} [荷主ID => 分, 応援先の拠点ID => 分]
     */
    private function validatedAllocations(Request $request, Base $base): array
    {
        $toMinutes = fn (string $field) => collect($request->input($field, []))
            ->mapWithKeys(fn ($minutes, $id) => [(int) $id => (int) $minutes])
            ->filter(fn (int $minutes) => $minutes > 0);

        $allocations = $toMinutes('allocations');
        $supports = $toMinutes('supports');

        if ($allocations->isEmpty() && $supports->isEmpty()) {
            throw ValidationException::withMessages(['allocations' => '荷主に時間を割り振ってください。']);
        }

        $validCount = Customer::where('base_id', $base->id)->whereIn('id', $allocations->keys())->count();

        if ($validCount !== $allocations->count()) {
            throw ValidationException::withMessages(['allocations' => 'この拠点の荷主ではないものが含まれています。']);
        }

        $validSupportCount = Base::where('id', '!=', $base->id)->whereIn('id', $supports->keys())->count();

        if ($validSupportCount !== $supports->count()) {
            throw ValidationException::withMessages(['allocations' => '応援先に選べない拠点が含まれています。']);
        }

        return [$allocations->all(), $supports->all()];
    }

    /**
     * 割り振りの初期値（キーは荷主が c:ID、応援が b:ID）。
     * 入力エラーで戻ったときは入力したもの、そうでなければ前回の確定内容（修正するとき）。
     *
     * @return array<string, int>
     */
    private function initialAllocations(?WorkRecord $record): array
    {
        if (old('allocations') !== null || old('supports') !== null) {
            return collect(old('allocations', []))->mapWithKeys(fn ($minutes, $id) => ["c:{$id}" => (int) $minutes])
                ->merge(collect(old('supports', []))->mapWithKeys(fn ($minutes, $id) => ["b:{$id}" => (int) $minutes]))
                ->all();
        }

        return $record?->details->mapWithKeys(fn (WorkRecordDetail $detail) => [$detail->allocationKey() => $detail->minutes])->all() ?? [];
    }

    /**
     * 追加した残業の初期値（分）。入力エラーで戻ったときは入力したもの、そうでなければ前回の確定内容。
     * 打刻が直されて上限が下がったときは、上限までにする。
     */
    private function initialOvertime(?WorkRecord $record, WorkingTime $workingTime): int
    {
        $minutes = (int) old('overtime_minutes', $record?->overtime_minutes ?? 0);

        return max(0, min($minutes, $workingTime->maxOvertimeMinutes()));
    }

    /**
     * 実績と内訳を保存する。修正のときは内訳を入れ替える。
     *
     * @param  array<int, int>  $allocations  荷主ID => 分
     * @param  array<int, int>  $supports  応援先の拠点ID => 分
     */
    private function saveRecord(Request $request, Employee $employee, Base $base, CarbonImmutable $date, WorkingTime $workingTime, int $overtimeMinutes, array $allocations, array $supports): void
    {
        $record = WorkRecord::updateOrCreate(
            ['employee_id' => $employee->id, 'work_date' => $date->toDateString()],
            [
                'base_id' => $base->id,
                'attended_at' => $workingTime->attendedAt,
                'left_at' => $workingTime->leftAt,
                'break_minutes' => $workingTime->breakMinutes,
                'working_minutes' => $workingTime->workingMinutes + $overtimeMinutes,
                'overtime_minutes' => $overtimeMinutes,
                'confirmed_by' => $request->user()->id,
                'confirmed_at' => now(),
            ],
        );

        $record->details()->delete();
        $record->details()->createMany([
            ...collect($allocations)->map(fn (int $minutes, int $customerId) => [
                'customer_id' => $customerId,
                'minutes' => $minutes,
            ])->values(),
            ...collect($supports)->map(fn (int $minutes, int $baseId) => [
                'support_base_id' => $baseId,
                'minutes' => $minutes,
            ])->values(),
        ]);
    }

    private function findRecord(Employee $employee, CarbonImmutable $date): ?WorkRecord
    {
        return WorkRecord::with('details.supportBase', 'confirmedBy', 'base')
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
     * 工数がつく拠点。その日の打刻の勤務地に勤務地IDを設定した拠点があればその拠点、無ければいまの拠点。
     * 応援に行った日も打刻の勤務地は所属のままなので、応援先の拠点にはならない。
     */
    private function recordBase(Base $base, WorkingTime $workingTime): Base
    {
        if ($workingTime->storeId === null) {
            return $base;
        }

        return Base::where('jinjer_store_id', $workingTime->storeId)->first() ?? $base;
    }

    /**
     * 他の拠点の従業員は開けない。
     * ただし、その日の工数がこの拠点についているときは開ける（異動した人の、異動の前の工数を直すため。直せるのは拠点責任者・管理者）。
     * 無効な従業員も開けないが、拠点責任者・管理者は過去の実績を直せるように開ける。
     */
    private function ensureEmployeeInBase(Request $request, Employee $employee, Base $base, ?WorkRecord $record): void
    {
        $recordInBase = $record && $record->base_id === $base->id && $request->user()->canManageBase();

        abort_unless($employee->base_id === $base->id || $recordInBase, 404);
        abort_unless($employee->is_active || $request->user()->canManageBase(), 404);
    }
}
