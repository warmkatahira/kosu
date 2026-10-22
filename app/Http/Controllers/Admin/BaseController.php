<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 拠点マスタ（管理者のみ）。
 */
class BaseController extends Controller
{
    public function index(): View
    {
        $bases = Base::withCount(['users', 'customers', 'employees'])->ordered()->get();

        return view('admin.bases.index', compact('bases'));
    }

    public function create(): View
    {
        return view('admin.bases.form', ['base' => new Base(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Base::create($this->validateData($request));

        return redirect()->route('admin.bases.index')->with('status', '拠点を登録しました。');
    }

    public function edit(Base $base): View
    {
        return view('admin.bases.form', ['base' => $base]);
    }

    public function update(Request $request, Base $base): RedirectResponse
    {
        $base->update($this->validateData($request));

        return redirect()->route('admin.bases.index')->with('status', '拠点を更新しました。');
    }

    /** 削除（ユーザー・荷主・従業員がいる拠点は消せない。無効にして使う） */
    public function destroy(Base $base): RedirectResponse
    {
        if ($base->users()->exists() || $base->customers()->exists() || $base->employees()->exists()) {
            return back()->with('status', 'ユーザー・荷主・従業員が登録されているため削除できません。無効にしてください。');
        }

        $base->delete();

        return redirect()->route('admin.bases.index')->with('status', '拠点を削除しました。');
    }

    /** @return array<string, mixed> */
    private function validateData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [], [
            'name' => '拠点名',
            'sort_order' => '表示順',
        ]) + [
            'sort_order' => (int) $request->input('sort_order', 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
