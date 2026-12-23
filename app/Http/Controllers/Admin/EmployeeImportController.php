<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\Employee;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerEmployee;
use App\Support\Jinjer\JinjerException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * ジンジャーから従業員を取り込む（拠点責任者・管理者）。
 *
 * 登録先は、ジンジャーの所属の勤務地と同じ拠点（勤務地IDで突き合わせる）。
 * 一覧にはいまの拠点の勤務地の人だけを出し、選んだ人を登録する。登録済みの人は氏名を合わせ、
 * 他の拠点に登録済みの人（ジンジャーで異動した人）は所属をいまの拠点へ移す。
 * 管理者は、全拠点の従業員をまとめて取り込める。
 */
class EmployeeImportController extends Controller
{
    private const FETCH_ERROR = 'ジンジャーから従業員を取得できませんでした。時間をおいてやり直してください。';

    public function __construct(private JinjerClient $jinjer) {}

    public function index(Request $request): View
    {
        $base = $this->currentBase($request);

        if ($base->jinjer_work_location_id === null) {
            return view('admin.employees.import', [
                'base' => $base,
                'rows' => [],
                'error' => $base->name.' にジンジャーの勤務地IDが設定されていないため、取り込めません。管理者が勤務地マスタで「ジンジャーから取り込む」を行ってください。',
            ]);
        }

        try {
            $jinjerEmployees = $this->jinjerEmployeesOf($base);
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return view('admin.employees.import', ['base' => $base, 'rows' => [], 'error' => self::FETCH_ERROR]);
        }

        $registered = Employee::with('base')
            ->whereIn('jinjer_employee_id', array_map(fn (JinjerEmployee $e) => $e->id, $jinjerEmployees))
            ->get()
            ->keyBy('jinjer_employee_id');

        $rows = array_map(fn (JinjerEmployee $jinjerEmployee) => [
            'jinjer' => $jinjerEmployee,
            'employee' => $registered->get($jinjerEmployee->id),
        ], $jinjerEmployees);

        return view('admin.employees.import', ['base' => $base, 'rows' => $rows, 'error' => null]);
    }

    /** 選んだ人をいまの拠点に取り込む */
    public function store(Request $request): RedirectResponse
    {
        $base = $this->currentBase($request);

        $validated = $request->validate([
            'jinjer_ids' => ['required', 'array'],
            'jinjer_ids.*' => ['string', 'max:50'],
        ], [
            'jinjer_ids.required' => '取り込む従業員を選んでください。',
        ]);

        // 選ばれたIDは、ジンジャーでこの拠点の勤務地にいる人に限る（氏名もジンジャーの値を使う）
        try {
            $jinjerEmployees = array_filter(
                $this->jinjerEmployeesOf($base),
                fn (JinjerEmployee $e) => in_array($e->id, $validated['jinjer_ids'], true),
            );
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return back()->with('status', self::FETCH_ERROR);
        }

        $counts = ['created' => 0, 'updated' => 0, 'moved' => 0];

        DB::transaction(function () use ($jinjerEmployees, $base, &$counts) {
            foreach ($jinjerEmployees as $jinjerEmployee) {
                $counts[$this->import($jinjerEmployee, $base)]++;
            }
        });

        return redirect()->route('admin.employees.index')->with('status', $this->message($counts));
    }

    /** 全拠点の従業員を、それぞれの勤務地の拠点に取り込む（管理者のみ）。未登録の退職者は取り込まない */
    public function storeAll(): RedirectResponse
    {
        try {
            $jinjerEmployees = $this->jinjer->employees();
            $workLocations = $this->jinjer->employeeWorkLocations();
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return back()->with('status', self::FETCH_ERROR);
        }

        $bases = Base::whereNotNull('jinjer_work_location_id')->get()->keyBy('jinjer_work_location_id');
        $registeredIds = Employee::pluck('jinjer_employee_id')->flip();
        $counts = ['created' => 0, 'updated' => 0, 'moved' => 0];
        $unassigned = 0;

        DB::transaction(function () use ($jinjerEmployees, $workLocations, $bases, $registeredIds, &$counts, &$unassigned) {
            foreach ($jinjerEmployees as $jinjerEmployee) {
                if ($jinjerEmployee->isRetired && ! $registeredIds->has($jinjerEmployee->id)) {
                    continue;
                }

                $base = $bases->get(($workLocations[$jinjerEmployee->id] ?? null)?->id);

                if (! $base) {
                    $unassigned++;

                    continue;
                }

                $counts[$this->import($jinjerEmployee, $base)]++;
            }
        });

        $message = $this->message($counts);

        if ($unassigned) {
            $message .= "勤務地が未選択か、勤務地マスタに無い {$unassigned} 件は取り込んでいません。";
        }

        return redirect()->route('admin.employees.index')->with('status', $message);
    }

    /**
     * 1人を拠点に登録する。登録済みなら氏名と所属を合わせる。
     *
     * @return 'created'|'updated'|'moved'
     */
    private function import(JinjerEmployee $jinjerEmployee, Base $base): string
    {
        $employee = Employee::where('jinjer_employee_id', $jinjerEmployee->id)->first();

        if (! $employee) {
            $base->employees()->create([
                'jinjer_employee_id' => $jinjerEmployee->id,
                'name' => $jinjerEmployee->name,
                'is_active' => ! $jinjerEmployee->isRetired,
            ]);

            return 'created';
        }

        $isMoved = $employee->base_id !== $base->id;
        $employee->update(['name' => $jinjerEmployee->name, 'base_id' => $base->id]);

        return $isMoved ? 'moved' : 'updated';
    }

    /**
     * ジンジャーの勤務地がこの拠点の従業員。
     *
     * @return array<int, JinjerEmployee>
     *
     * @throws JinjerException
     */
    private function jinjerEmployeesOf(Base $base): array
    {
        if ($base->jinjer_work_location_id === null) {
            return [];
        }

        $workLocations = $this->jinjer->employeeWorkLocations();

        return array_values(array_filter(
            $this->jinjer->employees(),
            fn (JinjerEmployee $e) => ($workLocations[$e->id] ?? null)?->id === $base->jinjer_work_location_id,
        ));
    }

    /** @param  array{created: int, updated: int, moved: int}  $counts */
    private function message(array $counts): string
    {
        return "ジンジャーから取り込みました（追加 {$counts['created']} 件 ／ 異動 {$counts['moved']} 件 ／ 登録済み {$counts['updated']} 件）。";
    }

    private function currentBase(Request $request): Base
    {
        return $request->attributes->get('currentBase');
    }
}
