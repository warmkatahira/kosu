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
        @include('admin.partials.field', ['name' => 'login_id', 'label' => 'ログインID', 'value' => old('login_id', $user->login_id), 'required' => true, 'hint' => '半角英数字・ハイフン・アンダーバー', 'attrs' => 'autocapitalize="off"'])

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="role" class="block text-sm font-medium text-gray-700 mb-1">権限 <span class="text-red-500">*</span></label>
                <select id="role" name="role" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2">
                    @foreach (\App\Models\User::ROLE_LABELS as $value => $label)
                        <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="base_id" class="block text-sm font-medium text-gray-700 mb-1">所属拠点</label>
                <select id="base_id" name="base_id" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2">
                    <option value="">（なし）</option>
                    @foreach ($bases as $base)
                        <option value="{{ $base->id }}" @selected((int) old('base_id', $user->base_id) === $base->id)>{{ $base->name }}{{ $base->is_active ? '' : '（無効）' }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">管理者以外は必須。管理者はヘッダーで拠点を切り替えます。</p>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            @include('admin.partials.field', ['name' => 'password', 'label' => 'パスワード', 'type' => 'password', 'value' => '', 'required' => ! $user->exists, 'hint' => $user->exists ? '変えるときだけ入力（8文字以上）' : '8文字以上', 'attrs' => 'autocomplete="new-password"'])
            @include('admin.partials.field', ['name' => 'password_confirmation', 'label' => 'パスワード（確認）', 'type' => 'password', 'value' => '', 'required' => ! $user->exists, 'attrs' => 'autocomplete="new-password"'])
        </div>

        @include('admin.partials.toggle', ['name' => 'is_active', 'label' => '有効にする（オフにするとログインできません）', 'checked' => old('is_active', $user->is_active)])
        @include('admin.partials.form-buttons', ['cancel' => route('admin.users.index')])
    </form>
@endsection
