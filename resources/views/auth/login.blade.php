<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ログイン | 工数管理システム</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/favicon.svg">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-paper flex items-center justify-center px-4 py-10 text-gray-800">
    <div class="w-full max-w-sm">
        <div class="flex flex-col items-center gap-3 mb-7">
            <img src="/favicon.svg" alt="" class="w-16 h-16 shadow-sm rounded-2xl">
            <h1 class="text-xl font-bold text-primary tracking-wide">工数管理システム</h1>
        </div>

        <div class="bg-white rounded-2xl ring-1 ring-black/5 shadow-sm p-7">
            @if ($errors->any())
                <div class="mb-5 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            @php
                // 開発中のログインを省くための初期値（シーダーの管理者）。本番（local 以外）では空になる。
                $devLoginId = app()->isLocal() ? 'admin' : '';
                $devPassword = app()->isLocal() ? 'password' : '';
            @endphp

            <form method="POST" action="{{ route('login') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="login_id" class="block text-xs font-medium tracking-wide text-gray-500 mb-1.5">ログインID</label>
                    <input id="login_id" name="login_id" type="text" value="{{ old('login_id', $devLoginId) }}" required autofocus
                           autocomplete="username" autocapitalize="off"
                           class="w-full rounded-lg border border-gray-300 px-3 py-3 focus:border-primary focus:ring-2 focus:ring-primary/30 outline-none">
                </div>

                <div>
                    <label for="password" class="block text-xs font-medium tracking-wide text-gray-500 mb-1.5">パスワード</label>
                    <input id="password" name="password" type="password" value="{{ $devPassword }}" required autocomplete="current-password"
                           class="w-full rounded-lg border border-gray-300 px-3 py-3 focus:border-primary focus:ring-2 focus:ring-primary/30 outline-none">
                </div>

                {{-- 拠点のタブレットは毎日使うので、ログインしたままにできる --}}
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="remember" value="1" class="w-4 h-4 accent-primary" @checked(old('remember'))>
                    ログイン状態を保持する
                </label>

                <button type="submit"
                        class="touch-button w-full bg-primary hover:bg-primary-dark text-white font-medium py-3 rounded-lg transition">
                    ログイン
                </button>
            </form>
        </div>
    </div>
</body>
</html>
