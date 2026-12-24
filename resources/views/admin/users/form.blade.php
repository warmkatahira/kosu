@extends('layouts.app')

@section('title', $user->exists ? 'ユーザーの編集' : 'ユーザーの登録')

@section('content')
    @include('admin.partials.page-header', ['title' => $user->exists ? 'ユーザーの編集' : 'ユーザーの登録'])
    @include('admin.partials.errors')

    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl space-y-4">
        @csrf
        @if ($user->exists) @method('PUT') @endif

        @include('admin.partials.field', ['name' => 'name', 'label' => '氏名', 'value' => old('name', $user->name), 'required' => true, 'hint' => '拠点の共通アカウントは「○○センター タブレット」などにすると分かりやすいです。'])
        @include('admin.partials.field', ['name' => 'login_id', 'label' => 'ログインID', 'value' => old('login_id', $user->login_id), 'required' => true, 'hint' => '半角英数字', 'attrs' => 'autocapitalize="off"'])
        @include('admin.partials.field', ['name' => 'email', 'label' => 'メールアドレス', 'type' => 'email', 'value' => old('email', $user->email), 'hint' => $user->exists ? null : 'ログインURL・ログインID・初期パスワードを送ります。空のときは、登録後の画面にパスワードを表示します。'])

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="role" class="block text-sm font-medium text-gray-700 mb-1">権限 <span class="text-red-500">*</span></label>
                <select id="role" name="role" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2">
                    @foreach (\App\Models\User::ROLE_LABELS as $roleValue => $roleLabel)
                        <option value="{{ $roleValue }}" @selected(old('role', $user->role) === $roleValue)>{{ $roleLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="base_id" class="block text-sm font-medium text-gray-700 mb-1">所属拠点 <span class="text-red-500">*</span></label>
                <select id="base_id" name="base_id" required class="w-full rounded-md border border-gray-300 bg-white px-3 py-2">
                    <option value="">選んでください</option>
                    @foreach ($bases as $base)
                        <option value="{{ $base->id }}" @selected((int) old('base_id', $user->base_id) === $base->id)>{{ $base->name }}{{ $base->is_active ? '' : '（無効）' }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">ログインしたときに最初に表示する拠点です。</p>
            </div>
        </div>

        {{-- ほかに見られる拠点。2つ以上の拠点を見られる人は、ヘッダーで拠点を切り替えられる --}}
        <fieldset>
            <legend class="block text-sm font-medium text-gray-700 mb-1">ほかに見られる拠点</legend>
            <p class="text-xs text-gray-400 mb-2">所属拠点のほかに扱う拠点を選びます。選ぶと、ヘッダーで拠点を切り替えられるようになります（管理者も、ここで選んだ拠点だけを見られます）。</p>
            @php $checkedBaseIds = array_map('intval', (array) old('additional_base_ids', $additionalBaseIds)); @endphp
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2" data-additional-bases>
                @foreach ($bases as $base)
                    <label data-base-id="{{ $base->id }}"
                           class="flex items-center gap-2 rounded-lg ring-1 ring-gray-200 px-3 py-2 text-sm cursor-pointer has-checked:bg-primary-light has-checked:ring-primary">
                        <input type="checkbox" autocomplete="off" name="additional_base_ids[]" value="{{ $base->id }}" class="accent-primary"
                               @checked(in_array($base->id, $checkedBaseIds, true))>
                        <span class="{{ $base->is_active ? '' : 'text-gray-400' }}">{{ $base->name }}{{ $base->is_active ? '' : '（無効）' }}</span>
                    </label>
                @endforeach
            </div>
            <button type="button" data-check-all-bases class="mt-2 text-xs text-primary hover:underline">すべての拠点を選ぶ</button>
        </fieldset>

        {{-- 新規のときは初期パスワードを自動で発行する --}}
        @if ($user->exists)
            <div class="grid sm:grid-cols-2 gap-4">
                @include('admin.partials.field', ['name' => 'password', 'label' => 'パスワード', 'type' => 'password', 'value' => '', 'required' => false, 'hint' => '変えるときだけ入力（半角英数字8文字以上）'])
                @include('admin.partials.field', ['name' => 'password_confirmation', 'label' => 'パスワード（確認）', 'type' => 'password', 'value' => '', 'required' => false])
            </div>
        @endif

        <div class="flex flex-col gap-3">
            @include('admin.partials.toggle', ['name' => 'is_active', 'label' => '有効にする（オフにするとログインできません）', 'checked' => old('is_active', $user->is_active)])
            <p class="text-xs text-gray-400" data-admin-active-hint hidden>管理者は無効にできません。</p>
            @include('admin.partials.toggle', ['name' => 'can_view_analysis', 'label' => '分析を見られる（権限に関係なく、オンにした人だけメニューに「分析」が出ます）', 'checked' => old('can_view_analysis', $user->can_view_analysis)])
        </div>
        @include('admin.partials.form-buttons', ['cancel' => route('admin.users.index')])
    </form>

    <script>
        // 管理者は無効にできないので、権限が管理者の間は「有効にする」をオンのまま動かせなくする
        (() => {
            const role = document.getElementById('role');
            const active = document.querySelector('input[type="checkbox"][name="is_active"]');
            const hint = document.querySelector('[data-admin-active-hint]');
            const isAdmin = () => role.value === @js(\App\Models\User::ROLE_ADMIN);

            const sync = () => {
                if (isAdmin()) {
                    active.checked = true;
                }
                hint.hidden = ! isAdmin();
                active.closest('label').classList.toggle('opacity-40', isAdmin());
            };

            role.addEventListener('change', sync);
            active.addEventListener('click', (e) => {
                if (isAdmin()) {
                    e.preventDefault();
                }
            });
            sync();
        })();

        // 所属拠点に選んだ拠点は「ほかに見られる拠点」から外して、薄く出す
        (() => {
            const select = document.getElementById('base_id');
            const labels = document.querySelectorAll('[data-additional-bases] [data-base-id]');

            const sync = () => labels.forEach((label) => {
                const isMain = label.dataset.baseId === select.value;
                const checkbox = label.querySelector('input');
                checkbox.disabled = isMain;
                if (isMain) {
                    checkbox.checked = false;
                }
                label.classList.toggle('opacity-40', isMain);
                label.title = isMain ? '所属拠点です' : '';
            });

            select.addEventListener('change', sync);
            document.querySelector('[data-check-all-bases]').addEventListener('click', () => {
                labels.forEach((label) => {
                    const checkbox = label.querySelector('input');
                    checkbox.checked = ! checkbox.disabled;
                });
            });
            sync();
        })();
    </script>
@endsection
