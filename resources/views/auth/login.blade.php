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
<body class="min-h-screen bg-paper text-gray-800">
    <div class="min-h-screen flex flex-col md:flex-row">
        {{-- 左：ブランド面（狭い画面では上部の帯になる） --}}
        <section class="login-brand relative overflow-hidden bg-primary text-white md:w-1/2 flex items-center justify-center px-8 py-12 md:py-0">
            <span class="login-blob login-blob--accent" aria-hidden="true"></span>
            <span class="login-blob login-blob--teal" aria-hidden="true"></span>
            <span class="login-blob login-blob--clay" aria-hidden="true"></span>

            <div class="relative flex flex-col items-center text-center gap-6">
                {{-- favicon と同じ時計。扇形が順に開き、針が回る --}}
                <svg viewBox="0 0 64 64" class="login-clock w-36 h-36 md:w-56 md:h-56 drop-shadow-xl" aria-hidden="true">
                    <circle cx="32" cy="32" r="26" fill="#f4f1ea"/>
                    <g class="login-clock__ticks" stroke="#2f4858" stroke-opacity=".25" stroke-width="1.2" stroke-linecap="round">
                        @foreach (range(0, 11) as $hour)
                            <line x1="32" y1="8.5" x2="32" y2="10.5" transform="rotate({{ $hour * 30 }} 32 32)"/>
                        @endforeach
                    </g>
                    <path class="login-clock__slice" style="--delay: .35s" d="M32 32 L32 13 A19 19 0 0 1 48.45 41.5 Z" fill="#e9a23b"/>
                    <path class="login-clock__slice" style="--delay: .55s" d="M32 32 L48.45 41.5 A19 19 0 0 1 22.5 48.45 Z" fill="#4f9d8f"/>
                    <path class="login-clock__slice" style="--delay: .75s" d="M32 32 L22.5 48.45 A19 19 0 0 1 15.55 22.5 Z" fill="#c8664f"/>
                    <path class="login-clock__hand login-clock__hand--hour" d="M32 32 L41 37" stroke="#2f4858" stroke-width="3.5" stroke-linecap="round"/>
                    <path class="login-clock__hand login-clock__hand--minute" d="M32 32 L32 16" stroke="#2f4858" stroke-width="2.5" stroke-linecap="round"/>
                    <circle cx="32" cy="32" r="3" fill="#2f4858"/>
                </svg>

                <div class="login-rise" style="--delay: .5s">
                    <h1 class="text-2xl md:text-3xl font-bold tracking-wider">工数管理システム</h1>
                    <p class="mt-2 text-sm md:text-base text-white/70 tracking-wide">日々の作業時間を、荷主ごとにかんたん記録</p>
                </div>
            </div>
        </section>

        {{-- 右：ログインフォーム --}}
        <main class="flex-1 flex items-center justify-center px-4 py-10">
            <div class="w-full max-w-sm">
                <div class="login-rise mb-8" style="--delay: .2s">
                    <p class="text-xs font-semibold tracking-[0.25em] text-accent">WELCOME</p>
                    <h2 class="mt-1 text-2xl font-bold text-primary">ログイン</h2>
                    <p class="mt-1 text-sm text-gray-500">ログインIDとパスワードを入力してください</p>
                </div>

                <div class="login-rise bg-white rounded-2xl ring-1 ring-black/5 shadow-lg shadow-primary/5 p-7" style="--delay: .35s">
                    @if ($errors->any())
                        <div class="login-shake mb-5 flex items-start gap-2 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700" role="alert">
                            <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5 shrink-0" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/>
                            </svg>
                            <span>{{ $errors->first() }}</span>
                        </div>
                    @endif

                    @php
                        // 開発中のログインを省くための初期値（シーダーの管理者）。本番（local 以外）では空になる。
                        $devLoginId = app()->isLocal() ? 'admin' : '';
                        $devPassword = app()->isLocal() ? 'password' : '';
                    @endphp

                    <form method="POST" action="{{ route('login') }}" class="space-y-5" data-login-form>
                        @csrf

                        <div>
                            <label for="login_id" class="block text-xs font-medium tracking-wide text-gray-500 mb-1.5">ログインID</label>
                            <div class="relative">
                                <svg viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400" aria-hidden="true">
                                    <path d="M10 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3.465 14.493a1.23 1.23 0 0 0 .41 1.412A9.957 9.957 0 0 0 10 18c2.31 0 4.438-.784 6.131-2.1.43-.333.604-.903.408-1.41a7.002 7.002 0 0 0-13.074.003Z"/>
                                </svg>
                                <input id="login_id" name="login_id" type="text" value="{{ old('login_id', $devLoginId) }}" required autofocus
                                       autocomplete="username" autocapitalize="off"
                                       class="w-full rounded-lg border border-gray-300 bg-gray-50/60 pl-10 pr-3 py-3 transition focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/30 outline-none">
                            </div>
                        </div>

                        <div>
                            <label for="password" class="block text-xs font-medium tracking-wide text-gray-500 mb-1.5">パスワード</label>
                            <div class="relative">
                                <svg viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd"/>
                                </svg>
                                <input id="password" name="password" type="password" value="{{ $devPassword }}" required autocomplete="current-password"
                                       class="w-full rounded-lg border border-gray-300 bg-gray-50/60 pl-10 pr-12 py-3 transition focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/30 outline-none">
                                {{-- タブレットだと打ち間違いに気づきにくいので、パスワードを見られるようにする --}}
                                <button type="button" data-toggle-password aria-label="パスワードを表示" aria-pressed="false"
                                        class="touch-button absolute right-1 top-1/2 -translate-y-1/2 p-2.5 rounded-md text-gray-400 hover:text-primary transition">
                                    <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5" data-eye-open aria-hidden="true">
                                        <path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/>
                                        <path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd"/>
                                    </svg>
                                    <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5 hidden" data-eye-closed aria-hidden="true">
                                        <path fill-rule="evenodd" d="M3.28 2.22a.75.75 0 0 0-1.06 1.06l14.5 14.5a.75.75 0 1 0 1.06-1.06l-1.745-1.745a10.029 10.029 0 0 0 3.3-4.38 1.651 1.651 0 0 0 0-1.185A10.004 10.004 0 0 0 9.999 3a9.956 9.956 0 0 0-4.744 1.194L3.28 2.22ZM7.752 6.69l1.092 1.092a2.5 2.5 0 0 1 3.374 3.373l1.091 1.092a4 4 0 0 0-5.557-5.557Z" clip-rule="evenodd"/>
                                        <path d="m10.748 13.93 2.523 2.523a9.987 9.987 0 0 1-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 0 1 0-1.186A10.007 10.007 0 0 1 2.839 6.02L6.07 9.252a4 4 0 0 0 4.678 4.678Z"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        {{-- 拠点のタブレットは毎日使うので、ログインしたままにできる --}}
                        <label class="flex items-center gap-2 text-sm text-gray-600 select-none">
                            <input type="checkbox" name="remember" value="1" class="w-4 h-4 accent-primary" @checked(old('remember'))>
                            ログイン状態を保持する
                        </label>

                        <button type="submit" data-login-submit
                                class="touch-button login-submit group relative w-full overflow-hidden bg-primary hover:bg-primary-dark text-white font-medium py-3.5 rounded-lg shadow-md shadow-primary/20 transition active:scale-[0.98] disabled:opacity-80">
                            <span class="inline-flex items-center justify-center gap-2" data-label>
                                ログイン
                                <svg viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4 transition-transform group-hover:translate-x-1" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M3 10a.75.75 0 0 1 .75-.75h10.638L10.23 5.29a.75.75 0 1 1 1.04-1.08l5.5 5.25a.75.75 0 0 1 0 1.08l-5.5 5.25a.75.75 0 1 1-1.04-1.08l4.158-3.96H3.75A.75.75 0 0 1 3 10Z" clip-rule="evenodd"/>
                                </svg>
                            </span>
                            <span class="hidden items-center justify-center gap-2" data-loading>
                                <span class="w-4 h-4 rounded-full border-2 border-white/40 border-t-white animate-spin" aria-hidden="true"></span>
                                ログイン中…
                            </span>
                        </button>
                    </form>
                </div>

                <p class="login-rise mt-8 text-center text-xs text-gray-400" style="--delay: .5s">&copy; {{ date('Y') }} 工数管理システム</p>
            </div>
        </main>
    </div>

    <script>
        // パスワードの表示／非表示
        const passwordInput = document.getElementById('password');
        const toggleButton = document.querySelector('[data-toggle-password]');

        toggleButton.addEventListener('click', () => {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            toggleButton.setAttribute('aria-pressed', String(isHidden));
            toggleButton.setAttribute('aria-label', isHidden ? 'パスワードを隠す' : 'パスワードを表示');
            toggleButton.querySelector('[data-eye-open]').classList.toggle('hidden', isHidden);
            toggleButton.querySelector('[data-eye-closed]').classList.toggle('hidden', ! isHidden);
        });

        // 送信中はボタンをくるくるにして、二度押しを防ぐ
        document.querySelector('[data-login-form]').addEventListener('submit', () => {
            const submitButton = document.querySelector('[data-login-submit]');
            submitButton.disabled = true;
            submitButton.querySelector('[data-label]').classList.replace('inline-flex', 'hidden');
            submitButton.querySelector('[data-loading]').classList.replace('hidden', 'inline-flex');
        });
    </script>
</body>
</html>
