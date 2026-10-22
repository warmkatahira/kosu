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
 * ジンジャーの従業員一覧を出し、選んだ人をいまの拠点に登録する。
 * いまの拠点に登録済みの人を選ぶと、氏名をジンジャーに合わせる。
 * 他の拠点に登録済みの人は選べない（異動は管理者が従業員の編集で所属拠点を変える）。
 */
class EmployeeImportController extends Controller
{
    public function __construct(private JinjerClient $jinjer) {}

    public function index(Request $request): View
    {
        $base = $this->currentBase($request);

        try {
            $jinjerEmployees = $this->jinjer->employees();
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return view('admin.employees.import', [
                'base' => $base,
                'rows' => [],
                'error' => 'ジンジャーから従業員を取得できませんでした。時間をおいてやり直してください。',
            ]);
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

    public function store(Request $request): RedirectResponse
    {
        $base = $this->currentBase($request);

        $validated = $request->validate([
            'jinjer_ids' => ['required', 'array'],
            'jinjer_ids.*' => ['string', 'max:50'],
        ], [
            'jinjer_ids.required' => '取り込む従業員を選んでください。',
        ]);

        // 選ばれたIDはジンジャーにいる人に限る（氏名もジンジャーの値を使う）
        try {
            $jinjerEmployees = collect($this->jinjer->employees())
                ->keyBy(fn (JinjerEmployee $e) => $e->id)
                ->only($validated['jinjer_ids']);
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return back()->with('status', 'ジンジャーから従業員を取得できませんでした。時間をおいてやり直してください。');
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($jinjerEmployees, $base, &$created, &$updated, &$skipped) {
            $nextSortOrder = (int) $base->employees()->max('sort_order');

            foreach ($jinjerEmployees as $jinjerEmployee) {
                $employee = Employee::where('jinjer_employee_id', $jinjerEmployee->id)->first();

                if (! $employee) {
                    $base->employees()->create([
                        'jinjer_employee_id' => $jinjerEmployee->id,
                        'name' => $jinjerEmployee->name,
                        'sort_order' => $nextSortOrder += 10,
                        'is_active' => ! $jinjerEmployee->isRetired,
                    ]);
                    $created++;
                } elseif ($employee->base_id === $base->id) {
                    $employee->update(['name' => $jinjerEmployee->name]);
                    $updated++;
                } else {
                    $skipped++;
                }
            }
        });

        $message = "ジンジャーから取り込みました（追加 {$created} 件 ／ 氏名の更新 {$updated} 件）。";

        if ($skipped) {
            $message .= "他の拠点に登録済みの {$skipped} 件は取り込んでいません。";
        }

        return redirect()->route('admin.employees.index')->with('status', $message);
    }

    private function currentBase(Request $request): Base
    {
        return $request->attributes->get('currentBase');
    }
}
