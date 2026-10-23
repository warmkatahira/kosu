@extends('layouts.app')

@section('title', '拠点マスタ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => '拠点マスタ',
        'actions' => '<a href="'.route('admin.bases.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規拠点</a>',
    ])

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-primary text-white text-left">
                <tr>
                    <th class="px-4 py-3">拠点名</th>
                    <th class="px-4 py-3 whitespace-nowrap">勤務地ID</th>
                    <th class="px-4 py-3 whitespace-nowrap">ユーザー</th>
                    <th class="px-4 py-3 whitespace-nowrap">荷主</th>
                    <th class="px-4 py-3 whitespace-nowrap">従業員</th>
                    <th class="px-4 py-3 whitespace-nowrap">表示順</th>
                    <th class="px-4 py-3">状態</th>
                    <th class="px-4 py-3 text-right">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($bases as $base)
                    <tr class="hover:bg-primary-light transition-colors">
                        <td class="px-4 py-3 font-medium">{{ $base->name }}</td>
                        <td class="px-4 py-3 tabular-nums {{ $base->jinjer_store_id ? '' : 'text-gray-300' }}">{{ $base->jinjer_store_id ?? '—' }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $base->users_count }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $base->customers_count }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $base->employees_count }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $base->sort_order }}</td>
                        <td class="px-4 py-3">@include('admin.partials.status-badge', ['active' => $base->is_active])</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @include('partials.edit-button', ['href' => route('admin.bases.edit', $base)])
                            @include('partials.delete-button', ['action' => route('admin.bases.destroy', $base), 'name' => $base->name])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">拠点がまだありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
