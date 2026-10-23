{{-- 入力画面の見出し（従業員名・日付・確定済みの表示）とエラー --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex items-center gap-4">
        {{-- タブレットで押しやすいよう、文字付きの大きめのボタンにする --}}
        <a href="{{ route('input.index', ['date' => $date->toDateString()]) }}"
           class="touch-button inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-white pl-3 pr-5 py-3 text-base font-bold text-primary shadow-sm ring-1 ring-primary/30 hover:bg-primary hover:text-white active:scale-95 transition"
           aria-label="従業員の選択へ戻る">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            戻る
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
