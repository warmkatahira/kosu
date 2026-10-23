<?php

namespace App\Models;

use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 従業員モデル（工数を入力する人。ログインはしない）。
 * jinjer_employee_id でジンジャーの勤怠と結びつける。
 */
#[Fillable(['base_id', 'jinjer_employee_id', 'name', 'is_active', 'requires_work_input'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_work_input' => 'boolean',
        ];
    }

    public function base(): BelongsTo
    {
        return $this->belongsTo(Base::class);
    }

    public function workRecords(): HasMany
    {
        return $this->hasMany(WorkRecord::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @param  Builder<Employee>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * 工数入力が必要な人（有効で、工数入力がオン）。打刻の取り込みと未入力の一覧の対象。
     *
     * @param  Builder<Employee>  $query
     */
    public function scopeRequiresWorkInput(Builder $query): void
    {
        $query->where('is_active', true)->where('requires_work_input', true);
    }

    /**
     * ジンジャー従業員IDの昇順。桁数が違っても数の順になるよう、短いIDを先にする（"99" → "100"）。
     *
     * @param  Builder<Employee>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw('LENGTH(jinjer_employee_id)')->orderBy('jinjer_employee_id');
    }
}
