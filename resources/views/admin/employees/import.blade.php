@extends('layouts.app')

@section('title', 'ジンジャーから従業員を取り込む')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'ジンジャーから従業員を取り込む',
        'subtitle' => 'ジンジャーの勤務地が '.$base->name.' の従業員です。登録済みの人を選ぶと、氏名をジンジャーに合わせます（所属は変わりません）。',
    ])

    @include('admin.partials.errors')

    @if (auth()->user()->isAdmin())
        <form method="POST" action="{{ route('admin.employees.import.storeAll') }}"
              onsubmit="return confirm('全勤務地の従業員を取り込みます。登録済みの人は、氏名だけをジンジャーに合わせます（所属は変わりません）。よろしいですか？')"
              class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-4 mb-6 flex flex-wrap items-center justify-between gap-3">
            @csrf
            <p class="text-sm text-gray-600">全勤務地の従業員を、ジンジャーの勤務地に合わせてまとめて取り込めます（未登録の退職者は除く）。</p>
            <button type="submit" class="bg-teal hover:bg-teal-dark text-white text-sm px-4 py-2 rounded-md">全勤務地をまとめて取り込む</button>
        </form>
    @endif

    @if ($error)
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-red-200 p-6 max-w-xl">
            <p class="text-red-700 mb-4">{{ $error }}</p>
            <a href="{{ route('admin.employees.import') }}" class="inline-block bg-primary text-white px-5 py-2.5 rounded-lg">もう一度取得する</a>
        </div>
    @else
        <form method="POST" action="{{ route('admin.employees.import.store') }}">
            @csrf

            <div class="flex flex-wrap items-center gap-4 mb-3 text-sm">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" autocomplete="off" id="check-all-new" class="accent-primary w-4 h-4">
                    未登録の在籍者をすべて選ぶ
                </label>
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" autocomplete="off" id="show-retired" class="accent-primary w-4 h-4">
                    退職者も表示する
                </label>
            </div>

            <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto mb-4">
                <table class="w-full text-sm">
                    <thead class="bg-primary text-white text-left">
                        <tr>
                            <th class="px-4 py-3 w-10"><span class="sr-only">選択</span></th>
                            <th class="px-4 py-3 whitespace-nowrap">ジンジャー従業員ID</th>
                            <th class="px-4 py-3">氏名（ジンジャー）</th>
                            <th class="px-4 py-3 whitespace-nowrap">在籍区分</th>
                            <th class="px-4 py-3">このシステム</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as ['jinjer' => $jinjer, 'employee' => $employee])
                            @php
                                $inOtherBase = $employee && $employee->base_id !== $base->id;
                                $nameDiffers = $employee && $employee->name !== $jinjer->name;
                            @endphp
                            <tr class="{{ $jinjer->isRetired ? 'retired-row hidden text-gray-400' : '' }}">
                                <td class="px-4 py-3">
                                    <input type="checkbox" autocomplete="off" name="jinjer_ids[]" value="{{ $jinjer->id }}" class="accent-primary w-4 h-4"
                                           @if (! $employee && ! $jinjer->isRetired) data-new @endif
                                           @checked(in_array($jinjer->id, (array) old('jinjer_ids', []), true))
                                           aria-label="{{ $jinjer->name }} を選ぶ">
                                </td>
                                <td class="px-4 py-3 tabular-nums">{{ $jinjer->id }}</td>
                                <td class="px-4 py-3 font-medium">{{ $jinjer->name }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $jinjer->isRetired ? '退職' : ($jinjer->enrollment ?? '—') }}</td>
                                <td class="px-4 py-3">
                                    @if (! $employee)
                                        <span class="text-gray-400">未登録</span>
                                    @elseif ($inOtherBase)
                                        <span class="text-accent">{{ auth()->user()->isAdmin() ? $employee->base->name : '他の勤務地' }} に登録済み</span>
                                    @else
                                        <span class="text-teal-dark">登録済み</span>
                                        @if ($nameDiffers)
                                            <span class="block text-xs text-accent">氏名が違います（{{ $employee->name }}）</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">ジンジャーに、この勤務地の従業員がいません。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white text-sm px-6 py-2.5 rounded-md">選んだ従業員を取り込む</button>
                <a href="{{ route('admin.employees.index') }}" class="text-sm text-gray-500 hover:underline">キャンセル</a>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    <script>
        document.getElementById('check-all-new')?.addEventListener('change', (e) => {
            document.querySelectorAll('input[data-new]').forEach((box) => (box.checked = e.target.checked));
        });
        document.getElementById('show-retired')?.addEventListener('change', (e) => {
            document.querySelectorAll('.retired-row').forEach((row) => row.classList.toggle('hidden', ! e.target.checked));
        });
    </script>
@endpush
