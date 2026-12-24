<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\UserRegistered;
use App\Models\Base;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * ユーザーマスタ（管理者のみ。ユーザー登録は管理者だけができる）。
 * 一覧は、氏名・ログインID（部分一致）・権限・所属拠点・状態で絞り込める。
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(array_keys(User::ROLE_LABELS))],
            // 拠点ID（その拠点を見られる人＝所属拠点か、ほかに見られる拠点）、または none（所属拠点なし）
            'base_id' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $users = User::with(['base', 'additionalBases' => fn ($q) => $q->ordered()])
            ->when($filters['keyword'] ?? null, fn ($q, string $keyword) => $q->where(
                fn ($q) => $q->whereLike('name', "%{$keyword}%")->orWhereLike('login_id', "%{$keyword}%"),
            ))
            ->when($filters['role'] ?? null, fn ($q, string $role) => $q->where('role', $role))
            ->when($filters['base_id'] ?? null, fn ($q, string $baseId) => $baseId === 'none'
                ? $q->whereNull('base_id')
                : $q->where(fn ($q) => $q->where('base_id', (int) $baseId)
                    ->orWhereHas('additionalBases', fn ($q) => $q->whereKey((int) $baseId))))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('is_active', $status === 'active'))
            ->orderByRaw("FIELD(role, 'admin', 'base_manager', 'general', 'tablet')")
            ->orderBy('base_id')
            ->orderBy('id')
            ->get();

        $bases = Base::ordered()->get();
        $isFiltered = collect($filters)->filter()->isNotEmpty();

        return view('admin.users.index', compact('users', 'bases', 'filters', 'isFiltered'));
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new User(['role' => User::ROLE_GENERAL, 'is_active' => true]),
            'bases' => Base::ordered()->get(),
            'additionalBaseIds' => [],
        ]);
    }

    /**
     * 登録して初期パスワードを発行し、本人に案内メールを送る。
     * メールで伝えられないとき（アドレスなし・無効・送信失敗）は、一覧に一度だけパスワードを出す。
     */
    public function store(Request $request): RedirectResponse
    {
        [$data, $additionalBaseIds] = $this->validateData($request);

        [$user, $password] = DB::transaction(function () use ($data, $additionalBaseIds) {
            $user = new User($data);
            $password = $user->issuePassword();
            $user->additionalBases()->sync($additionalBaseIds);

            return [$user, $password];
        });

        $notMailedReason = $this->mailPassword($user, $password);
        $redirect = redirect()->route('admin.users.index');

        if ($notMailedReason === null) {
            return $redirect->with('status', 'ユーザーを登録し、案内メールを送りました。');
        }

        return $redirect
            ->with('status', 'ユーザーを登録しました。')
            ->with('issuedPassword', [
                ...$user->only('name', 'login_id', 'must_change_password'),
                'password' => $password,
                'reason' => $notMailedReason,
            ]);
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'bases' => Base::ordered()->get(),
            'additionalBaseIds' => $user->additionalBases()->pluck('bases.id')->all(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        [$data, $additionalBaseIds] = $this->validateData($request, $user);

        // 自分を管理者から外したり無効にしたりすると、誰もユーザー管理を開けなくなることがある
        if ($user->is($request->user()) && ($data['role'] !== User::ROLE_ADMIN || ! $data['is_active'])) {
            return back()->withInput()->withErrors(['role' => '自分自身の権限を外す・無効にすることはできません。']);
        }

        $user->update($data);
        $user->additionalBases()->sync($additionalBaseIds);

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
     * 案内メールを送る。送れたら null、送らなかった・送れなかったときはその理由。
     * 送信に失敗しても登録は成功させる（パスワードは画面に出るので、手で伝えられる）。
     */
    private function mailPassword(User $user, string $password): ?string
    {
        if (blank($user->email)) {
            return 'メールアドレスが無いため、案内メールは送っていません。';
        }

        if (! $user->is_active) {
            return '無効で登録したため、案内メールは送っていません。';
        }

        try {
            Mail::to($user->email)->send(new UserRegistered($user, $password));
        } catch (Throwable $e) {
            report($e);

            return '案内メールを送信できませんでした。';
        }

        return null;
    }

    /**
     * パスワードは新規では自動で発行し、編集では入力したときだけ変える。
     * 管理者は無効にできない（ログインできなくなり、ユーザー管理を開けなくなるのを防ぐ）。
     * 所属拠点は全員必須（管理者も「所属拠点なし＝全拠点」にはしない）。
     * ほかに見られる拠点は複数選べる（所属拠点と同じものは外す）。
     *
     * @return array{0: array<string, mixed>, 1: array<int, int>} [ユーザーの値, ほかに見られる拠点のID]
     */
    private function validateData(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // 半角英数字だけ（:ascii を付けないと、ひらがなや漢字・全角英数字も通ってしまう）
            'login_id' => ['required', 'string', 'max:50', 'alpha_num:ascii', Rule::unique('users', 'login_id')->ignore($user?->id)],
            // 案内メールの送り先。拠点の共通アカウントなどは空でよい
            'email' => ['nullable', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_keys(User::ROLE_LABELS))],
            'base_id' => ['required', 'integer', 'exists:bases,id'],
            'additional_base_ids' => ['nullable', 'array'],
            'additional_base_ids.*' => ['integer', 'exists:bases,id'],
            // 半角英数字だけで8文字以上
            ...($user ? ['password' => ['nullable', 'confirmed', 'regex:/\A[A-Za-z0-9]+\z/', Password::min(8)]] : []),
        ], [
            'login_id.alpha_num' => 'ログインIDは半角英数字で入力してください。',
            'password.regex' => 'パスワードは半角英数字で入力してください。',
        ], [
            'name' => '氏名',
            'login_id' => 'ログインID',
            'email' => 'メールアドレス',
            'role' => '権限',
            'base_id' => '所属拠点',
            'additional_base_ids.*' => 'ほかに見られる拠点',
            'password' => 'パスワード',
        ]);

        if ($data['role'] === User::ROLE_ADMIN && ! $request->boolean('is_active')) {
            throw ValidationException::withMessages([
                'is_active' => '管理者は無効にできません。無効にするときは、先に権限を管理者以外に変えてください。',
            ]);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $additionalBaseIds = collect($data['additional_base_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === (int) $data['base_id'])
            ->unique()
            ->values()
            ->all();
        unset($data['additional_base_ids']);

        return [$data + [
            'is_active' => $request->boolean('is_active'),
            'can_view_analysis' => $request->boolean('can_view_analysis'),
        ], $additionalBaseIds];
    }
}
