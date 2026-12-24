@extends('layouts.app')

@section('title', $employee->name.' の工数入力')

{{-- タブレット横向きで使うので横に広く使う --}}
@section('container', 'max-w-screen-2xl')

@php
    use App\Support\Minutes;

    // 割り振りの画面を出すか（直せる人で、ジンジャーから稼働時間が取れたとき）
    $editing = $canEdit && $workingTime && ! $jinjerError;
@endphp

@section('content')
    {{-- 割り振り中は見出しを左の列に入れる（右のパネルを画面の一番上から使うため） --}}
    @unless ($editing)
        @include('input.partials.heading')
    @endunless

    @if (! $canEdit)
        {{-- 確定済み・一般ユーザー：見るだけ --}}
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-5 md:p-6 max-w-xl">
            <p class="text-sm text-gray-500 mb-4">この日の工数は確定済みです。修正が必要なときは拠点責任者に依頼してください。</p>
            <dl class="grid grid-cols-3 gap-2 text-center mb-5">
                <div class="rounded-lg bg-paper py-3">
                    <dt class="text-xs text-gray-500">稼働時間</dt>
                    <dd class="text-xl font-bold">@include('partials.duration', ['minutes' => $record->working_minutes])</dd>
                    @if ($record->overtime_minutes > 0)
                        <dd class="text-xs text-gray-500">うち残業 {{ Minutes::japanese($record->overtime_minutes) }}</dd>
                    @endif
                </div>
                <div class="rounded-lg bg-paper py-3">
                    <dt class="text-xs text-gray-500">出勤〜退勤</dt>
                    <dd class="text-base font-medium tabular-nums">{{ $record->attended_at->format('H:i') }}〜{{ $record->left_at->format('H:i') }}</dd>
                </div>
                <div class="rounded-lg bg-paper py-3">
                    <dt class="text-xs text-gray-500">休憩</dt>
                    <dd class="text-base font-medium">@include('partials.duration', ['minutes' => $record->break_minutes])</dd>
                </div>
            </dl>
            <ul class="divide-y divide-gray-100">
                @foreach ($record->details->sortBy(fn ($d) => $d->isSupport() ? PHP_INT_MAX : $customers->search(fn ($c) => $c->id === $d->customer_id)) as $detail)
                    <li class="flex justify-between py-2.5">
                        <span>{{ $detail->isSupport() ? $detail->label() : ($customers->firstWhere('id', $detail->customer_id)?->name ?? '（削除された荷主）') }}</span>
                        <span class="font-medium tabular-nums">{{ Minutes::format($detail->minutes) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @elseif ($jinjerError)
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-red-200 p-6 max-w-xl">
            <p class="text-red-700 mb-4">{{ $jinjerError }}</p>
            <a href="{{ request()->fullUrl() }}" class="touch-button inline-block bg-primary text-white px-5 py-2.5 rounded-lg">もう一度取得する</a>
        </div>
    @elseif (! $workingTime)
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl">
            <p class="font-medium mb-1">勤怠管理システムにこの日の退勤の打刻がありません。</p>
            <p class="text-sm text-gray-500 mb-4">退勤の打刻をしてから、もう一度開いてください。欠勤の日は入力できません。</p>
            <a href="{{ request()->fullUrl() }}" class="touch-button inline-block bg-primary text-white px-5 py-2.5 rounded-lg">もう一度取得する</a>
        </div>
    @endif

    @if ($editing)
        <div class="grid lg:grid-cols-[1fr_24rem] xl:grid-cols-[1fr_26rem] gap-5 pb-28 lg:pb-0">
            {{-- 左：タブと荷主ボタン。押すと時間入力のポップアップが開く --}}
            <section>
                @include('input.partials.heading')
                @if ($recordBase->id !== $base->id)
                    <div class="mb-4 rounded-lg bg-primary-light border border-primary/20 px-4 py-3 text-sm text-primary">
                        この日の工数は <span class="font-bold">{{ $recordBase->name }}</span> で確定しているので、{{ $recordBase->name }} の工数として修正します（荷主も {{ $recordBase->name }} のものです）。
                    </div>
                @endif
                @if ($record && $record->working_minutes !== $workingTime->workingMinutes + $overtimeMinutes)
                    <div class="mb-4 rounded-lg bg-accent-light border border-accent/40 px-4 py-3 text-sm">
                        確定したときと稼働時間が変わっています（確定時 {{ Minutes::japanese($record->working_minutes) }} → 現在 {{ Minutes::japanese($workingTime->workingMinutes + $overtimeMinutes) }}）。
                        割り振りを直して確定し直してください。
                    </div>
                @endif

                @if ($customers->isEmpty() && $supportBases->isEmpty())
                    <div class="bg-white rounded-xl p-10 text-center text-gray-400">{{ $recordBase->name }} に荷主が登録されていません。</div>
                @else
                    {{-- タブ（「全て」は常に先頭）。荷主の数を添える --}}
                    @php
                        $customerIds = $customers->pluck('id');
                        $tabItems = collect([['id' => 'all', 'name' => '全て', 'count' => $customers->count()]])
                            ->concat($tabs->map(fn ($tab) => [
                                'id' => (string) $tab->id,
                                'name' => $tab->name,
                                'count' => $tab->customers->pluck('id')->intersect($customerIds)->count(),
                            ]))
                            // 他の拠点への応援は、いちばん右に必ず出す
                            ->push(['id' => 'support', 'name' => '応援', 'count' => $supportBases->count()]);
                    @endphp
                    <div class="mb-4 rounded-2xl bg-primary-light/60 p-2 ring-1 ring-primary/10">
                        <div class="flex gap-2 overflow-x-auto pb-0.5" role="tablist" aria-label="荷主の絞り込み">
                            @foreach ($tabItems as $item)
                                <button type="button" role="tab" data-tab="{{ $item['id'] }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                        class="touch-button tab-button group shrink-0 inline-flex items-center gap-2 rounded-xl px-5 py-3 text-base font-bold transition">
                                    @if ($item['id'] === 'support')
                                        <svg viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4 opacity-70" aria-hidden="true">
                                            <path d="M10 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM1.49 15.326a.78.78 0 0 1-.358-.442 3 3 0 0 1 4.308-3.516 6.484 6.484 0 0 0-1.905 3.959c-.023.222-.014.442.025.654a4.97 4.97 0 0 1-2.07-.655ZM16.44 15.98a4.97 4.97 0 0 0 2.07-.654.78.78 0 0 0 .357-.442 3 3 0 0 0-4.308-3.517 6.484 6.484 0 0 1 1.907 3.96 2.32 2.32 0 0 1-.026.654ZM18 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM5.304 16.19a.844.844 0 0 1-.277-.71 5 5 0 0 1 9.947 0 .843.843 0 0 1-.277.71A6.975 6.975 0 0 1 10 18a6.974 6.974 0 0 1-4.696-1.81Z"/>
                                        </svg>
                                    @endif
                                    @if ($item['id'] === 'all')
                                        <svg viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4 opacity-70" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M4.25 2A2.25 2.25 0 0 0 2 4.25v2.5A2.25 2.25 0 0 0 4.25 9h2.5A2.25 2.25 0 0 0 9 6.75v-2.5A2.25 2.25 0 0 0 6.75 2h-2.5Zm0 9A2.25 2.25 0 0 0 2 13.25v2.5A2.25 2.25 0 0 0 4.25 18h2.5A2.25 2.25 0 0 0 9 15.75v-2.5A2.25 2.25 0 0 0 6.75 11h-2.5Zm9-9A2.25 2.25 0 0 0 11 4.25v2.5A2.25 2.25 0 0 0 13.25 9h2.5A2.25 2.25 0 0 0 18 6.75v-2.5A2.25 2.25 0 0 0 15.75 2h-2.5Zm0 9A2.25 2.25 0 0 0 11 13.25v2.5A2.25 2.25 0 0 0 13.25 18h2.5A2.25 2.25 0 0 0 18 15.75v-2.5A2.25 2.25 0 0 0 15.75 11h-2.5Z" clip-rule="evenodd"/>
                                        </svg>
                                    @endif
                                    <span>{{ $item['name'] }}</span>
                                    <span class="tab-count min-w-6 rounded-full px-1.5 py-0.5 text-xs tabular-nums">{{ $item['count'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 gap-3" id="customer-buttons">
                        @foreach ($customers as $customer)
                            <button type="button"
                                    data-key="c:{{ $customer->id }}"
                                    data-customer-id="{{ $customer->id }}"
                                    data-tabs="{{ $tabs->filter(fn ($t) => $t->customers->contains('id', $customer->id))->pluck('id')->join(',') }}"
                                    class="customer-button touch-button flex flex-col items-start justify-between text-left min-h-28 rounded-xl px-4 py-3 shadow-sm ring-1 transition active:scale-[0.98]">
                                <span class="text-lg md:text-xl font-bold leading-snug break-all">{{ $customer->name }}</span>
                                <span class="customer-minutes mt-2 text-lg font-bold"></span>
                            </button>
                        @endforeach

                        {{-- 応援先の拠点（「応援」タブだけに出す） --}}
                        @foreach ($supportBases as $supportBase)
                            <button type="button"
                                    data-key="b:{{ $supportBase->id }}"
                                    data-tabs="support"
                                    class="customer-button touch-button hidden flex-col items-start justify-between text-left min-h-28 rounded-xl px-4 py-3 shadow-sm ring-1 transition active:scale-[0.98]">
                                <span>
                                    <span class="block text-xs font-bold text-accent">応援</span>
                                    <span class="text-lg md:text-xl font-bold leading-snug break-all">{{ $supportBase->name }}</span>
                                </span>
                                <span class="customer-minutes mt-2 text-lg font-bold"></span>
                            </button>
                        @endforeach
                    </div>
                    <p id="tab-empty" class="hidden bg-white rounded-xl p-8 text-center text-gray-400">このタブには荷主がありません。</p>

                @endif
            </section>

            {{-- 右（タブレット縦・スマホでは下）：稼働時間と割り振りの状況、確定 --}}
            <aside class="lg:sticky lg:top-[4.25rem] self-start space-y-3">
                <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-3">
                    {{-- ジンジャーの打刻（出勤・退勤）と、引いた休憩（休憩の予定か、無ければ打刻）。稼働時間は、打刻をスケジュールに合わせてまるめて計算している --}}
                    <dl class="flex justify-around gap-2 rounded-lg bg-paper px-2 py-1.5 mb-2 text-sm">
                        <div class="flex items-baseline gap-1.5">
                            <dt class="text-xs text-gray-500">出勤</dt>
                            <dd class="font-bold tabular-nums">{{ $workingTime->attendedAt->format('H:i') }}</dd>
                        </div>
                        <div class="flex items-baseline gap-1.5">
                            <dt class="text-xs text-gray-500">退勤</dt>
                            <dd class="font-bold tabular-nums">
                                @unless ($workingTime->leftAt->isSameDay($workingTime->attendedAt))
                                    <span class="text-xs font-medium text-gray-500">翌</span>
                                @endunless
                                {{ $workingTime->leftAt->format('H:i') }}
                            </dd>
                        </div>
                        <div class="flex items-baseline gap-1.5">
                            <dt class="text-xs text-gray-500">休憩</dt>
                            <dd class="font-bold">@include('partials.duration', ['minutes' => $workingTime->breakMinutes])</dd>
                        </div>
                    </dl>
                    @if ($workingTime->isRounded())
                        <p class="mb-2 text-center text-xs text-gray-500 tabular-nums">
                            スケジュールに合わせて {{ $workingTime->startedAt->format('H:i') }}〜{{ $workingTime->endedAt->format('H:i') }} で計算しています
                        </p>
                    @endif

                    <dl class="grid grid-cols-3 gap-2 text-center">
                        <div>
                            <dt class="text-xs text-gray-500">稼働時間</dt>
                            <dd class="text-xl font-bold" data-summary="working">@include('partials.duration', ['minutes' => $workingTime->workingMinutes + $overtimeMinutes])</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">割り振り済</dt>
                            <dd class="text-xl font-bold" data-summary="allocated">@include('partials.duration', ['minutes' => 0])</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">残り</dt>
                            <dd class="text-xl font-bold" data-summary="remaining">@include('partials.duration', ['minutes' => $workingTime->workingMinutes + $overtimeMinutes])</dd>
                        </div>
                    </dl>
                    <div class="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden">
                        <div data-summary="bar" class="h-full bg-teal transition-all" style="width: 0%"></div>
                    </div>
                    {{-- まるめで削られた時間がある日だけ出す（残業申請はジンジャーから取れないので、本人が追加する） --}}
                    @if ($workingTime->maxOvertimeMinutes() > 0)
                        <button type="button" id="overtime-button"
                                class="touch-button mt-3 w-full rounded-lg bg-accent-light px-4 py-2.5 text-sm font-bold text-primary hover:bg-accent/30"></button>
                    @endif
                </div>

                <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-4">
                    <h2 class="text-sm font-bold text-gray-600 mb-1">割り振り</h2>
                    <ul id="allocation-list" class="divide-y divide-gray-100"></ul>
                    <p id="allocation-empty" class="text-sm text-gray-400 py-2">荷主（他の拠点へ行ったときは「応援」の拠点）を押して時間を入れてください。</p>
                </div>

                {{-- 確定。タブレット縦・スマホでは画面下に固定して、いつでも押せるようにする --}}
                <form method="POST" action="{{ route('input.store', $employee) }}" id="confirm-form"
                      data-loading-overlay="確定しています…"
                      class="fixed lg:static inset-x-0 bottom-0 z-20 bg-white/95 lg:bg-transparent backdrop-blur lg:backdrop-blur-none border-t lg:border-0 border-gray-200 p-4 lg:p-0">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <input type="hidden" name="overtime_minutes" id="overtime-input" value="{{ $overtimeMinutes }}">
                    <div id="allocation-inputs"></div>
                    <div class="flex items-center gap-3">
                        <p id="confirm-hint" class="flex-1 lg:hidden text-sm tabular-nums"></p>
                        <button type="submit" id="confirm-button" disabled
                                class="touch-button lg:w-full px-8 py-3 rounded-xl text-lg font-bold text-white bg-primary hover:bg-primary-dark disabled:bg-gray-300 disabled:cursor-not-allowed transition">
                            確定
                        </button>
                    </div>
                    <p id="confirm-hint-wide" class="hidden lg:block mt-1 text-center text-sm text-gray-500 tabular-nums"></p>
                </form>
            </aside>
        </div>

        {{-- 時間入力のポップアップ（荷主を押すと開く）。ボタンを組み合わせて足していき、「決定」で反映する --}}
        <div id="time-dialog" class="fixed inset-0 z-40 hidden items-end sm:items-center justify-center bg-black/40 p-0 sm:p-4"
             role="dialog" aria-modal="true" aria-labelledby="time-dialog-title">
            <div class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-xl p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="time-dialog-title" class="text-lg font-bold leading-tight break-all"></h2>
                    <button type="button" data-dialog="cancel" class="touch-button -mt-1 text-gray-400 hover:text-gray-600 text-3xl leading-none" aria-label="閉じる">×</button>
                </div>

                <div class="mt-3 rounded-xl bg-paper px-4 py-3 text-right">
                    <div id="dialog-value" class="text-5xl font-bold text-primary"></div>
                    <p class="mt-1 text-xs text-gray-500">あと入れられる時間 <span id="dialog-limit" class="font-bold"></span></p>
                </div>
                <p id="dialog-message" class="h-5 mt-1 text-sm text-accent" aria-live="polite"></p>

                <div class="grid grid-cols-2 gap-2 mt-1">
                    @foreach ([60 => '+1時間', 30 => '+30分', 15 => '+15分', 1 => '+1分'] as $minutes => $label)
                        <button type="button" data-add="{{ $minutes }}"
                                class="dialog-button touch-button h-14 rounded-xl bg-teal-light text-teal-dark text-xl font-bold hover:bg-teal/20 active:bg-teal/30 disabled:opacity-40 disabled:cursor-not-allowed">{{ $label }}</button>
                    @endforeach
                    <button type="button" data-action="half"
                            class="dialog-button touch-button h-14 rounded-xl bg-accent-light text-primary text-lg font-bold hover:bg-accent/30 disabled:opacity-40 disabled:cursor-not-allowed">残りの半分</button>
                    <button type="button" data-action="rest"
                            class="dialog-button touch-button h-14 rounded-xl bg-accent-light text-primary text-lg font-bold hover:bg-accent/30 disabled:opacity-40 disabled:cursor-not-allowed">残り全部</button>
                    <button type="button" data-action="clear"
                            class="dialog-button touch-button col-span-2 h-11 rounded-xl ring-1 ring-red-200 text-red-600 hover:bg-red-50 disabled:opacity-40 disabled:cursor-not-allowed">0にする</button>
                </div>

                <div class="grid grid-cols-2 gap-2 mt-4">
                    <button type="button" data-dialog="cancel" class="touch-button h-14 rounded-xl ring-1 ring-gray-300 text-gray-600 text-lg hover:bg-gray-50">キャンセル</button>
                    <button type="button" data-dialog="ok" class="touch-button h-14 rounded-xl bg-primary hover:bg-primary-dark text-white text-lg font-bold">決定</button>
                </div>
            </div>
        </div>

        {{-- 残業時間を追加するポップアップ --}}
        @if ($workingTime->maxOvertimeMinutes() > 0)
            <div id="overtime-dialog" class="fixed inset-0 z-40 hidden items-end sm:items-center justify-center bg-black/40 p-0 sm:p-4"
                 role="dialog" aria-modal="true" aria-labelledby="overtime-dialog-title">
                <div class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-xl p-5">
                    <div class="flex items-start justify-between gap-3">
                        <h2 id="overtime-dialog-title" class="text-lg font-bold leading-tight">残業時間を追加</h2>
                        <button type="button" data-overtime="cancel" class="touch-button -mt-1 text-gray-400 hover:text-gray-600 text-3xl leading-none" aria-label="閉じる">×</button>
                    </div>
                    <p class="mt-1 text-sm text-gray-500">残業申請をした時間を入れてください（早出も同じです）。</p>

                    <div class="mt-3 rounded-xl bg-paper px-4 py-3 text-right">
                        <div id="overtime-value" class="text-5xl font-bold text-primary"></div>
                        <p class="mt-1 text-xs text-gray-500">あと追加できる時間 <span id="overtime-limit" class="font-bold"></span></p>
                    </div>

                    <div class="grid grid-cols-3 gap-2 mt-4">
                        @foreach ([60 => '+1時間', 30 => '+30分', 15 => '+15分'] as $minutes => $label)
                            <button type="button" data-overtime-add="{{ $minutes }}"
                                    class="touch-button h-14 rounded-xl bg-teal-light text-teal-dark text-lg font-bold hover:bg-teal/20 active:bg-teal/30 disabled:opacity-40 disabled:cursor-not-allowed">{{ $label }}</button>
                        @endforeach
                        <button type="button" data-overtime="clear"
                                class="touch-button col-span-3 h-11 rounded-xl ring-1 ring-red-200 text-red-600 hover:bg-red-50 disabled:opacity-40 disabled:cursor-not-allowed">0にする</button>
                    </div>

                    <div class="grid grid-cols-2 gap-2 mt-4">
                        <button type="button" data-overtime="cancel" class="touch-button h-14 rounded-xl ring-1 ring-gray-300 text-gray-600 text-lg hover:bg-gray-50">キャンセル</button>
                        <button type="button" data-overtime="ok" class="touch-button h-14 rounded-xl bg-primary hover:bg-primary-dark text-white text-lg font-bold">決定</button>
                    </div>
                </div>
            </div>
        @endif
    @endif
@endsection

@if ($editing)
    @push('scripts')
        <script>
            (() => {
                // スケジュールに合わせてまるめた時間。割り振るのは、これに追加した残業を足した時間（workingMinutes）
                const scheduledMinutes = @json($workingTime->workingMinutes);
                const maxOvertime = @json($workingTime->maxOvertimeMinutes());
                let overtime = @json($overtimeMinutes);
                let workingMinutes = scheduledMinutes + overtime;
                // 割り振る先。荷主は c:ID、応援先の拠点は b:ID のキーで区別する
                const targets = new Map([
                    ...@json($customers->map(fn ($c) => ['c:'.$c->id, $c->name])->values()),
                    ...@json($supportBases->map(fn ($b) => ['b:'.$b->id, \App\Models\WorkRecordDetail::supportLabel($b->name)])->values()),
                ]);
                // タブごとの荷主の並び（タブID => [荷主ID, ...]）。「全て」は荷主マスタの順（ボタンを置いた順）のまま
                const tabOrders = @json($tabs->mapWithKeys(fn ($tab) => [$tab->id => $tab->customers->pluck('id')->values()]));
                // キー => 分（Mapは追加した順を保つので、割り振りの一覧は入力した順に並ぶ）
                const allocations = new Map(
                    Object.entries(@json((object) $allocations))
                        .map(([key, minutes]) => [key, Number(minutes)])
                        .filter(([key, minutes]) => minutes > 0 && targets.has(key))
                );

                // 「10時間30分」（partials/duration と同じ形）。数字しか入らないのでそのままHTMLにしてよい
                const durationHtml = (minutes) => `<span class="tabular-nums whitespace-nowrap">${Math.floor(minutes / 60)}`
                    + `<span class="text-[0.6em] font-medium mx-0.5">時間</span>${String(minutes % 60).padStart(2, '0')}`
                    + `<span class="text-[0.6em] font-medium ml-0.5">分</span></span>`;
                const durationText = (minutes) => `${Math.floor(minutes / 60)}時間${String(minutes % 60).padStart(2, '0')}分`;
                const total = () => [...allocations.values()].reduce((sum, m) => sum + m, 0);
                const targetName = (key) => targets.get(key) ?? '';

                // ----- タブ -----
                const tabButtons = document.querySelectorAll('.tab-button');
                const customerButtons = document.querySelectorAll('.customer-button');
                const tabEmpty = document.getElementById('tab-empty');

                const selectTab = (tab) => {
                    tabButtons.forEach((button) => {
                        const selected = button.dataset.tab === tab;
                        button.setAttribute('aria-selected', selected);
                    });

                    let visible = 0;
                    const order = tabOrders[tab] ?? [];
                    customerButtons.forEach((button) => {
                        // 「全て」は荷主だけ。応援先の拠点は「応援」タブだけに出す
                        const show = tab === 'all' ? button.dataset.key.startsWith('c:') : button.dataset.tabs.split(',').includes(tab);
                        button.classList.toggle('hidden', ! show);
                        button.classList.toggle('flex', show);
                        // タブの中の並びは CSS の order で入れ替える（ボタン自体は動かさない）
                        button.style.order = tab === 'all' ? '' : order.indexOf(Number(button.dataset.customerId));
                        visible += show ? 1 : 0;
                    });
                    if (tabEmpty) {
                        tabEmpty.textContent = tab === 'support' ? '応援先にできる拠点がありません。' : 'このタブには荷主がありません。';
                        tabEmpty.classList.toggle('hidden', visible > 0);
                    }

                    try { sessionStorage.setItem('kosu.tab', tab); } catch (e) {}
                };

                tabButtons.forEach((button) => button.addEventListener('click', () => selectTab(button.dataset.tab)));

                // 前に選んでいたタブを開く（次の人が続けて入力するとき、同じタブから始められるように）
                let savedTab = 'all';
                try { savedTab = sessionStorage.getItem('kosu.tab') || 'all'; } catch (e) {}
                selectTab([...tabButtons].some((b) => b.dataset.tab === savedTab) ? savedTab : 'all');

                // ----- 時間入力のポップアップ -----
                // 開いているあいだは下書き（draft）を動かし、「決定」で allocations に反映する
                const dialog = document.getElementById('time-dialog');
                const message = document.getElementById('dialog-message');
                let editingId = null;
                let draft = 0;
                let messageTimer = null;

                // この荷主に入れられる上限＝残り＋いまこの荷主に入っている時間
                const limit = () => Math.max(0, workingMinutes - total() + (allocations.get(editingId) || 0));

                const flash = (text) => {
                    message.textContent = text;
                    clearTimeout(messageTimer);
                    messageTimer = setTimeout(() => (message.textContent = ''), 3000);
                };

                const renderDialog = () => {
                    document.getElementById('dialog-value').innerHTML = durationHtml(draft);
                    document.getElementById('dialog-limit').textContent = durationText(Math.max(0, limit() - draft));

                    const full = draft >= limit();
                    dialog.querySelectorAll('.dialog-button').forEach((button) => {
                        button.disabled = button.dataset.action === 'clear' ? draft === 0 : full;
                    });
                };

                // 下書きを変える。上限を超える分は入れない
                const setDraft = (value) => {
                    const next = Math.max(0, Math.min(value, limit()));
                    if (value > limit()) {
                        flash('残りを超える分は入れていません。');
                    }
                    if (next === draft) {
                        return;
                    }
                    draft = next;
                    renderDialog();
                };

                const openDialog = (id) => {
                    editingId = id;
                    draft = allocations.get(id) || 0;
                    message.textContent = '';
                    document.getElementById('time-dialog-title').textContent = targetName(id);
                    renderDialog();
                    dialog.classList.remove('hidden');
                    dialog.classList.add('flex');
                };

                const closeDialog = () => {
                    dialog.classList.add('hidden');
                    dialog.classList.remove('flex');
                    editingId = null;
                };

                const commit = () => {
                    if (draft > 0) {
                        allocations.set(editingId, draft);
                    } else {
                        allocations.delete(editingId);
                    }
                    closeDialog();
                    render();
                };

                const actions = {
                    // 残りの半分を足す（2社で半分ずつなら、1社目で「残りの半分」、2社目で「残り全部」）
                    half: () => setDraft(draft + Math.max(1, Math.floor((limit() - draft) / 2))),
                    rest: () => setDraft(limit()),
                    clear: () => setDraft(0),
                };

                customerButtons.forEach((button) => button.addEventListener('click', () => openDialog(button.dataset.key)));
                dialog.querySelectorAll('[data-add]').forEach((button) => button.addEventListener('click', () => setDraft(draft + Number(button.dataset.add))));
                dialog.querySelectorAll('[data-action]').forEach((button) => button.addEventListener('click', () => actions[button.dataset.action]()));
                dialog.querySelectorAll('[data-dialog="cancel"]').forEach((button) => button.addEventListener('click', closeDialog));
                dialog.querySelector('[data-dialog="ok"]').addEventListener('click', commit);
                // 背景を押したら閉じる（キャンセル扱い）
                dialog.addEventListener('click', (e) => e.target === dialog && closeDialog());

                // PCでは Enter で決定、Esc でキャンセル
                document.addEventListener('keydown', (e) => {
                    if (dialog.classList.contains('hidden')) {
                        return;
                    }
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        commit();
                    } else if (e.key === 'Escape') {
                        closeDialog();
                    }
                });

                // ----- 残業時間のポップアップ（追加できる日だけある） -----
                const overtimeButton = document.getElementById('overtime-button');
                const overtimeDialog = document.getElementById('overtime-dialog');

                if (overtimeDialog) {
                    let overtimeDraft = 0;

                    const renderOvertime = () => {
                        document.getElementById('overtime-value').innerHTML = durationHtml(overtimeDraft);
                        document.getElementById('overtime-limit').textContent = durationText(maxOvertime - overtimeDraft);
                        overtimeDialog.querySelectorAll('[data-overtime-add]').forEach((button) => {
                            button.disabled = overtimeDraft + Number(button.dataset.overtimeAdd) > maxOvertime;
                        });
                        overtimeDialog.querySelector('[data-overtime="clear"]').disabled = overtimeDraft === 0;
                    };
                    const setOvertimeDraft = (value) => {
                        overtimeDraft = value;
                        renderOvertime();
                    };
                    const toggleOvertime = (open) => {
                        overtimeDialog.classList.toggle('hidden', ! open);
                        overtimeDialog.classList.toggle('flex', open);
                    };
                    const commitOvertime = () => {
                        overtime = overtimeDraft;
                        workingMinutes = scheduledMinutes + overtime;
                        toggleOvertime(false);
                        render();
                    };

                    overtimeButton.addEventListener('click', () => {
                        setOvertimeDraft(overtime);
                        toggleOvertime(true);
                    });
                    overtimeDialog.querySelectorAll('[data-overtime-add]').forEach((button) => button.addEventListener('click', () => setOvertimeDraft(overtimeDraft + Number(button.dataset.overtimeAdd))));
                    overtimeDialog.querySelectorAll('[data-overtime="cancel"]').forEach((button) => button.addEventListener('click', () => toggleOvertime(false)));
                    overtimeDialog.querySelector('[data-overtime="clear"]').addEventListener('click', () => setOvertimeDraft(0));
                    overtimeDialog.querySelector('[data-overtime="ok"]').addEventListener('click', commitOvertime);
                    overtimeDialog.addEventListener('click', (e) => e.target === overtimeDialog && toggleOvertime(false));
                    document.addEventListener('keydown', (e) => {
                        if (overtimeDialog.classList.contains('hidden')) {
                            return;
                        }
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            commitOvertime();
                        } else if (e.key === 'Escape') {
                            toggleOvertime(false);
                        }
                    });
                }

                // ----- 割り振りの表示 -----
                const list = document.getElementById('allocation-list');
                const listEmpty = document.getElementById('allocation-empty');
                const inputs = document.getElementById('allocation-inputs');
                const confirmButton = document.getElementById('confirm-button');
                const hints = [document.getElementById('confirm-hint'), document.getElementById('confirm-hint-wide')];

                const render = () => {
                    const allocated = total();
                    const rest = workingMinutes - allocated;

                    document.querySelector('[data-summary="working"]').innerHTML = durationHtml(workingMinutes);
                    document.getElementById('overtime-input').value = overtime;
                    if (overtimeButton) {
                        overtimeButton.textContent = overtime > 0 ? `残業 ${durationText(overtime)} を追加済み（変更する）` : '残業時間を追加';
                    }

                    document.querySelector('[data-summary="allocated"]').innerHTML = durationHtml(allocated);
                    const remainingEl = document.querySelector('[data-summary="remaining"]');
                    remainingEl.innerHTML = durationHtml(Math.max(rest, 0));
                    remainingEl.classList.toggle('text-accent', rest > 0);
                    remainingEl.classList.toggle('text-teal', rest === 0);
                    document.querySelector('[data-summary="bar"]').style.width =
                        `${workingMinutes ? Math.min(100, (allocated / workingMinutes) * 100) : 0}%`;

                    // 荷主ボタン（割り振り済みは色付き）
                    customerButtons.forEach((button) => {
                        const minutes = allocations.get(button.dataset.key) || 0;
                        const minutesEl = button.querySelector('.customer-minutes');
                        minutesEl.innerHTML = minutes ? durationHtml(minutes) : '';
                        minutesEl.classList.toggle('text-teal-dark', minutes > 0);
                        button.classList.toggle('bg-teal-light', minutes > 0);
                        button.classList.toggle('ring-teal', minutes > 0);
                        button.classList.toggle('bg-white', ! minutes);
                        button.classList.toggle('ring-black/5', ! minutes);
                    });

                    // 一覧（押すとその荷主のポップアップを開く）と送信する値
                    list.innerHTML = '';
                    inputs.innerHTML = '';
                    allocations.forEach((minutes, id) => {
                        const li = document.createElement('li');
                        li.innerHTML = `<button type="button" class="touch-button w-full flex items-center justify-between gap-3 py-2 text-left hover:bg-gray-50 rounded">
                            <span class="break-all"></span><span class="font-bold shrink-0"></span></button>`;
                        li.querySelector('span').textContent = targetName(id);
                        li.querySelector('span:last-child').innerHTML = durationHtml(minutes);
                        li.querySelector('button').addEventListener('click', () => openDialog(id));
                        list.appendChild(li);

                        const input = document.createElement('input');
                        input.type = 'hidden';
                        // c:12 → allocations[12]（荷主）、b:3 → supports[3]（応援先の拠点）
                        const [type, targetId] = id.split(':');
                        input.name = `${type === 'b' ? 'supports' : 'allocations'}[${targetId}]`;
                        input.value = minutes;
                        inputs.appendChild(input);
                    });
                    listEmpty.classList.toggle('hidden', allocations.size > 0);

                    // 全部割り振れたときだけ確定できる
                    const canConfirm = rest === 0 && allocations.size > 0;
                    confirmButton.disabled = ! canConfirm;
                    let hint = `あと ${durationText(rest)} 割り振ってください。`;
                    if (canConfirm) {
                        hint = 'すべて割り振りました。確定してください。';
                    } else if (rest < 0) {
                        // 残業を減らしたときや、確定したあとに稼働時間が減ったとき
                        hint = `割り振りが ${durationText(-rest)} 多くなっています。減らしてください。`;
                    }
                    hints.forEach((el) => el && (el.textContent = hint));
                };

                // 二重送信を防ぐ
                document.getElementById('confirm-form').addEventListener('submit', (e) => {
                    if (confirmButton.disabled) {
                        e.preventDefault();
                        return;
                    }
                    confirmButton.disabled = true;
                    confirmButton.textContent = '確定中…';
                });

                render();
            })();
        </script>
    @endpush
@endif
