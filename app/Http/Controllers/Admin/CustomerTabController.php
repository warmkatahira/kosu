<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\CustomerTab;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 工数入力画面の荷主タブ（拠点責任者・管理者。いまの拠点のタブだけ。拠点責任者は自拠点で固定）。
 * タブに荷主を紐付けると、入力画面でそのタブを押したときにその荷主だけが出る。
 * 「全て」タブは常に先頭に出るのでここでは作らない。
 */
class CustomerTabController extends Controller
{
    public function index(Request $request): View
    {
        $base = $this->currentBase($request);
        $tabs = $base->customerTabs()->ordered()->with(['customers' => fn ($q) => $q->ordered()])->get();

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

        $tab = $base->customerTabs()->create($data);
        $tab->customers()->sync($customerIds);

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
        [$data, $customerIds] = $this->validateData($request, $base);

        $customerTab->update($data);
        $customerTab->customers()->sync($customerIds);

        return redirect()->route('admin.customer-tabs.index')->with('status', 'タブを更新しました。');
    }

    /** 削除（荷主そのものは消えない。紐付けだけが外れる） */
    public function destroy(Request $request, CustomerTab $customerTab): RedirectResponse
    {
        $this->ensureInBase($customerTab, $this->currentBase($request));
        $customerTab->delete();

        return redirect()->route('admin.customer-tabs.index')->with('status', 'タブを削除しました。');
    }

    /** @return array{0: array<string, mixed>, 1: array<int, int>} */
    private function validateData(Request $request, Base $base): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:30', Rule::notIn(['全て'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'customer_ids' => ['nullable', 'array'],
            'customer_ids.*' => ['integer', Rule::exists('customers', 'id')->where('base_id', $base->id)],
        ], [
            'name.not_in' => '「全て」タブは最初からあるので、別の名前にしてください。',
        ], [
            'name' => 'タブ名',
            'sort_order' => '表示順',
            'customer_ids.*' => '荷主',
        ]);

        return [
            ['name' => $validated['name'], 'sort_order' => (int) ($validated['sort_order'] ?? 0)],
            array_map('intval', $validated['customer_ids'] ?? []),
        ];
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
