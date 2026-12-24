@extends('layouts.app')

@section('title', 'ユーザーマスタ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'ユーザーマスタ',
        'subtitle' => 'ログインするアカウントです。工数を入力する人は従業員マスタに登録します。',
        'actions' => '<a href="'.route('admin.users.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規ユーザー</a>',
    ])

    @include('admin.users.issued-password')

    {{-- 絞り込み。プルダウンは選んだらすぐ、キーワードは Enter か「検索」で絞り込む --}}
    <form method="GET" action="{{ route('admin.users.index') }}" data-auto-submit
          class="mb-4 flex flex-wrap items-center gap-2 rounded-xl bg-white p-3 shadow-sm ring-1 ring-black/5">
        <label for="keyword" class="sr-only">氏名・ログインID</label>
        <div class="relative flex-1 min-w-48">
            <svg viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" aria-hidden="true">
                <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd"/>
            </svg>
            <input id="keyword" name="keyword" type="search" autocomplete="off" value="{{ $filters['keyword'] ?? '' }}" placeholder="氏名・ログインIDで検索"
                   class="w-full rounded-md border border-gray-300 bg-white pl-9 pr-3 py-2">
        </div>

        <label for="role" class="sr-only">権限</label>
        <select id="role" name="role" class="rounded-md border border-gray-300 bg-white px-3 py-2">
            <option value="">すべての権限</option>
            {{-- 変数名を $label にすると、下の編集・削除ボタンの文言（$label）に残ってしまうので別の名前にする --}}
            @foreach (\App\Models\User::ROLE_LABELS as $roleValue => $roleLabel)
                <option value="{{ $roleValue }}" @selected(($filters['role'] ?? '') === $roleValue)>{{ $roleLabel }}</option>
            @endforeach
        </select>

        <label for="base_id" class="sr-only">所属拠点</label>
        <select id="base_id" name="base_id" class="rounded-md border border-gray-300 bg-white px-3 py-2">
            <option value="">すべての拠点</option>
            @foreach ($bases as $filterBase)
                <option value="{{ $filterBase->id }}" @selected(($filters['base_id'] ?? '') === (string) $filterBase->id)>{{ $filterBase->name }}</option>
            @endforeach
            <option value="none" @selected(($filters['base_id'] ?? '') === 'none')>所属拠点なし</option>
        </select>

        <label for="status" class="sr-only">状態</label>
        <select id="status" name="status" class="rounded-md border border-gray-300 bg-white px-3 py-2">
            <option value="">すべての状態</option>
            <option value="active" @selected(($filters['status'] ?? '') === 'active')>有効</option>
            <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>無効</option>
        </select>

        <button class="px-4 py-2 rounded-md bg-primary hover:bg-primary-dark text-white text-sm">検索</button>
        @if ($isFiltered)
            <a href="{{ route('admin.users.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:text-primary">条件をクリア</a>
        @endif
    </form>

    <p class="mb-2 text-sm text-gray-500">{{ $users->count() }} 件</p>

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-primary text-white text-left">
                <tr>
                    <th class="px-4 py-3">氏名</th>
                    <th class="px-4 py-3">ログインID</th>
                    <th class="px-4 py-3">権限</th>
                    <th class="px-4 py-3">所属拠点</th>
                    <th class="px-4 py-3">状態</th>
                    <th class="px-4 py-3 whitespace-nowrap">最終ログイン</th>
                    <th class="px-4 py-3 text-right">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($users as $user)
                    <tr class="hover:bg-primary-light transition-colors">
                        <td class="px-4 py-3 font-medium">
                            {{ $user->name }}
                            @if ($user->email)
                                <span class="block text-xs text-gray-400">{{ $user->email }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ $user->login_id }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $user->roleLabel() }}</td>
                        <td class="px-4 py-3 text-gray-500">
                            {{ $user->base?->name ?? '—' }}
                            @if ($user->additionalBases->isNotEmpty())
                                <span class="block text-xs text-gray-400" title="{{ $user->additionalBases->pluck('name')->join('、') }}">
                                    ほかに {{ $user->additionalBases->count() }} 拠点（{{ $user->additionalBases->pluck('name')->take(3)->join('、') }}{{ $user->additionalBases->count() > 3 ? ' など' : '' }}）
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @include('admin.partials.status-badge', ['active' => $user->is_active])
                            @if ($user->can_view_analysis)
                                <span class="inline-block rounded-full bg-accent-light text-primary text-xs px-2 py-0.5">分析</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums {{ $user->last_login_at ? 'text-gray-600' : 'text-gray-300' }}"
                            @if ($user->last_login_at) title="{{ $user->last_login_at->format('Y/m/d H:i') }}" @endif>
                            @if ($user->last_login_at)
                                {{ $user->last_login_at->isoFormat('YYYY/M/D（ddd） HH:mm') }}
                                <span class="block text-xs text-gray-400">{{ $user->last_login_at->diffForHumans() }}</span>
                            @else
                                まだログインしていません
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @include('partials.edit-button', ['href' => route('admin.users.edit', $user)])
                            @unless ($user->is(auth()->user()))
                                @include('partials.delete-button', ['action' => route('admin.users.destroy', $user), 'name' => $user->name])
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">条件に合うユーザーがいません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
