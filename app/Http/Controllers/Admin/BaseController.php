<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\WorkRecordDetail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        $base->update($this->validateData($request, $base));

        return redirect()->route('admin.bases.index')->with('status', '拠点を更新しました。');
    }

    /** 削除（ユーザー・荷主・従業員がいる拠点は消せない。無効にして使う） */
    public function destroy(Base $base): RedirectResponse
    {
        if ($base->users()->exists() || $base->customers()->exists() || $base->employees()->exists()) {
            return back()->with('status', 'ユーザー・荷主・従業員が登録されているため削除できません。無効にしてください。');
        }

        // 他の拠点から応援先として工数が入っている拠点も消せない（集計に出なくなるため）
        if (WorkRecordDetail::where('support_base_id', $base->id)->exists()) {
            return back()->with('status', '応援先として工数が入っているため削除できません。無効にしてください。');
        }

        $base->delete();

        return redirect()->route('admin.bases.index')->with('status', '拠点を削除しました。');
    }

    /** @return array<string, mixed> */
    private function validateData(Request $request, ?Base $base = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // ジンジャーの勤務地ID（打刻データの store.id）。異動の自動反映に使う。1つの勤務地は1つの拠点にだけ
            'jinjer_store_id' => ['nullable', 'string', 'max:50', Rule::unique('bases', 'jinjer_store_id')->ignore($base?->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'jinjer_store_id.unique' => 'この勤務地IDは、ほかの拠点に設定されています。',
        ], [
            'name' => '拠点名',
            'jinjer_store_id' => 'ジンジャーの勤務地ID',
            'sort_order' => '表示順',
        ]) + [
            'sort_order' => (int) $request->input('sort_order', 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
