<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') | @endif工数管理システム</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/favicon.svg">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-paper text-gray-800">
    <div class="min-h-screen flex flex-col">
        @include('layouts.partials.header')

        <main class="flex-1">
            {{-- 横に広く使いたい画面（工数入力）は @section('container', 'max-w-screen-2xl') で広げる --}}
            <div class="@yield('container', 'max-w-6xl') mx-auto px-4 py-6 md:py-8">
                @if (session('status'))
                    <div class="flash-message mb-4 rounded-lg bg-teal-light border border-teal/30 px-4 py-3 text-teal-dark">
                        {{ session('status') }}
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    {{--
        読み込み中の表示。data-loading-overlay を付けたリンク・フォームで、ページが切り替わるまで出す
        （勤怠管理システムに問い合わせる画面は数秒かかることがあるため）。値を入れるとその文言を出す。
    --}}
    <div id="loading-overlay" class="fixed inset-0 z-50 hidden items-center justify-center bg-paper/70 backdrop-blur-sm" role="status" aria-live="polite">
        <div class="flex flex-col items-center gap-4 rounded-2xl bg-white px-10 py-8 shadow-xl ring-1 ring-black/5">
            @include('partials.clock', ['class' => 'loading-clock w-20 h-20 drop-shadow-md'])
            <span id="loading-overlay-message" class="text-sm font-bold text-primary">読み込み中…</span>
        </div>
    </div>

    <script>
        // ヘッダーのメニュー（<details data-menu>）は、外側を押すか Esc で閉じる
        const menus = document.querySelectorAll('details[data-menu]');

        document.addEventListener('click', (e) => {
            menus.forEach((menu) => {
                if (menu.open && ! menu.contains(e.target)) {
                    menu.open = false;
                }
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                menus.forEach((menu) => (menu.open = false));
            }
        });

        // data-auto-submit を付けたフォームは、条件を変えた時点で送信する（日付・月・拠点の切り替え）
        document.querySelectorAll('form[data-auto-submit]').forEach((form) => {
            form.addEventListener('change', () => form.submit());
        });

        // 読み込み中の表示
        const loadingOverlay = document.getElementById('loading-overlay');

        const showLoading = (message) => {
            document.getElementById('loading-overlay-message').textContent = message || '読み込み中…';
            loadingOverlay.classList.replace('hidden', 'flex');
        };

        document.addEventListener('click', (e) => {
            const link = e.target.closest('a[data-loading-overlay]');

            // 新しいタブで開くとき（Ctrl・Shift＋クリックなど）は出さない
            if (! link || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
                return;
            }

            showLoading(link.dataset.loadingOverlay);
        });

        // 送信を止められたとき（入力チェックなど）は出さない
        document.addEventListener('submit', (e) => {
            if (! e.defaultPrevented && e.target.matches('form[data-loading-overlay]')) {
                showLoading(e.target.dataset.loadingOverlay);
            }
        });

        // ブラウザの「戻る」でこの画面に戻ってきたときに出たままにならないようにする
        window.addEventListener('pageshow', () => loadingOverlay.classList.replace('flex', 'hidden'));
    </script>
    @stack('scripts')
</body>
</html>
