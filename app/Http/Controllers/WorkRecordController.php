<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\WorkRecord;
use App\Models\WorkRecordDetail;
use App\Support\Holidays;
use App\Support\Minutes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 工数実績の確認（拠点責任者・管理者）。月ごと（日でも絞り込める）の一覧・荷主別の集計・応援の集計・CSV出力・確定の取消。
 * 修正は工数入力の画面（input.show）で行う。
 */
class WorkRecordController extends Controller
{
    public function index(Request $request): View
    {
        $base = $request->attributes->get('currentBase');
        [$month, $day, $employeeId] = $this->filters($request);

        $records = $this->recordsQuery($base, $month, $day, $employeeId)
            ->with(['employee', 'confirmedBy', 'details.customer', 'details.supportBase'])
            ->orderByDesc('work_date')
            ->orderBy('employee_id')
            ->paginate(50)
            ->withQueryString();

        // 荷主別の合計（その月・絞り込み条件に合う実績すべて）。他の拠点への応援は「応援：拠点名」で並べる
        $customerTotals = WorkRecordDetail::query()
            ->whereIn('work_record_id', $this->recordsQuery($base, $month, $day, $employeeId)->select('id'))
            ->with(['customer', 'supportBase'])
            ->selectRaw('customer_id, support_base_id, SUM(minutes) as total_minutes')
            ->groupBy('customer_id', 'support_base_id')
            ->orderByDesc('total_minutes')
            ->get();

        // 応援を受けた時間（他の拠点の人がこの拠点へ応援に来た時間）。来た元の拠点ごと。
        // 来た人はこの拠点の従業員ではないので、従業員の絞り込みは使わない
        $supportInTotals = WorkRecordDetail::query()
            ->where('support_base_id', $base->id)
            ->join('work_records', 'work_records.id', '=', 'work_record_details.work_record_id')
            ->whereIn('work_records.id', $this->periodQuery($month, $day)->select('id'))
            ->selectRaw('work_records.base_id as from_base_id, SUM(work_record_details.minutes) as total_minutes')
            ->groupBy('work_records.base_id')
            ->orderByDesc('total_minutes')
            ->get();
        $fromBases = Base::whereIn('id', $supportInTotals->pluck('from_base_id'))->get()->keyBy('id');

        // カレンダーに出す日ごとの件数（日の絞り込みは使わず、その月全体）
        $dailyCounts = $this->recordsQuery($base, $month, null, $employeeId)
            ->selectRaw('work_date, COUNT(*) as record_count')
            ->groupBy('work_date')
            ->get()
            ->mapWithKeys(fn (WorkRecord $record) => [$record->work_date->toDateString() => (int) $record->record_count]);

        $holidays = Holidays::inMonth($month->format('Y-m'));

        $employees = $base->employees()->ordered()->get();

        return view('work_records.index', compact('base', 'month', 'day', 'employeeId', 'records', 'customerTotals', 'supportInTotals', 'fromBases', 'dailyCounts', 'holidays', 'employees'));
    }

    /** 内訳1行＝1レコードのCSV（Excel対応のBOM付きUTF-8） */
    public function export(Request $request): StreamedResponse
    {
        $base = $request->attributes->get('currentBase');
        [$month, $day, $employeeId] = $this->filters($request);

        $records = $this->recordsQuery($base, $month, $day, $employeeId)
            ->with(['employee', 'details.customer', 'details.supportBase'])
            ->orderBy('work_date')
            ->orderBy('employee_id')
            ->get();

        $filename = 'kosu_'.($day?->format('Ymd') ?? $month->format('Ym')).'.csv';

        return response()->streamDownload(function () use ($records) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['勤務日', 'ジンジャー従業員ID', '従業員名', '荷主', '時間（分）', '時間（h）', '稼働時間（分）', 'うち残業（分）']);

            foreach ($records as $record) {
                foreach ($record->details as $detail) {
                    fputcsv($out, [
                        $record->work_date->toDateString(),
                        $record->employee->jinjer_employee_id,
                        $record->employee->name,
                        $detail->label(),
                        $detail->minutes,
                        Minutes::toHours($detail->minutes),
                        $record->working_minutes,
                        $record->overtime_minutes,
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
        return $this->periodQuery($month, $day)
            ->where('base_id', $base->id)
            ->when($employeeId, fn (Builder $q) => $q->where('employee_id', $employeeId));
    }

    /**
     * 期間（その月、日を指定したときはその日）の実績。拠点では絞らない。
     *
     * @return Builder<WorkRecord>
     */
    private function periodQuery(CarbonImmutable $month, ?CarbonImmutable $day): Builder
    {
        return WorkRecord::query()->when(
            $day,
            fn (Builder $q) => $q->whereDate('work_date', $day),
            fn (Builder $q) => $q->whereBetween('work_date', [$month->toDateString(), $month->endOfMonth()->toDateString()]),
        );
    }
}
