@extends('layouts.app')

@section('title', '分析')

@section('content')
    @include('admin.partials.page-header', [
        'title' => '分析',
        'subtitle' => 'ユーザーマスタで「分析を見られる」をオンにした人だけが見られる画面です。',
    ])

    {{-- 中身はこれから作る --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 px-6 py-16 text-center">
        <svg viewBox="0 0 20 20" fill="currentColor" class="mx-auto w-10 h-10 text-gray-300" aria-hidden="true">
            <path d="M15.5 2A1.5 1.5 0 0 0 14 3.5v13a1.5 1.5 0 0 0 1.5 1.5h1a1.5 1.5 0 0 0 1.5-1.5v-13A1.5 1.5 0 0 0 16.5 2h-1ZM9.5 6A1.5 1.5 0 0 0 8 7.5v9A1.5 1.5 0 0 0 9.5 18h1a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 10.5 6h-1ZM3.5 10A1.5 1.5 0 0 0 2 11.5v5A1.5 1.5 0 0 0 3.5 18h1A1.5 1.5 0 0 0 6 16.5v-5A1.5 1.5 0 0 0 4.5 10h-1Z"/>
        </svg>
        <p class="mt-3 font-medium text-gray-500">準備中です</p>
        <p class="mt-1 text-sm text-gray-400">分析の内容はこれから追加します。</p>
    </div>
@endsection
