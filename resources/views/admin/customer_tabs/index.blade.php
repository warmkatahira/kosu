@extends('layouts.app')

@section('title', 'タブ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'タブ',
        'subtitle' => $base->name.' の工数入力画面のタブです。左のつまみでタブの順番を、荷主をつかんでタブの中の荷主の順番を変えられます。「全て」タブは常に先頭に出ます。',
        'actions' => '<a href="'.route('admin.customer-tabs.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規タブ</a>',
    ])

    <div class="space-y-3">
        {{-- 「全て」は並び替えの対象外（常に先頭。中の荷主は荷主マスタの順） --}}
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 px-5 py-4 flex items-center gap-3">
            <span class="w-6 shrink-0" aria-hidden="true"></span>
            <span class="rounded-full bg-primary text-white text-sm px-3 py-1">全て</span>
            <span class="text-sm text-gray-500">すべての荷主（最初からあるタブで、変更・削除・並び替えはできません。荷主の順番は荷主マスタの順です）</span>
        </div>

        <div class="space-y-3" data-sortable="{{ route('admin.customer-tabs.reorder') }}" data-sortable-axis="y">
            @foreach ($tabs as $tab)
                <div data-sortable-item="{{ $tab->id }}"
                     class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 px-5 py-4 hover:ring-primary/30 transition-colors">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span data-sortable-handle title="ドラッグしてタブの順番を変える" aria-label="ドラッグしてタブの順番を変える"
                                  class="grid place-items-center w-6 h-8 shrink-0 rounded text-gray-400 hover:bg-primary-light hover:text-primary">
                                <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5" aria-hidden="true">
                                    <path d="M7 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm0 6a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm-1.5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm-1.5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16 16a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z"/>
                                </svg>
                            </span>
                            <span class="rounded-full bg-primary-light text-primary font-medium text-sm px-3 py-1">{{ $tab->name }}</span>
                            <span class="text-sm text-gray-500">{{ $tab->customers->count() }} 件</span>
                        </div>
                        <div class="text-sm whitespace-nowrap">
                            @include('partials.edit-button', ['href' => route('admin.customer-tabs.edit', $tab)])
                            @include('partials.delete-button', ['action' => route('admin.customer-tabs.destroy', $tab), 'name' => $tab->name])
                        </div>
                    </div>

                    {{-- タブの中の荷主。荷主をつかんで横に動かすと、工数入力でこのタブを押したときの並びが変わる --}}
                    @if ($tab->customers->isNotEmpty())
                        <div class="mt-3 ml-9 flex flex-wrap gap-2"
                             data-sortable="{{ route('admin.customer-tabs.customers.reorder', $tab) }}" data-sortable-axis="x">
                            @foreach ($tab->customers as $customer)
                                <span data-sortable-item="{{ $customer->id }}" data-sortable-handle title="ドラッグして順番を変える"
                                      class="inline-flex items-center gap-1 rounded-lg bg-paper px-3 py-1.5 text-sm ring-1 ring-black/5 hover:ring-primary/40 {{ $customer->is_active ? 'text-gray-700' : 'text-gray-400' }}">
                                    <svg viewBox="0 0 20 20" fill="currentColor" class="w-3.5 h-3.5 text-gray-300" aria-hidden="true">
                                        <path d="M7 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm0 6a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm-1.5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm-1.5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16 16a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z"/>
                                    </svg>
                                    {{ $customer->name }}{{ $customer->is_active ? '' : '（無効）' }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endsection
