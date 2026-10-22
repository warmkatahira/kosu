@extends('layouts.app')

@section('title', 'タブ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'タブ',
        'subtitle' => $base->name.' の工数入力画面のタブです。「全て」タブは常に先頭に出ます。',
        'actions' => '<a href="'.route('admin.customer-tabs.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規タブ</a>',
    ])

    <div class="space-y-3">
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 px-5 py-4 flex items-center gap-3">
            <span class="rounded-full bg-primary text-white text-sm px-3 py-1">全て</span>
            <span class="text-sm text-gray-500">すべての荷主（最初からあるタブで、変更・削除はできません）</span>
        </div>

        @foreach ($tabs as $tab)
            <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 px-5 py-4 hover:bg-primary-light/40 hover:ring-primary/30 transition-colors">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="text-xs text-gray-400 tabular-nums">表示順 {{ $tab->sort_order }}</span>
                        <span class="rounded-full bg-primary-light text-primary font-medium text-sm px-3 py-1">{{ $tab->name }}</span>
                        <span class="text-sm text-gray-500">{{ $tab->customers->count() }} 件</span>
                    </div>
                    <div class="text-sm whitespace-nowrap">
                        <a href="{{ route('admin.customer-tabs.edit', $tab) }}" class="text-primary hover:underline">編集</a>
                        @include('admin.partials.delete-button', ['action' => route('admin.customer-tabs.destroy', $tab), 'name' => $tab->name])
                    </div>
                </div>
                @if ($tab->customers->isNotEmpty())
                    <p class="mt-2 text-sm text-gray-600">{{ $tab->customers->pluck('name')->join('、') }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endsection
