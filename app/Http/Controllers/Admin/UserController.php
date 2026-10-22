<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * ユーザーマスタ（管理者のみ。ユーザー登録は管理者だけができる）。
 */
class UserController extends Controller
{
    public function index(): View
    {
        $users = User::with('base')
            ->orderByRaw("FIELD(role, 'admin', 'base_manager', 'general')")
            ->orderBy('base_id')
            ->orderBy('id')
            ->get();

        return view('admin.users.index', compact('users'));
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new User(['role' => User::ROLE_GENERAL, 'is_active' => true]),
            'bases' => Base::ordered()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        User::create($this->validateData($request));

        return redirect()->route('admin.users.index')->with('status', 'ユーザーを登録しました。');
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'bases' => Base::ordered()->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validateData($request, $user);

        // 自分を管理者から外したり無効にしたりすると、誰もユーザー管理を開けなくなることがある
        if ($user->is($request->user()) && ($data['role'] !== User::ROLE_ADMIN || ! $data['is_active'])) {
            return back()->withInput()->withErrors(['role' => '自分自身の権限を外す・無効にすることはできません。']);
        }

        $user->update($data);

        return redirect()->route('admin.users.index')->with('status', 'ユーザーを更新しました。');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('status', '自分自身は削除できません。');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('status', 'ユーザーを削除しました。');
    }

    /**
     * パスワードは新規では必須、編集では入力したときだけ変える。
     * 管理者以外は所属拠点が必須（その拠点の荷主・従業員だけを扱うため）。
     *
     * @return array<string, mixed>
     */
    private function validateData(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'login_id' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'login_id')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_keys(User::ROLE_LABELS))],
            'base_id' => [
                Rule::requiredIf($request->input('role') !== User::ROLE_ADMIN),
                'nullable', 'integer', 'exists:bases,id',
            ],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
        ], [], [
            'name' => '氏名',
            'login_id' => 'ログインID',
            'role' => '権限',
            'base_id' => '所属拠点',
            'password' => 'パスワード',
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data + ['is_active' => $request->boolean('is_active')];
    }
}
