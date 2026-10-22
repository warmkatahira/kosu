<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 管理者がいま扱う拠点を切り替える（ヘッダーの拠点セレクト）。
 */
class CurrentBaseController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'base_id' => ['required', 'integer', Rule::exists('bases', 'id')->where('is_active', true)],
        ]);

        $request->session()->put(User::SESSION_CURRENT_BASE, (int) $validated['base_id']);

        $base = Base::find($validated['base_id']);

        // 従業員を選んだ画面などは拠点が変わると開けなくなるので、入力の一覧へ戻す
        return redirect()->route('input.index')->with('status', "拠点を「{$base->name}」に切り替えました。");
    }
}
