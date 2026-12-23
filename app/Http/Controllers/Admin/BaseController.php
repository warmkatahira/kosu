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
 * 勤務地マスタ（管理者のみ）。追加はジンジャーからの取り込みだけ（BaseImportController）。
 */
class BaseController extends Controller
{
    public function index(): View
    {
        $bases = Base::withCount(['users', 'customers', 'employees'])->ordered()->get();

        return view('admin.bases.index', compact('bases'));
    }

    public function edit(Base $base): View
    {
        return view('admin.bases.form', ['base' => $base]);
    }

    public function update(Request $request, Base $base): RedirectResponse
    {
        $base->update($this->validateData($request, $base));

        return redirect()->route('admin.bases.index')->with('status', '勤務地を更新しました。');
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

        return redirect()->route('admin.bases.index')->with('status', '勤務地を削除しました。');
    }

    /** @return array<string, mixed> */
    private function validateData(Request $request, Base $base): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // ジンジャーの勤務地ID（所属情報の work_location.id）。拠点の取り込みに使う
            'jinjer_work_location_id' => ['nullable', 'string', 'max:50', Rule::unique('bases', 'jinjer_work_location_id')->ignore($base->id)],
            // ジンジャーの打刻グループID（打刻データの store.id）。異動の自動反映に使う。1つの打刻グループは1つの拠点にだけ
            'jinjer_store_id' => ['nullable', 'string', 'max:50', Rule::unique('bases', 'jinjer_store_id')->ignore($base->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'jinjer_work_location_id.unique' => 'この勤務地IDは、ほかの勤務地に設定されています。',
            'jinjer_store_id.unique' => 'この打刻グループIDは、ほかの勤務地に設定されています。',
        ], [
            'name' => '勤務地名',
            'jinjer_work_location_id' => 'ジンジャーの勤務地ID',
            'jinjer_store_id' => 'ジンジャーの打刻グループID',
            'sort_order' => '表示順',
        ]) + [
            'sort_order' => (int) $request->input('sort_order', 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
