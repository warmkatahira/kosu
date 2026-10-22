@extends('layouts.app')

@section('title', '従業員マスタ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => '従業員マスタ',
        'subtitle' => $base->name.' の従業員です。工数入力の画面にこの順で並びます。',
        // ジンジャーのロゴは白地で見えるように、白いボタンにする
        'actions' => '<a href="'.route('admin.employees.import').'" class="touch-button inline-flex items-center gap-2 bg-white hover:bg-gray-50 text-primary text-sm font-bold pl-3 pr-4 py-1.5 rounded-md ring-1 ring-black/10 shadow-sm hover:shadow-md transition">'
            .'<img src="/images/jinjer.png" alt="ジンジャー" class="h-7 w-auto">から取り込む</a>'
            .'<a href="'.route('admin.employees.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規従業員</a>',
    ])

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-primary text-white text-left">
                <tr>
                    <th class="px-4 py-3 whitespace-nowrap">表示順</th>
                    <th class="px-4 py-3">氏名</th>
                    <th class="px-4 py-3 whitespace-nowrap">ジンジャー従業員ID</th>
                    <th class="px-4 py-3">状態</th>
                    <th class="px-4 py-3 text-right">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($employees as $employee)
                    <tr class="hover:bg-primary-light transition-colors">
                        <td class="px-4 py-3 tabular-nums text-gray-500">{{ $employee->sort_order }}</td>
                        <td class="px-4 py-3 font-medium">{{ $employee->name }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $employee->jinjer_employee_id }}</td>
                        <td class="px-4 py-3">@include('admin.partials.status-badge', ['active' => $employee->is_active])</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @include('partials.edit-button', ['href' => route('admin.employees.edit', $employee)])
                            @include('partials.delete-button', ['action' => route('admin.employees.destroy', $employee), 'name' => $employee->name])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">従業員がまだいません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
