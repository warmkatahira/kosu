<form method="POST" action="{{ $action }}" class="inline" onsubmit="return confirm(@js('「'.$name.'」を削除しますか？'))">
    @csrf @method('DELETE')
    <button class="text-red-500 hover:underline ml-2">削除</button>
</form>
