<?php

namespace App\Models;

use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ジンジャーの打刻（従業員1人の1日ぶん）。夜間に kosu:check-attendances で取り込む。
 * 工数入力の漏れ（打刻があるのに工数実績が無い日）を探すために使う。
 */
#[Fillable(['employee_id', 'work_date', 'attended_at', 'left_at', 'break_minutes', 'working_minutes'])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'attended_at' => 'datetime',
            'left_at' => 'datetime',
            'break_minutes' => 'integer',
            'working_minutes' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * 工数実績がまだ無いもの（＝工数の入力漏れ）。
     *
     * @param  Builder<Attendance>  $query
     */
    public function scopeWithoutWorkRecord(Builder $query): void
    {
        $query->whereNotExists(fn ($sub) => $sub->from('work_records')
            ->whereColumn('work_records.employee_id', 'attendances.employee_id')
            ->whereColumn('work_records.work_date', 'attendances.work_date'));
    }
}
