@extends('layouts.app')

@section('title', '工数入力')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="text-xl md:text-2xl font-bold text-primary">工数入力</h1>
            <p class="text-sm text-gray-500 mt-1">自分の名前を押してください。ジンジャーから稼働時間を取得します。</p>
        </div>

        <form method="GET" action="{{ route('input.index') }}" data-auto-submit class="flex items-center gap-2">
            <label for="date" class="text-sm text-gray-600">日付</label>
            <input id="date" name="date" type="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}"
                   class="rounded-md border border-gray-300 bg-white px-3 py-2 text-base">
            <noscript><button class="px-3 py-2 rounded-md bg-primary text-white text-sm">表示</button></noscript>
        </form>
    </div>

    @if ($employees->isEmpty())
        <div class="bg-white rounded-xl p-10 text-center text-gray-400">
            {{ $base->name }} に従業員が登録されていません。
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4">
            @foreach ($employees as $employee)
                @php $record = $records->get($employee->id); @endphp
                <a href="{{ route('input.show', ['employee' => $employee, 'date' => $date->toDateString()]) }}"
                   class="touch-button relative flex flex-col justify-center min-h-24 rounded-xl px-4 py-4 shadow-sm ring-1 transition active:scale-[0.98]
                          {{ $record ? 'bg-teal-light ring-teal/30' : 'bg-white ring-black/5 hover:ring-primary/40' }}">
                    <span class="text-lg font-bold leading-tight">{{ $employee->name }}</span>
                    @if ($record)
                        <span class="mt-1 text-sm text-teal-dark">確定済　{{ \App\Support\Minutes::japanese($record->working_minutes) }}</span>
                    @else
                        <span class="mt-1 text-sm text-gray-400">未入力</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
@endsection
