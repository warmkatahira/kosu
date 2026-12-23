<?php

namespace App\Models;

use Database\Factories\WorkRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 工数実績（従業員1人の1日ぶん）。確定したものだけが保存される。
 */
#[Fillable(['employee_id', 'base_id', 'work_date', 'attended_at', 'left_at', 'break_minutes', 'working_minutes', 'overtime_minutes', 'confirmed_by', 'confirmed_at'])]
class WorkRecord extends Model
{
    /** @use HasFactory<WorkRecordFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'attended_at' => 'datetime',
            'left_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'break_minutes' => 'integer',
            'working_minutes' => 'integer',
            'overtime_minutes' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function base(): BelongsTo
    {
        return $this->belongsTo(Base::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(WorkRecordDetail::class);
    }

    /** 確定済みの実績を直せるか（一般は見るだけ。拠点責任者・管理者は修正・取消ができる） */
    public function canBeEditedBy(User $user): bool
    {
        return $user->canManageBase();
    }
}
