{{-- 一覧画面の見出し。$title と、任意で右側のボタン（$actions に HTML） --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-xl md:text-2xl font-bold text-primary">{{ $title }}</h1>
        @if (! empty($subtitle))
            <p class="text-sm text-gray-500 mt-1">{{ $subtitle }}</p>
        @endif
    </div>
    @if (! empty($actions))
        <div class="flex flex-wrap items-center gap-2">{!! $actions !!}</div>
    @endif
</div>
