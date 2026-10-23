{{--
    favicon と同じ時計（ログイン画面・読み込み中の表示）。扇形が順に開き、針が回る。
    $class で大きさや動きを変える（例: login-clock / loading-clock）
--}}
<svg viewBox="0 0 64 64" class="{{ $class }}" aria-hidden="true">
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
