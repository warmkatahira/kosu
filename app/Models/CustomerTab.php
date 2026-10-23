<?php

namespace App\Models;

use Database\Factories\CustomerTabFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * 工数入力画面の荷主タブ。「全て」タブはDBに持たず、画面側で常に先頭に出す。
 * タブの並び（sort_order）とタブの中の荷主の並び（中間テーブルの sort_order）は、タブ画面でドラッグして変える。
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

    /** タブの中の並び順。同じ順のときは荷主マスタの表示順 */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)
            ->withPivot('sort_order')
            ->orderByPivot('sort_order')
            ->orderBy('customers.sort_order')
            ->orderBy('customers.id');
    }

    /**
     * 荷主の紐付けを入れ替える。残す荷主は今の並びのまま、新しく入れた荷主はタブの最後に並べる。
     *
     * @param  array<int, int>  $customerIds
     */
    public function syncCustomers(array $customerIds): void
    {
        $currentIds = $this->customers()->pluck('customers.id')->all();
        $this->customers()->detach(array_diff($currentIds, $customerIds));

        $nextSortOrder = self::nextCustomerSortOrder($this->id);

        foreach (array_values(array_diff($customerIds, $currentIds)) as $i => $customerId) {
            $this->customers()->attach($customerId, ['sort_order' => $nextSortOrder + $i]);
        }
    }

    /** タブの最後に荷主を入れるときの表示順 */
    public static function nextCustomerSortOrder(int $tabId): int
    {
        return (int) DB::table('customer_customer_tab')->where('customer_tab_id', $tabId)->max('sort_order') + 1;
    }

    /** @param  Builder<CustomerTab>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
