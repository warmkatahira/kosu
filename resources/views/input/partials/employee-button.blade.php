{{-- 工数入力の一覧の従業員ボタン。$record があれば確定済みとして出す --}}
{{-- 上の色帯と右上のチェックで、確定済みかどうかを遠目でも分かるようにする --}}
<a href="{{ route('input.show', ['employee' => $employee, 'date' => $date->toDateString()]) }}"
   data-loading-overlay="勤怠管理システムから稼働時間を取得しています…"
   class="touch-button group relative flex flex-col items-center justify-center gap-3 text-center min-h-36 overflow-hidden rounded-2xl px-4 pt-6 pb-5 ring-1 transition duration-200
          hover:-translate-y-0.5 hover:shadow-lg active:translate-y-0 active:scale-[0.97] active:shadow-sm
          {{ $record
              ? 'bg-linear-to-b from-teal-light to-white ring-teal/30 shadow-sm shadow-teal/10 hover:shadow-teal/20'
              : 'bg-white ring-black/5 shadow-sm shadow-primary/5 hover:ring-primary/30 hover:shadow-primary/10' }}">
    <span class="absolute inset-x-0 top-0 h-1.5 {{ $record ? 'bg-teal' : 'bg-linear-to-r from-accent via-teal to-[#c8664f] opacity-70 group-hover:opacity-100 transition' }}" aria-hidden="true"></span>

    @if ($record)
        <span class="absolute top-3 right-3 flex items-center justify-center w-7 h-7 rounded-full bg-teal text-white shadow-sm" aria-hidden="true">
            <svg viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4">
                <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/>
            </svg>
        </span>
    @endif

    <span class="text-2xl md:text-3xl font-bold leading-tight tracking-wide {{ $record ? 'text-teal-dark' : 'text-primary' }}">{{ $employee->name }}</span>

    @if ($record)
        <span class="inline-flex items-center gap-1.5 rounded-full bg-teal/15 px-3 py-1 text-sm font-medium text-teal-dark">
            確定済
            <span class="font-bold tabular-nums">{{ \App\Support\Minutes::japanese($record->working_minutes) }}</span>
        </span>
    @else
        <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-500 transition group-hover:bg-primary group-hover:text-white">
            未入力
            <svg viewBox="0 0 20 20" fill="currentColor" class="w-3.5 h-3.5 transition-transform group-hover:translate-x-0.5" aria-hidden="true">
                <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/>
            </svg>
        </span>
    @endif
</a>
