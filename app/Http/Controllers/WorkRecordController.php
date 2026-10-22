<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\WorkRecord;
use App\Models\WorkRecordDetail;
use App\Support\Minutes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 工数実績の確認（拠点責任者・管理者）。月ごと（日でも絞り込める）の一覧・荷主別の集計・CSV出力・確定の取消。
 * 修正は工数入力の画面（input.show）で行う。
 */
class WorkRecordController extends Controller
{
    public function index(Request $request): View
    {
        $base = $request->attributes->get('currentBase');
        [$month, $day, $employeeId] = $this->filters($request);

        $records = $this->recordsQuery($base, $month, $day, $employeeId)
            ->with(['employee', 'confirmedBy', 'details.customer'])
            ->orderByDesc('work_date')
            ->orderBy('employee_id')
            ->paginate(50)
            ->withQueryString();

        // 荷主別の合計（その月・絞り込み条件に合う実績すべて）
        $customerTotals = WorkRecordDetail::query()
            ->whereIn('work_record_id', $this->recordsQuery($base, $month, $day, $employeeId)->select('id'))
            ->with('customer')
            ->selectRaw('customer_id, SUM(minutes) as total_minutes')
            ->groupBy('customer_id')
            ->orderByDesc('total_minutes')
            ->get();

        $employees = $base->employees()->ordered()->get();

        return view('work_records.index', compact('base', 'month', 'day', 'employeeId', 'records', 'customerTotals', 'employees'));
    }

    /** 内訳1行＝1レコードのCSV（Excel対応のBOM付きUTF-8） */
    public function export(Request $request): StreamedResponse
    {
        $base = $request->attributes->get('currentBase');
        [$month, $day, $employeeId] = $this->filters($request);

        $records = $this->recordsQuery($base, $month, $day, $employeeId)
            ->with(['employee', 'details.customer'])
            ->orderBy('work_date')
            ->orderBy('employee_id')
            ->get();

        $filename = 'kosu_'.($day?->format('Ymd') ?? $month->format('Ym')).'.csv';

        return response()->streamDownload(function () use ($records) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['勤務日', 'ジンジャー従業員ID', '従業員名', '荷主', '時間（分）', '時間（h）', '稼働時間（分）']);

            foreach ($records as $record) {
                foreach ($record->details as $detail) {
                    fputcsv($out, [
                        $record->work_date->toDateString(),
                        $record->employee->jinjer_employee_id,
                        $record->employee->name,
                        $detail->customer->name,
                        $detail->minutes,
                        Minutes::toHours($detail->minutes),
                        $record->working_minutes,
                    ]);
                }
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** 確定の取消（実績を消す。消した日は工数入力でもう一度割り振れる） */
    public function destroy(Request $request, WorkRecord $workRecord): RedirectResponse
    {
        $base = $request->attributes->get('currentBase');
        abort_unless($workRecord->base_id === $base->id, 404);

        $workRecord->delete();

        return back()->with('status', "{$workRecord->employee->name} さんの {$workRecord->work_date->format('n/j')} の工数を取り消しました。");
    }

    /**
     * 絞り込み条件（月は省略時に今月）。日を指定したときは、その月のその日だけにする。
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null, 2: int|null}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'day' => ['nullable', 'integer', 'between:1,31'],
            'employee_id' => ['nullable', 'integer'],
        ], [], ['month' => '対象月', 'day' => '日', 'employee_id' => '従業員']);

        $month = isset($validated['month'])
            ? CarbonImmutable::createFromFormat('Y-m', $validated['month'])->startOfMonth()
            : CarbonImmutable::today()->startOfMonth();

        // 31日の無い月で31日を指定されたときなどは、月の最終日に合わせる
        $day = isset($validated['day'])
            ? $month->setDay(min((int) $validated['day'], $month->daysInMonth))
            : null;

        return [$month, $day, isset($validated['employee_id']) ? (int) $validated['employee_id'] : null];
    }

    /** @return Builder<WorkRecord> */
    private function recordsQuery(Base $base, CarbonImmutable $month, ?CarbonImmutable $day, ?int $employeeId): Builder
    {
        return WorkRecord::query()
            ->where('base_id', $base->id)
            ->when(
                $day,
                fn (Builder $q) => $q->whereDate('work_date', $day),
                fn (Builder $q) => $q->whereBetween('work_date', [$month->toDateString(), $month->endOfMonth()->toDateString()]),
            )
            ->when($employeeId, fn (Builder $q) => $q->where('employee_id', $employeeId));
    }
}
