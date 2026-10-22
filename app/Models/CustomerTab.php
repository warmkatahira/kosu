<?php

namespace App\Models;

use Database\Factories\CustomerTabFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * 工数入力画面の荷主タブ。「全て」タブはDBに持たず、画面側で常に先頭に出す。
 */
#[Fillable(['base_id', 'name', 'sort_order'])]
class CustomerTab extends Model
{
    /** @use HasFactory<CustomerTabFactory> */
    use HasFactory;

    public function base(): BelongsTo
    {
        return $this->belongsTo(Base::class);
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    /** @param  Builder<CustomerTab>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
