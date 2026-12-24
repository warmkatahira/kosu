@php
    $user = auth()->user();
    $currentBase = $user->currentBase();

    // ナビの項目（権限で出し分け）。[ルート名, 表示名, 現在地の判定パターン]
    // タブレット（拠点に置く端末）は工数入力しかしないので、ナビは出さない
    $navItems = [];

    // 発行されたパスワードのままの人は、変更するまで他の画面を使えないので出さない
    $canUseMenu = ! $user->must_change_password;

    if ($canUseMenu && ! $user->isTablet()) {
        $navItems[] = ['input.index', '工数入力', 'input.*'];
        $navItems[] = ['missingInputs.index', '未入力', 'missingInputs.*'];
    }

    if ($canUseMenu && $user->canManageBase()) {
        $navItems[] = ['workRecords.index', '工数実績', 'workRecords.*'];
        $navItems[] = ['admin.customers.index', '荷主', 'admin.customers.*'];
        $navItems[] = ['admin.employees.index', '従業員', 'admin.employees.*'];
        $navItems[] = ['admin.customer-tabs.index', 'タブ', 'admin.customer-tabs.*'];
    }

    // 分析は権限に関係なく、ユーザーマスタでオンにした人だけ
    if ($canUseMenu && $user->can('viewAnalysis')) {
        $navItems[] = ['analysis.index', '分析', 'analysis.*'];
    }

    if ($canUseMenu && $user->isAdmin()) {
        $navItems[] = ['admin.bases.index', '勤務地', 'admin.bases.*'];
        $navItems[] = ['admin.users.index', 'ユーザー', 'admin.users.*'];
    }
@endphp

{{-- スクロールしても上に残す（右の割り振りパネルなど、下に貼り付くものはこの高さ h-14 の分だけ下げる） --}}
<header class="sticky top-0 z-30 bg-primary text-white shadow">
    <div class="max-w-6xl mx-auto px-4 h-14 flex items-center gap-4">
        <a href="{{ route('input.index') }}" class="flex items-center gap-2 shrink-0">
            <img src="/favicon.svg" alt="" class="w-8 h-8">
            <span class="font-bold tracking-wide">工数管理システム</span>
        </a>

        {{-- PC：ナビを横に並べる --}}
        @if ($navItems)
            <nav class="hidden lg:flex items-center gap-1 text-sm">
                @foreach ($navItems as [$route, $label, $pattern])
                    <a href="{{ route($route) }}"
                       class="px-3 py-1.5 rounded-md {{ request()->routeIs($pattern) ? 'bg-white/15 font-medium' : 'text-white/80 hover:bg-white/10' }}">{{ $label }}</a>
                @endforeach
            </nav>
        @endif

        <div class="ml-auto flex items-center gap-3 text-sm">
            {{-- 拠点：2つ以上の拠点を見られる人は切り替えられる。それ以外は所属拠点を表示するだけ --}}
            @if ($canUseMenu && $user->canSwitchBase())
                <form method="POST" action="{{ route('currentBase.update') }}" data-auto-submit>
                    @csrf
                    <label for="header-base" class="sr-only">拠点</label>
                    <select id="header-base" name="base_id"
                            class="bg-white/10 border border-white/20 rounded-md px-2 py-1.5 text-white max-w-40">
                        @foreach ($user->accessibleBases() as $base)
                            <option value="{{ $base->id }}" class="text-gray-800" @selected($currentBase?->id === $base->id)>{{ $base->name }}</option>
                        @endforeach
                    </select>
                </form>
            @elseif ($currentBase)
                <span class="hidden sm:inline px-2 py-1 rounded-md bg-white/10">{{ $currentBase->name }}</span>
            @endif

            {{-- ユーザーメニュー（PC）／ナビ＋ユーザーメニュー（タブレット・スマホ） --}}
            <details data-menu class="relative">
                <summary class="list-none cursor-pointer flex items-center gap-2 px-2 py-1.5 rounded-md hover:bg-white/10">
                    <span class="hidden sm:inline">{{ $user->name }}</span>
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"/>
                    </svg>
                    <span class="sr-only">メニュー</span>
                </summary>
                <div class="absolute right-0 mt-2 w-56 bg-white text-gray-800 rounded-lg shadow-lg ring-1 ring-black/5 py-2 z-30">
                    <div class="px-4 py-2 text-xs text-gray-500 border-b border-gray-100">
                        {{ $user->name }}（{{ $user->roleLabel() }}）
                        @if ($currentBase)
                            <span class="block">{{ $currentBase->name }}</span>
                        @endif
                    </div>
                    @if ($navItems)
                        <div class="lg:hidden border-b border-gray-100 py-1">
                            @foreach ($navItems as [$route, $label, $pattern])
                                <a href="{{ route($route) }}"
                                   class="block px-4 py-2.5 {{ request()->routeIs($pattern) ? 'bg-primary-light font-medium' : 'hover:bg-gray-50' }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    @endif
                    @if ($canUseMenu && ! $user->isTablet())
                        <a href="{{ route('password.edit') }}" class="block px-4 py-2.5 hover:bg-gray-50">パスワードの変更</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="w-full text-left px-4 py-2.5 hover:bg-gray-50">ログアウト</button>
                    </form>
                </div>
            </details>
        </div>
    </div>
</header>
