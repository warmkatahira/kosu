@extends('layouts.app')

@section('title', 'ユーザーマスタ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'ユーザーマスタ',
        'subtitle' => 'ログインするアカウントです。工数を入力する人は従業員マスタに登録します。',
        'actions' => '<a href="'.route('admin.users.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規ユーザー</a>',
    ])

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-left">
                <tr>
                    <th class="px-4 py-3">氏名</th>
                    <th class="px-4 py-3">ログインID</th>
                    <th class="px-4 py-3">権限</th>
                    <th class="px-4 py-3">所属拠点</th>
                    <th class="px-4 py-3">状態</th>
                    <th class="px-4 py-3 text-right">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($users as $user)
                    <tr class="hover:bg-primary-light transition-colors">
                        <td class="px-4 py-3 font-medium">{{ $user->name }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $user->login_id }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $user->roleLabel() }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $user->base?->name ?? ($user->isAdmin() ? '全拠点' : '—') }}</td>
                        <td class="px-4 py-3">@include('admin.partials.status-badge', ['active' => $user->is_active])</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.users.edit', $user) }}" class="text-primary hover:underline">編集</a>
                            @unless ($user->is(auth()->user()))
                                @include('admin.partials.delete-button', ['action' => route('admin.users.destroy', $user), 'name' => $user->name])
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
