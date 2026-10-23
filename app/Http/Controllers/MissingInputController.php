<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Base;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 工数の未入力の一覧（いまの拠点）。
 * 夜間に取り込んだジンジャーの打刻（attendances）があるのに、工数実績が無い日を出す。
 * 工数入力がオフの従業員・無効の従業員は出さない。
 */
class MissingInputController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Base $base */
        $base = $request->attributes->get('currentBase');

        $attendances = Attendance::query()
            ->withoutWorkRecord()
            ->whereHas('employee', fn ($q) => $q->where('base_id', $base->id)->requiresWorkInput())
            ->with('employee')
            ->orderByDesc('work_date')
            ->get()
            ->groupBy(fn (Attendance $attendance) => $attendance->work_date->toDateString())
            // 日ごとの中は工数入力の画面と同じ並び（ジンジャー従業員IDの順。短いIDが先）
            ->map(fn ($rows) => $rows->sortBy(fn (Attendance $attendance) => [
                strlen($attendance->employee->jinjer_employee_id),
                $attendance->employee->jinjer_employee_id,
            ])->values());

        // 最後に打刻を取り込んだ日時（一覧がいつの時点のものか分かるように出す）
        $checkedAt = Attendance::max('updated_at');

        return view('missing_inputs.index', compact('base', 'attendances', 'checkedAt'));
    }
}
