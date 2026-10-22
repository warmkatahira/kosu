{{--
    一覧の「削除」ボタン（押すと確認してから DELETE を送る）。
    $action・$name（確認文の「〇〇を削除しますか？」に使う）。確認文や文言を変えるときは $confirm・$label。
--}}
<form method="POST" action="{{ $action }}" class="inline-flex align-middle ml-2"
      onsubmit="return confirm(@js($confirm ?? '「'.$name.'」を削除しますか？'))">
    @csrf @method('DELETE')
    <button class="touch-button inline-flex items-center gap-1.5 rounded-lg bg-red-50 px-3 py-1.5 text-xs font-bold text-red-600 ring-1 ring-red-200 transition hover:bg-red-600 hover:text-white hover:ring-red-600 hover:shadow-md hover:shadow-red-600/20 active:scale-95">
        <svg viewBox="0 0 20 20" fill="currentColor" class="w-3.5 h-3.5" aria-hidden="true">
            <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd"/>
        </svg>
        {{ $label ?? '削除' }}
    </button>
</form>
