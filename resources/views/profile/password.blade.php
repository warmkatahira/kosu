@extends('layouts.app')

@section('title', 'パスワードの変更')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'パスワードの変更',
        'subtitle' => $user->must_change_password ? '発行されたパスワードでログインしています。使い始める前に、自分のパスワードに変更してください。' : null,
    ])
    @include('admin.partials.errors')

    <form method="POST" action="{{ route('password.update') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl space-y-4">
        @csrf
        @method('PUT')

        @include('admin.partials.field', ['name' => 'current_password', 'label' => '現在のパスワード', 'type' => 'password', 'value' => '', 'required' => true, 'attrs' => 'autofocus'])
        @include('admin.partials.field', ['name' => 'password', 'label' => '新しいパスワード', 'type' => 'password', 'value' => '', 'required' => true, 'hint' => '半角英数字8文字以上'])
        @include('admin.partials.field', ['name' => 'password_confirmation', 'label' => '新しいパスワード（確認）', 'type' => 'password', 'value' => '', 'required' => true])

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="bg-primary hover:bg-primary-dark text-white text-sm px-6 py-2.5 rounded-md">変更する</button>
            @unless ($user->must_change_password)
                <a href="{{ route('input.index') }}" class="text-sm text-gray-500 hover:underline">キャンセル</a>
            @endunless
        </div>
    </form>
@endsection
