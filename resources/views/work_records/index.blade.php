@extends('layouts.app')

@section('title', '工数実績')

@php use App\Support\Minutes; @endphp

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
        <h1 class="text-xl md:text-2xl font-bold text-primary">工数実績</h1>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('workRecords.index') }}" data-auto-submit class="flex flex-wrap items-center gap-2">
                <label for="month" class="sr-only">対象月</label>
                <input id="month" name="month" type="month" autocomplete="off" value="{{ $month->format('Y-m') }}"
                       class="rounded-md border border-gray-300 bg-white px-3 py-2">
                {{-- 従業員を変えても選んだ日はそのまま。月を変えたときは日を外す（下のスクリプト） --}}
                @if ($day)
                    <input id="day" type="hidden" name="day" value="{{ $day->day }}">
                @endif
                <label for="employee_id" class="sr-only">従業員</label>
                <select id="employee_id" name="employee_id" class="rounded-md border border-gray-300 bg-white px-3 py-2">
                    <option value="">全従業員</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected($employeeId === $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
                <noscript><button class="px-3 py-2 rounded-md bg-primary text-white text-sm">表示</button></noscript>
            </form>
            <a href="{{ route('workRecords.export', request()->only('month', 'day', 'employee_id')) }}"
               class="bg-teal hover:bg-teal-dark text-white text-sm px-4 py-2 rounded-md">CSVダウンロード</a>
        </div>
    </div>

    <script>
        document.getElementById('month').addEventListener('change', () => document.getElementById('day')?.remove());
    </script>

    {{-- カレンダー（日を押すとその日の実績だけ。もう一度押すと月全体に戻る） --}}
    @php
        $calendarQuery = array_filter(['employee_id' => $employeeId]);
        $today = \Carbon\CarbonImmutable::today();
        $prevMonth = $month->subMonthNoOverflow();
        $nextMonth = $month->addMonthNoOverflow();
    @endphp
    <div class="grid lg:grid-cols-[22rem_1fr] gap-6 mb-6 items-start">
    <section class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-4">
        <div class="flex items-center justify-between mb-3">
            <a href="{{ route('workRecords.index', $calendarQuery + ['month' => $prevMonth->format('Y-m')]) }}"
               class="touch-button rounded-md px-3 py-1.5 text-gray-500 hover:bg-primary-light hover:text-primary" aria-label="前の月">‹</a>
            <a href="{{ route('workRecords.index', $calendarQuery + ['month' => $month->format('Y-m')]) }}"
               class="font-bold text-primary {{ $day ? 'hover:underline' : '' }}" title="月全体を表示">{{ $month->format('Y年n月') }}</a>
            <a href="{{ route('workRecords.index', $calendarQuery + ['month' => $nextMonth->format('Y-m')]) }}"
               class="touch-button rounded-md px-3 py-1.5 text-gray-500 hover:bg-primary-light hover:text-primary" aria-label="次の月">›</a>
        </div>
        <div class="grid grid-cols-7 gap-1 text-center text-xs">
            @foreach (['日', '月', '火', '水', '木', '金', '土'] as $index => $weekday)
                <div class="py-1 font-medium {{ $index === 0 ? 'text-red-500' : ($index === 6 ? 'text-blue-500' : 'text-gray-400') }}">{{ $weekday }}</div>
            @endforeach
            @for ($blank = 0; $blank < $month->dayOfWeek; $blank++)
                <div></div>
            @endfor
            @foreach (range(1, $month->daysInMonth) as $dayOfMonth)
                @php
                    $date = $month->setDay($dayOfMonth);
                    $count = $dailyCounts->get($date->toDateString(), 0);
                    $isSelected = $day?->isSameDay($date) ?? false;
                    $holidayName = $holidays[$date->toDateString()] ?? null;
                @endphp
                <a href="{{ route('workRecords.index', $calendarQuery + ['month' => $month->format('Y-m')] + ($isSelected ? [] : ['day' => $dayOfMonth])) }}"
                   @if ($isSelected) aria-current="date" @endif
                   @if ($holidayName) title="{{ $holidayName }}" @endif
                   class="flex flex-col items-center justify-center rounded-lg py-1.5 min-h-12 transition
                          {{ $isSelected ? 'bg-primary text-white' : 'hover:bg-primary-light' }}
                          {{ ! $isSelected && $date->isSameDay($today) ? 'ring-2 ring-accent' : '' }}">
                    <span class="text-sm tabular-nums {{ $isSelected ? 'font-bold' : ($date->isSunday() || $holidayName ? 'text-red-500' : ($date->isSaturday() ? 'text-blue-500' : '')) }}">{{ $dayOfMonth }}</span>
                    @if ($holidayName)
                        <span class="max-w-full truncate px-0.5 text-[9px] leading-tight {{ $isSelected ? 'text-white/80' : 'text-red-400' }}">{{ $holidayName }}</span>
                    @endif
                    @if ($count > 0)
                        <span class="text-[10px] leading-none tabular-nums {{ $isSelected ? 'text-white/80' : 'text-teal-dark' }}">{{ $count }}件</span>
                    @endif
                </a>
            @endforeach
        </div>
        <p class="mt-3 text-xs text-gray-400">
            @if ($day)
                {{ $day->isoFormat('M月D日（ddd）') }} を表示中。<a href="{{ route('workRecords.index', $calendarQuery + ['month' => $month->format('Y-m')]) }}" class="text-primary underline">月全体に戻す</a>
            @else
                日を押すと、その日の実績だけを表示します。
            @endif
        </p>
    </section>

    {{-- 荷主別の合計 --}}
    <section class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-5">
        <h2 class="text-sm font-bold text-gray-600 mb-3">荷主別の合計（{{ $day ? $day->isoFormat('YYYY年M月D日（ddd）') : $month->format('Y年n月') }}）</h2>
        @if ($customerTotals->isEmpty())
            <p class="text-sm text-gray-400">{{ $day ? 'この日' : 'この月' }}の実績はまだありません。</p>
        @else
            @php $grandTotal = $customerTotals->sum('total_minutes'); @endphp
            <ul class="space-y-2">
                @foreach ($customerTotals as $row)
                    <li class="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 text-sm">
                        <span class="truncate {{ $row->isSupport() ? 'text-accent font-medium' : '' }}">{{ $row->label() }}</span>
                        <span class="h-2.5 rounded-full bg-gray-100 overflow-hidden">
                            <span class="block h-full bg-teal" style="width: {{ $grandTotal ? round($row->total_minutes / $grandTotal * 100, 1) : 0 }}%"></span>
                        </span>
                        <span class="tabular-nums font-medium text-right w-28">
                            {{ Minutes::format((int) $row->total_minutes) }}
                            <span class="text-xs text-gray-400">（{{ Minutes::toHours((int) $row->total_minutes) }}h）</span>
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 pt-3 border-t border-gray-100 text-sm text-right tabular-nums">合計 <span class="font-bold">{{ Minutes::format((int) $grandTotal) }}</span></p>
        @endif
    </section>
    </div>

    {{-- 応援（出した時間＝この拠点の人が他の拠点へ行った時間／受けた時間＝他の拠点の人がこの拠点へ来た時間） --}}
    @php
        $supportOutTotals = $customerTotals->filter(fn ($row) => $row->isSupport())->values();
        $supportOutTotal = (int) $supportOutTotals->sum('total_minutes');
        $supportInTotal = (int) $supportInTotals->sum('total_minutes');
    @endphp
    <section class="grid md:grid-cols-2 gap-4 mb-6">
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-5">
            <div class="flex items-baseline justify-between gap-3 mb-3">
                <h2 class="text-sm font-bold text-gray-600">応援に出した時間</h2>
                <span class="text-lg font-bold tabular-nums text-accent">{{ Minutes::format($supportOutTotal) }}</span>
            </div>
            <p class="text-xs text-gray-400 mb-2">{{ $base->name }} の人が、ほかの拠点へ応援に行った時間</p>
            @forelse ($supportOutTotals as $row)
                <div class="flex justify-between py-1.5 text-sm border-t border-gray-100">
                    <span>{{ $row->supportBase?->name ?? '（削除された拠点）' }}</span>
                    <span class="tabular-nums font-medium">{{ Minutes::format((int) $row->total_minutes) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-400">ありません。</p>
            @endforelse
        </div>

        <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-5">
            <div class="flex items-baseline justify-between gap-3 mb-3">
                <h2 class="text-sm font-bold text-gray-600">応援を受けた時間</h2>
                <span class="text-lg font-bold tabular-nums text-teal-dark">{{ Minutes::format($supportInTotal) }}</span>
            </div>
            <p class="text-xs text-gray-400 mb-2">ほかの拠点の人が、{{ $base->name }} へ応援に来た時間{{ $employeeId ? '（従業員の絞り込みは使いません）' : '' }}</p>
            @forelse ($supportInTotals as $row)
                <div class="flex justify-between py-1.5 text-sm border-t border-gray-100">
                    <span>{{ $fromBases->get($row->from_base_id)?->name ?? '（削除された拠点）' }} から</span>
                    <span class="tabular-nums font-medium">{{ Minutes::format((int) $row->total_minutes) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-400">ありません。</p>
            @endforelse
        </div>
    </section>

    {{-- 日ごとの実績 --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-primary text-white text-left">
                <tr>
                    <th class="px-4 py-3 whitespace-nowrap">勤務日</th>
                    <th class="px-4 py-3 whitespace-nowrap">従業員</th>
                    <th class="px-4 py-3 whitespace-nowrap">稼働</th>
                    <th class="px-4 py-3 whitespace-nowrap">荷主数</th>
                    <th class="px-4 py-3 whitespace-nowrap">確定</th>
                    <th class="px-4 py-3 text-right whitespace-nowrap">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($records as $record)
                    <tr class="align-top hover:bg-primary-light transition-colors">
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums">{{ $record->work_date->isoFormat('M/D（ddd）') }}</td>
                        <td class="px-4 py-3 whitespace-nowrap font-medium">{{ $record->employee->name }}</td>
                        <td class="px-4 py-3 whitespace-nowrap tabular-nums">
                            {{ Minutes::japanese($record->working_minutes) }}
                            <span class="block text-xs text-gray-400">{{ $record->attended_at->format('H:i') }}〜{{ $record->left_at->format('H:i') }}</span>
                            {{-- 本人が追加した残業。残業申請と合っているか確かめられるように出す --}}
                            @if ($record->overtime_minutes > 0)
                                <span class="mt-1 inline-block rounded-full bg-accent-light px-2 py-0.5 text-xs font-bold text-primary">残業 {{ Minutes::format($record->overtime_minutes) }}</span>
                            @endif
                        </td>
                        {{-- 内訳を全部並べると行が崩れるので、割り振った荷主の数だけ出す（中身は「修正」で見られる） --}}
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1 rounded-full bg-paper px-2.5 py-0.5 text-xs"
                                  title="{{ $record->details->map(fn ($detail) => $detail->label().' '.Minutes::format($detail->minutes))->join('、') }}">
                                <span class="font-bold tabular-nums">{{ $record->details->count() }}</span>社
                            </span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-500">
                            {{ $record->confirmed_at->format('n/j H:i') }}
                            <span class="block">{{ $record->confirmedBy?->name }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @include('partials.edit-button', [
                                'href' => route('input.show', ['employee' => $record->employee, 'date' => $record->work_date->toDateString()]),
                                'label' => '修正',
                            ])
                            @include('partials.delete-button', [
                                'action' => route('workRecords.destroy', $record),
                                'confirm' => "{$record->employee->name} さんの {$record->work_date->format('n/j')} の工数を取り消しますか？",
                                'label' => '取消',
                            ])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">{{ $day ? 'この日' : 'この月' }}の実績はまだありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $records->links() }}</div>
@endsection
