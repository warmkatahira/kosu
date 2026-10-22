{{-- テキスト系の入力欄1つ。$name, $label, $value, 任意で $type / $required / $hint / $attrs --}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-gray-700 mb-1">
        {{ $label }}
        @if ($required ?? false)
            <span class="text-red-500">*</span>
        @endif
    </label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" value="{{ $value }}" autocomplete="off"
           @if ($required ?? false) required @endif {!! $attrs ?? '' !!}
           class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 focus:border-primary focus:ring-1 focus:ring-primary outline-none @error($name) border-red-400 @enderror">
    @if (! empty($hint))
        <p class="text-xs text-gray-400 mt-1">{{ $hint }}</p>
    @endif
</div>
