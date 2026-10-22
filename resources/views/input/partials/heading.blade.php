{{-- 入力画面の見出し（従業員名・日付・確定済みの表示）とエラー --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex items-center gap-3">
        <a href="{{ route('input.index', ['date' => $date->toDateString()]) }}"
           class="touch-button grid place-items-center w-10 h-10 rounded-full bg-white ring-1 ring-black/5 text-primary hover:bg-primary-light"
           aria-label="従業員の選択へ戻る">
            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-xl md:text-2xl font-bold text-primary">{{ $employee->name }}</h1>
            <p class="text-sm text-gray-500">{{ $date->isoFormat('YYYY年M月D日（ddd）') }}</p>
        </div>
    </div>

    @if ($record)
        <span class="rounded-full bg-teal-light text-teal-dark text-sm px-3 py-1">
            確定済（{{ $record->confirmed_at->format('n/j H:i') }}{{ $record->confirmedBy ? '・'.$record->confirmedBy->name : '' }}）
        </span>
    @endif
</div>

@include('admin.partials.errors')
