@extends('layouts.app')

@section('title', '勤務地マスタ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => '勤務地マスタ',
        // ジンジャーのロゴは白地で見えるように、白いボタンにする
        'actions' => '<a href="'.route('admin.bases.import').'" class="touch-button inline-flex items-center gap-2 bg-white hover:bg-gray-50 text-primary text-sm font-bold pl-3 pr-4 py-1.5 rounded-md ring-1 ring-black/10 shadow-sm hover:shadow-md transition">'
            .'<img src="/images/jinjer.png" alt="ジンジャー" class="h-7 w-auto">から取り込む</a>',
    ])

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-primary text-white text-left">
                <tr>
                    <th class="px-4 py-3">勤務地名</th>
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
                        <td class="px-4 py-3 tabular-nums {{ $base->jinjer_work_location_id ? '' : 'text-gray-300' }}">{{ $base->jinjer_work_location_id ?? '—' }}</td>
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
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">勤務地がまだありません。「ジンジャーから取り込む」で追加してください。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
