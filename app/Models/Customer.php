<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 荷主モデル。拠点ごとに持ち、工数入力では sort_order の順にボタンを並べる。
 */
#[Fillable(['base_id', 'name', 'sort_order', 'is_active'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * 荷主1件の入力チェック。編集フォームとCSV取り込みで共有する。
     *
     * @return array<string, array<int, string>>
     */
    public static function validationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function attributeNames(): array
    {
        return [
            'name' => '荷主名',
            'sort_order' => '表示順',
            'is_active' => '有効',
        ];
    }

    public function base(): BelongsTo
    {
        return $this->belongsTo(Base::class);
    }

    /** この荷主が入っているタブ */
    public function tabs(): BelongsToMany
    {
        return $this->belongsToMany(CustomerTab::class);
    }

    public function workRecordDetails(): HasMany
    {
        return $this->hasMany(WorkRecordDetail::class);
    }

    /** @param  Builder<Customer>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<Customer>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
