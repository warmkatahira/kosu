<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * いま扱う拠点を切り替える（ヘッダーの拠点セレクト）。2つ以上の拠点を見られる人だけ。
 * 選べるのは、その人が見られる拠点（所属拠点と、ほかに見られる拠点）だけ。
 */
class CurrentBaseController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'base_id' => ['required', 'integer', Rule::in($request->user()->accessibleBases()->pluck('id')->all())],
        ], [
            'base_id.in' => 'この拠点は見られません。',
        ]);

        $request->session()->put(User::SESSION_CURRENT_BASE, (int) $validated['base_id']);

        $base = Base::find($validated['base_id']);

        // 従業員を選んだ画面などは拠点が変わると開けなくなるので、入力の一覧へ戻す
        return redirect()->route('input.index')->with('status', "拠点を「{$base->name}」に切り替えました。");
    }
}
