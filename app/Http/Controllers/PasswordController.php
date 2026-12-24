<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * 自分のパスワードの変更（タブレットは共通アカウントなので使えない）。
 * 発行されたパスワードで初めてログインしたときは、ここでの変更が必須になる。
 */
class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.password', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            // 半角英数字だけで8文字以上（ユーザーマスタと同じ）
            'password' => ['required', 'confirmed', 'different:current_password', 'regex:/\A[A-Za-z0-9]+\z/', Password::min(8)],
        ], [
            'password.regex' => 'パスワードは半角英数字で入力してください。',
        ], [
            'current_password' => '現在のパスワード',
            'password' => '新しいパスワード',
        ]);

        $user = $request->user();
        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->save();

        return redirect()->route('input.index')->with('status', 'パスワードを変更しました。');
    }
}
