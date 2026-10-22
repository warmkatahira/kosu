<?php

namespace App\Models;

use Database\Factories\WorkRecordDetailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 工数実績の内訳（荷主ごとの時間）。
 */
#[Fillable(['work_record_id', 'customer_id', 'minutes'])]
class WorkRecordDetail extends Model
{
    /** @use HasFactory<WorkRecordDetailFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
        ];
    }

    public function workRecord(): BelongsTo
    {
        return $this->belongsTo(WorkRecord::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
