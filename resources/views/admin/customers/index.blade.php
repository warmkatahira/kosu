@extends('layouts.app')

@section('title', '荷主マスタ')

@section('content')
    @include('admin.partials.page-header', [
        'title' => '荷主マスタ',
        'subtitle' => $base->name.' の荷主です。工数入力の画面（「全て」タブ）にこの順で並びます。左のつまみをドラッグして並び替えられます。',
        'actions' => '<a href="'.route('admin.customers.export').'" class="bg-teal hover:bg-teal-dark text-white text-sm px-4 py-2 rounded-md">CSVダウンロード</a>'
            .'<a href="'.route('admin.customers.create').'" class="bg-primary hover:bg-primary-dark text-white text-sm px-4 py-2 rounded-md">＋ 新規荷主</a>',
    ])

    @include('admin.partials.errors')

    {{-- CSV取り込み --}}
    <details class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 mb-5 group" @if ($errors->has('csv') || $errors->has('csv.*')) open @endif>
        <summary class="cursor-pointer list-none px-5 py-3 flex items-center justify-between text-sm font-medium">
            CSVで追加・更新する
            <span class="text-gray-400 group-open:rotate-180 transition">▾</span>
        </summary>
        <div class="px-5 pb-5 text-sm space-y-3">
            <ul class="text-gray-500 list-disc list-inside space-y-0.5">
                <li>「CSVダウンロード」で出したファイルを編集して取り込んでください。列は「{{ implode('・', \App\Support\CustomerCsv::HEADER) }}」です。</li>
                <li>IDが入っている行は更新、IDが空の行は新しく追加します。</li>
                <li>有効は 1（有効）／0（無効）。空なら有効にします。</li>
                <li>1行でもエラーがあれば、何も取り込みません。</li>
            </ul>
            <form method="POST" action="{{ route('admin.customers.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                {{-- 枠に落とすか、押してファイルを選ぶ（label が input を包んでいるので、JSが無くても押せば選べる） --}}
                <label data-dropzone
                       class="flex flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-gray-300 bg-paper/50 px-4 py-8 text-center cursor-pointer transition
                              hover:border-primary/60 [&.is-dragover]:border-primary [&.is-dragover]:bg-primary-light [&.is-filled]:border-teal [&.is-filled]:bg-teal-light">
                    <input type="file" autocomplete="off" name="csv" accept=".csv,text/csv" required class="sr-only">
                    <svg class="w-8 h-8 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span data-dropzone-label class="font-medium text-gray-700">CSVファイルをここにドラッグ＆ドロップ</span>
                    <span class="text-xs text-gray-400">または、押してファイルを選ぶ</span>
                </label>
                <button class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-md">取り込む</button>
            </form>
        </div>
    </details>

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-primary text-white text-left">
                <tr>
                    <th class="px-4 py-3 whitespace-nowrap"><span class="sr-only">並び替え</span></th>
                    <th class="px-4 py-3 whitespace-nowrap">ID</th>
                    <th class="px-4 py-3">荷主名</th>
                    <th class="px-4 py-3">タブ</th>
                    <th class="px-4 py-3">状態</th>
                    <th class="px-4 py-3 text-right">操作</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100" data-sortable="{{ route('admin.customers.reorder') }}" data-sortable-axis="y">
                @forelse ($customers as $customer)
                    <tr data-sortable-item="{{ $customer->id }}" class="bg-white hover:bg-primary-light transition-colors">
                        <td class="pl-3 pr-1 py-3 w-8">
                            <span data-sortable-handle title="ドラッグして順番を変える" aria-label="ドラッグして順番を変える"
                                  class="grid place-items-center w-6 h-8 rounded text-gray-400 hover:bg-white hover:text-primary">
                                <svg viewBox="0 0 20 20" fill="currentColor" class="w-5 h-5" aria-hidden="true">
                                    <path d="M7 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm0 6a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm-1.5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Zm-1.5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM16 16a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z"/>
                                </svg>
                            </span>
                        </td>
                        <td class="px-4 py-3 tabular-nums text-gray-400">{{ $customer->id }}</td>
                        <td class="px-4 py-3 font-medium">{{ $customer->name }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($customer->tabs as $tab)
                                    <span class="rounded-full bg-primary-light text-primary text-xs px-2 py-0.5">{{ $tab->name }}</span>
                                @empty
                                    <span class="text-gray-300">—</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3">@include('admin.partials.status-badge', ['active' => $customer->is_active])</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @include('partials.edit-button', ['href' => route('admin.customers.edit', $customer)])
                            @include('partials.delete-button', ['action' => route('admin.customers.destroy', $customer), 'name' => $customer->name])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">荷主がまだありません。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

@push('scripts')
    <script>
        // CSVのドラッグ＆ドロップ。落とされたファイルを input に入れて、ファイル名を出すだけ
        document.querySelectorAll('[data-dropzone]').forEach((zone) => {
            const input = zone.querySelector('input[type="file"]');
            const label = zone.querySelector('[data-dropzone-label]');
            const defaultText = label.textContent;

            const showPicked = () => {
                const file = input.files[0];
                label.textContent = file ? file.name : defaultText;
                zone.classList.toggle('is-filled', Boolean(file));
            };

            input.addEventListener('change', showPicked);

            ['dragenter', 'dragover'].forEach((type) => zone.addEventListener(type, (e) => {
                e.preventDefault();
                zone.classList.add('is-dragover');
            }));

            zone.addEventListener('dragleave', (e) => {
                // 枠の中の要素をまたいだときにも飛ぶので、本当に外へ出たときだけ戻す
                if (! zone.contains(e.relatedTarget)) {
                    zone.classList.remove('is-dragover');
                }
            });

            zone.addEventListener('drop', (e) => {
                e.preventDefault();
                zone.classList.remove('is-dragover');

                const file = e.dataTransfer.files[0];
                if (! file) {
                    return;
                }
                if (! file.name.toLowerCase().endsWith('.csv')) {
                    label.textContent = 'CSVファイル（.csv）を選んでください。';
                    return;
                }

                const picked = new DataTransfer();
                picked.items.add(file);
                input.files = picked.files;
                showPicked();
            });
        });

        // 枠の外に落としたときに、ブラウザがファイルを開いて画面が消えるのを防ぐ
        ['dragover', 'drop'].forEach((type) => document.addEventListener(type, (e) => {
            if (! e.target.closest('[data-dropzone]')) {
                e.preventDefault();
            }
        }));
    </script>
@endpush
