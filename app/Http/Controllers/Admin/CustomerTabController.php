<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\CustomerTab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 工数入力画面の荷主タブ（拠点責任者・管理者。いまの拠点のタブだけ。拠点責任者は自拠点で固定）。
 * タブに荷主を紐付けると、入力画面でそのタブを押したときにその荷主だけが出る。
 * 「全て」タブは常に先頭に出るのでここでは作らない（並び替えもできない）。
 * タブの並びとタブの中の荷主の並びは、一覧の画面でドラッグして変える（reorder / reorderCustomers）。
 */
class CustomerTabController extends Controller
{
    public function index(Request $request): View
    {
        $base = $this->currentBase($request);
        $tabs = $base->customerTabs()->ordered()->with('customers')->get();

        return view('admin.customer_tabs.index', compact('base', 'tabs'));
    }

    public function create(Request $request): View
    {
        $base = $this->currentBase($request);

        return view('admin.customer_tabs.form', [
            'tab' => new CustomerTab,
            'customers' => $base->customers()->ordered()->get(),
            'selectedIds' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $base = $this->currentBase($request);
        [$data, $customerIds] = $this->validateData($request, $base);

        // 新しいタブは最後に並べる
        $tab = $base->customerTabs()->create([
            ...$data,
            'sort_order' => (int) $base->customerTabs()->max('sort_order') + 1,
        ]);
        $tab->syncCustomers($customerIds);

        return redirect()->route('admin.customer-tabs.index')->with('status', 'タブを登録しました。');
    }

    public function edit(Request $request, CustomerTab $customerTab): View
    {
        $base = $this->currentBase($request);
        $this->ensureInBase($customerTab, $base);

        return view('admin.customer_tabs.form', [
            'tab' => $customerTab,
            'customers' => $base->customers()->ordered()->get(),
            'selectedIds' => $customerTab->customers()->pluck('customers.id')->all(),
        ]);
    }

    public function update(Request $request, CustomerTab $customerTab): RedirectResponse
    {
        $base = $this->currentBase($request);
        $this->ensureInBase($customerTab, $base);
        [$data, $customerIds] = $this->validateData($request, $base, $customerTab);

        $customerTab->update($data);
        $customerTab->syncCustomers($customerIds);

        return redirect()->route('admin.customer-tabs.index')->with('status', 'タブを更新しました。');
    }

    /** タブの並び替え（ドラッグして落としたときに、並んだ順のIDが送られてくる） */
    public function reorder(Request $request): JsonResponse
    {
        $base = $this->currentBase($request);
        $ids = $this->validatedIds($request, $base->customerTabs()->pluck('id')->all());

        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                CustomerTab::whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });

        return response()->json(['message' => 'タブの並びを保存しました。']);
    }

    /** タブの中の荷主の並び替え */
    public function reorderCustomers(Request $request, CustomerTab $customerTab): JsonResponse
    {
        $this->ensureInBase($customerTab, $this->currentBase($request));
        $ids = $this->validatedIds($request, $customerTab->customers()->pluck('customers.id')->all());

        DB::transaction(function () use ($customerTab, $ids) {
            foreach ($ids as $i => $id) {
                $customerTab->customers()->updateExistingPivot($id, ['sort_order' => $i + 1]);
            }
        });

        return response()->json(['message' => '荷主の並びを保存しました。']);
    }

    /** 削除（荷主そのものは消えない。紐付けだけが外れる） */
    public function destroy(Request $request, CustomerTab $customerTab): RedirectResponse
    {
        $this->ensureInBase($customerTab, $this->currentBase($request));
        $customerTab->delete();

        return redirect()->route('admin.customer-tabs.index')->with('status', 'タブを削除しました。');
    }

    /** @return array{0: array<string, mixed>, 1: array<int, int>} */
    private function validateData(Request $request, Base $base, ?CustomerTab $tab = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:30', Rule::notIn(['全て']),
                // 同じ拠点で同じ名前のタブは作れない（別の拠点なら同じ名前でよい）
                Rule::unique('customer_tabs', 'name')->where('base_id', $base->id)->ignore($tab?->id),
            ],
            'customer_ids' => ['nullable', 'array'],
            'customer_ids.*' => ['integer', Rule::exists('customers', 'id')->where('base_id', $base->id)],
        ], [
            'name.not_in' => '「全て」タブは最初からあるので、別の名前にしてください。',
            'name.unique' => '同じ名前のタブがこの拠点にすでにあります。',
        ], [
            'name' => 'タブ名',
            'customer_ids.*' => '荷主',
        ]);

        return [
            ['name' => $validated['name']],
            array_map('intval', $validated['customer_ids'] ?? []),
        ];
    }

    /**
     * 並び替えで送られてきたID。今あるものが過不足なく1回ずつ入っていないとエラー
     * （別の画面で足したり消したりしたあとに古い画面から送られた場合など）。
     *
     * @param  array<int, int>  $currentIds
     * @return array<int, int>
     */
    private function validatedIds(Request $request, array $currentIds): array
    {
        $ids = array_map('intval', $request->validate([
            'ids' => ['present', 'array'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids']);

        $sortedIds = $ids;
        sort($sortedIds);
        sort($currentIds);

        abort_unless($sortedIds === $currentIds, 409, '画面を開いたあとに内容が変わっています。画面を読み込み直してください。');

        return $ids;
    }

    private function currentBase(Request $request): Base
    {
        return $request->attributes->get('currentBase');
    }

    private function ensureInBase(CustomerTab $tab, Base $base): void
    {
        abort_unless($tab->base_id === $base->id, 404);
    }
}
