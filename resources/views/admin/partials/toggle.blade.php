{{-- オン/オフの切り替え。チェックを外したときも送られるよう hidden で 0 を先に置く --}}
<label class="inline-flex items-center gap-3 cursor-pointer select-none">
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" autocomplete="off" name="{{ $name }}" value="1" class="peer sr-only" @checked($checked)>
    <span class="relative w-11 h-6 rounded-full bg-gray-300 transition peer-checked:bg-teal
                 after:absolute after:top-0.5 after:left-0.5 after:w-5 after:h-5 after:rounded-full after:bg-white after:shadow after:transition
                 peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40"></span>
    <span class="text-sm text-gray-700">{{ $label }}</span>
</label>
