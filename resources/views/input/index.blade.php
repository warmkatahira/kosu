@extends('layouts.app')

@section('title', '工数入力')

@section('content')
    <div class="mb-4">
        <h1 class="text-xl md:text-2xl font-bold text-primary">工数入力</h1>
        <p class="text-sm text-gray-500 mt-1">自分の名前を押してください。勤怠管理システムから稼働時間を取得します。</p>
    </div>

    {{--
        日付は、選んでいる日の前後3日を並べてタッチで切り替える。
        未来の日は選べないので薄く出す。もっと前の日は矢印（1週間ずつ）かカレンダーで選ぶ。
    --}}
    @php
        $today = today()->toImmutable();
        $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
        $days = collect(range(-3, 3))->map(fn (int $offset) => $date->addDays($offset));
        $previousWeek = $date->subDays(7);
        $nextWeek = $date->addDays(7)->min($today);
    @endphp
    <div class="mb-6 flex items-stretch gap-2 rounded-2xl bg-white p-2 shadow-sm ring-1 ring-black/5">
        <a href="{{ route('input.index', ['date' => $previousWeek->toDateString()]) }}" aria-label="1週間前へ"
           class="touch-button flex w-12 shrink-0 items-center justify-center rounded-xl text-primary hover:bg-primary-light transition">
            <svg viewBox="0 0 20 20" fill="currentColor" class="w-6 h-6" aria-hidden="true">
                <path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02Z" clip-rule="evenodd"/>
            </svg>
        </a>

        <div class="grid flex-1 grid-cols-7 gap-1.5">
            @foreach ($days as $day)
                @php
                    $isSelected = $day->isSameDay($date);
                    $isFuture = $day->gt($today);
                    $weekdayColor = match ($day->dayOfWeek) {
                        0 => 'text-red-500',
                        6 => 'text-blue-500',
                        default => 'text-gray-500',
                    };
                    $caption = match (true) {
                        $day->isSameDay($today) => '今日',
                        $day->isSameDay($today->subDay()) => '昨日',
                        default => $weekdays[$day->dayOfWeek],
                    };
                @endphp
                @if ($isFuture)
                    <span class="flex flex-col items-center justify-center rounded-xl py-2 opacity-30" aria-disabled="true">
                        <span class="text-xs text-gray-400">{{ $day->format('n月') }}</span>
                        <span class="text-2xl font-bold tabular-nums text-gray-400">{{ $day->day }}</span>
                        <span class="text-xs text-gray-400">{{ $weekdays[$day->dayOfWeek] }}</span>
                    </span>
                @else
                    <a href="{{ route('input.index', ['date' => $day->toDateString()]) }}" @if ($isSelected) aria-current="date" @endif
                       class="touch-button flex flex-col items-center justify-center rounded-xl py-2 transition active:scale-95
                              {{ $isSelected ? 'bg-primary text-white shadow-md shadow-primary/30' : 'hover:bg-primary-light' }}">
                        <span class="text-xs {{ $isSelected ? 'text-white/70' : 'text-gray-400' }}">{{ $day->format('n月') }}</span>
                        <span class="text-2xl font-bold tabular-nums {{ $isSelected ? '' : 'text-primary' }}">{{ $day->day }}</span>
                        <span class="text-xs font-medium {{ $isSelected ? 'text-white' : $weekdayColor }}">{{ $caption }}</span>
                    </a>
                @endif
            @endforeach
        </div>

        @if ($date->lt($today))
            <a href="{{ route('input.index', ['date' => $nextWeek->toDateString()]) }}" aria-label="1週間後へ"
               class="touch-button flex w-12 shrink-0 items-center justify-center rounded-xl text-primary hover:bg-primary-light transition">
                <svg viewBox="0 0 20 20" fill="currentColor" class="w-6 h-6" aria-hidden="true">
                    <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/>
                </svg>
            </a>
        @else
            <span class="flex w-12 shrink-0 items-center justify-center text-gray-300" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="currentColor" class="w-6 h-6">
                    <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/>
                </svg>
            </span>
        @endif

        <div class="flex shrink-0 flex-col gap-1.5 border-l border-gray-200 pl-2">
            @unless ($date->isSameDay($today))
                <a href="{{ route('input.index') }}"
                   class="touch-button flex flex-1 items-center justify-center rounded-xl bg-accent-light px-3 text-sm font-bold text-primary hover:bg-accent/40 transition">今日</a>
            @endunless

            {{-- もっと前の日はカレンダーから --}}
            <form method="GET" action="{{ route('input.index') }}" data-auto-submit class="flex flex-1">
                <input id="date" name="date" type="date" autocomplete="off" value="{{ $date->toDateString() }}" max="{{ $today->toDateString() }}" class="sr-only" tabindex="-1">
                <button type="button" data-open-calendar aria-label="カレンダーから選ぶ"
                        class="touch-button flex flex-1 items-center justify-center gap-1 rounded-xl px-3 text-sm text-gray-500 hover:bg-primary-light hover:text-primary transition">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd"/>
                    </svg>
                    <span class="hidden sm:inline">カレンダー</span>
                </button>
            </form>
        </div>
    </div>

    <script>
        document.querySelector('[data-open-calendar]').addEventListener('click', () => {
            const input = document.getElementById('date');
            try {
                input.showPicker();
            } catch (e) {
                input.focus();
            }
        });
    </script>

    @if ($employees->isEmpty())
        <div class="bg-white rounded-xl p-10 text-center text-gray-400">
            {{ $base->name }} に従業員が登録されていません。
        </div>
    @else
        @if ($pendingEmployees->isNotEmpty())
            <section class="mb-8">
                <h2 class="flex items-center gap-2 mb-3 text-sm font-bold tracking-wide text-primary">
                    <span class="w-2.5 h-2.5 rounded-full bg-accent" aria-hidden="true"></span>
                    未入力
                    <span class="rounded-full bg-accent-light px-2 py-0.5 text-xs font-bold tabular-nums text-primary">{{ $pendingEmployees->count() }}人</span>
                </h2>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4">
                    @foreach ($pendingEmployees as $employee)
                        @include('input.partials.employee-button', ['record' => null])
                    @endforeach
                </div>
            </section>
        @else
            <div class="mb-8 flex items-center justify-center gap-2 rounded-2xl bg-teal-light px-4 py-6 font-bold text-teal-dark ring-1 ring-teal/30">
                <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd"/>
                </svg>
                全員の工数が確定しました
            </div>
        @endif

        {{-- 確定済みの人は、修正や確認のために下にまとめて出す --}}
        @if ($confirmedEmployees->isNotEmpty())
            <section>
                <h2 class="flex items-center gap-2 mb-3 pt-6 border-t border-gray-300/60 text-sm font-bold tracking-wide text-teal-dark">
                    <span class="w-2.5 h-2.5 rounded-full bg-teal" aria-hidden="true"></span>
                    確定済
                    <span class="rounded-full bg-teal-light px-2 py-0.5 text-xs font-bold tabular-nums">{{ $confirmedEmployees->count() }}人</span>
                </h2>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4">
                    @foreach ($confirmedEmployees as $employee)
                        @include('input.partials.employee-button', ['record' => $records->get($employee->id)])
                    @endforeach
                </div>
            </section>
        @endif
    @endif
@endsection
