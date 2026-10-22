<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\Customer;
use App\Support\CustomerCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 荷主マスタ（拠点責任者・管理者。いまの拠点の荷主だけ。拠点責任者は自拠点で固定）。
 * 表示順は工数入力画面のボタンの並び順になる。タブはいまの拠点のものだけを紐付けられる。
 */
class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $base = $this->currentBase($request);
        $customers = $base->customers()->ordered()->with(['tabs' => fn ($q) => $q->ordered()])->get();

        return view('admin.customers.index', compact('base', 'customers'));
    }

    public function create(Request $request): View
    {
        return view('admin.customers.form', [
            'customer' => new Customer(['is_active' => true]),
            'tabs' => $this->currentBase($request)->customerTabs()->ordered()->get(),
            'selectedTabIds' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $base = $this->currentBase($request);
        [$data, $tabIds] = $this->validateData($request, $base);

        $customer = $base->customers()->create($data);
        $customer->tabs()->sync($tabIds);

        return redirect()->route('admin.customers.index')->with('status', '荷主を登録しました。');
    }

    public function edit(Request $request, Customer $customer): View
    {
        $base = $this->currentBase($request);
        $this->ensureInBase($customer, $base);

        return view('admin.customers.form', [
            'customer' => $customer,
            'tabs' => $base->customerTabs()->ordered()->get(),
            'selectedTabIds' => $customer->tabs()->pluck('customer_tabs.id')->all(),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $base = $this->currentBase($request);
        $this->ensureInBase($customer, $base);

        [$data, $tabIds] = $this->validateData($request, $base);

        $customer->update($data);
        $customer->tabs()->sync($tabIds);

        return redirect()->route('admin.customers.index')->with('status', '荷主を更新しました。');
    }

    /** 削除（工数実績がある荷主は消せない。無効にすれば入力画面に出なくなる） */
    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        $this->ensureInBase($customer, $this->currentBase($request));

        if ($customer->workRecordDetails()->exists()) {
            return back()->with('status', '工数実績があるため削除できません。無効にしてください。');
        }

        $customer->delete();

        return redirect()->route('admin.customers.index')->with('status', '荷主を削除しました。');
    }

    /** 荷主マスタをCSVでダウンロード（Excel対応のBOM付きUTF-8）。取り込みの雛形にもなる */
    public function export(Request $request): StreamedResponse
    {
        $base = $this->currentBase($request);
        $rows = CustomerCsv::rows($base->customers()->ordered()->get());

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($rows as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, 'customers_'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** CSVを取り込んで荷主を追加・更新する（IDがある行は更新、空の行は新規追加） */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [], ['csv' => 'CSVファイル']);

        $result = CustomerCsv::import($request->file('csv')->getRealPath(), $this->currentBase($request));

        if ($result['errors']) {
            return back()->withErrors(['csv' => $result['errors']])->with('status', 'エラーがあったため、取り込みませんでした。');
        }

        return redirect()->route('admin.customers.index')
            ->with('status', "CSVを取り込みました（追加 {$result['created']} 件 ／ 更新 {$result['updated']} 件）。");
    }

    /**
     * 入力チェック。タブは他の拠点のものを選べない。
     *
     * @return array{0: array<string, mixed>, 1: array<int, int>}
     */
    private function validateData(Request $request, Base $base): array
    {
        $rules = Customer::validationRules() + [
            'tab_ids' => ['nullable', 'array'],
            'tab_ids.*' => ['integer', Rule::exists('customer_tabs', 'id')->where('base_id', $base->id)],
        ];

        $validated = $request->validate($rules, [], Customer::attributeNames() + ['tab_ids.*' => 'タブ']);

        $data = [
            'name' => $validated['name'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];

        return [$data, array_map('intval', $validated['tab_ids'] ?? [])];
    }

    private function currentBase(Request $request): Base
    {
        return $request->attributes->get('currentBase');
    }

    private function ensureInBase(Customer $customer, Base $base): void
    {
        abort_unless($customer->base_id === $base->id, 404);
    }
}
