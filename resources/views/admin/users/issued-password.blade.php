{{-- 案内メールで伝えられなかった初期パスワード。保存していないので、平文を見られるのはこの画面の1回だけ --}}
@if ($issued = session('issuedPassword'))
    <div class="mb-4 rounded-lg bg-accent-light border border-accent/40 px-4 py-3 text-sm">
        <p class="font-bold text-primary">初期パスワードを本人に伝えてください</p>
        <p class="text-xs text-gray-500 mt-1">{{ $issued['reason'] }}この画面を離れると二度と表示できません。{{ $issued['must_change_password'] ? '初回ログイン時に変更が必要です。' : '' }}</p>
        <ul class="mt-3 space-y-0.5">
            <li>氏名：<span class="font-medium">{{ $issued['name'] }}</span></li>
            <li>ログインURL：<span class="font-medium">{{ route('login') }}</span></li>
            <li>ログインID：<span class="font-medium">{{ $issued['login_id'] }}</span></li>
            <li>初期パスワード：<span class="font-bold">{{ $issued['password'] }}</span></li>
        </ul>
    </div>
@endif
