<?php

namespace App\Models;

use Database\Factories\WorkRecordDetailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 工数実績の内訳。荷主ごとの時間か、他の拠点への応援の時間（customer_id と support_base_id は片方だけ入る）。
 */
#[Fillable(['work_record_id', 'customer_id', 'support_base_id', 'minutes'])]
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

    /** 応援先の拠点 */
    public function supportBase(): BelongsTo
    {
        return $this->belongsTo(Base::class, 'support_base_id');
    }

    public function isSupport(): bool
    {
        return $this->support_base_id !== null;
    }

    /** 画面・CSVに出す名前（荷主名か「応援：拠点名」） */
    public function label(): string
    {
        return $this->isSupport()
            ? self::supportLabel($this->supportBase?->name ?? '（削除された拠点）')
            : ($this->customer?->name ?? '（削除された荷主）');
    }

    public static function supportLabel(string $baseName): string
    {
        return "応援：{$baseName}";
    }

    /** 工数入力の画面で割り振りを区別するキー（荷主は c:ID、応援は b:ID） */
    public function allocationKey(): string
    {
        return $this->isSupport() ? "b:{$this->support_base_id}" : "c:{$this->customer_id}";
    }
}
