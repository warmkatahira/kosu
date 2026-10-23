@extends('layouts.app')

@section('title', '未入力')

@php use App\Support\Minutes; @endphp

@section('content')
    <div class="mb-6">
        <h1 class="text-xl md:text-2xl font-bold text-primary">未入力</h1>
        <p class="text-sm text-gray-500 mt-1">
            勤怠管理システムに打刻があるのに、工数が確定していない人です。名前を押すと工数入力の画面を開きます。
            @if ($checkedAt)
                <span class="block">打刻の確認：{{ \Carbon\Carbon::parse($checkedAt)->format('n/j H:i') }}（毎晩、過去10日ぶんを確認します）</span>
            @endif
        </p>
    </div>

    @if ($attendances->isEmpty())
        <div class="flex items-center justify-center gap-2 rounded-2xl bg-teal-light px-4 py-6 font-bold text-teal-dark ring-1 ring-teal/30">
            <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5" aria-hidden="true">
                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd"/>
            </svg>
            未入力の人はいません
        </div>
    @else
        <div class="space-y-6">
            @foreach ($attendances as $date => $rows)
                <section>
                    <h2 class="flex items-center gap-2 mb-3 text-sm font-bold tracking-wide text-primary">
                        <span class="w-2.5 h-2.5 rounded-full bg-accent" aria-hidden="true"></span>
                        {{ $rows->first()->work_date->isoFormat('M月D日（ddd）') }}
                        <span class="rounded-full bg-accent-light px-2 py-0.5 text-xs font-bold tabular-nums text-primary">{{ $rows->count() }}人</span>
                    </h2>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4">
                        @foreach ($rows as $attendance)
                            <a href="{{ route('input.show', ['employee' => $attendance->employee, 'date' => $date]) }}"
                               data-loading-overlay="勤怠管理システムから稼働時間を取得しています…"
                               class="touch-button block rounded-xl bg-white p-4 shadow-sm ring-1 ring-black/5 hover:bg-primary-light hover:ring-primary/30 transition active:scale-95">
                                <span class="block font-bold text-gray-800 truncate">{{ $attendance->employee->name }}</span>
                                <span class="block mt-1 text-xs text-gray-500 tabular-nums">
                                    {{ $attendance->attended_at->format('H:i') }}〜{{ $attendance->left_at->format('H:i') }}
                                    ・{{ Minutes::japanese($attendance->working_minutes) }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
@endsection
