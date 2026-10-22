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
    </script>
    @stack('scripts')
</body>
</html>
