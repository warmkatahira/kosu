@extends('layouts.app')

@section('title', 'ジンジャーから勤務地を取り込む')

@section('content')
    @include('admin.partials.page-header', [
        'title' => 'ジンジャーから勤務地を取り込む',
        'subtitle' => '選んだ勤務地を登録します。登録済みのものは、勤務地IDと勤務地名をジンジャーに合わせます。',
    ])

    @include('admin.partials.errors')

    @if ($error)
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-red-200 p-6 max-w-xl">
            <p class="text-red-700 mb-4">{{ $error }}</p>
            <a href="{{ route('admin.bases.import') }}" class="inline-block bg-primary text-white px-5 py-2.5 rounded-lg">もう一度取得する</a>
        </div>
    @else
        <form method="POST" action="{{ route('admin.bases.import.store') }}">
            @csrf

            <div class="flex flex-wrap items-center gap-4 mb-3 text-sm">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" autocomplete="off" id="check-all" class="accent-primary w-4 h-4">
                    すべて選ぶ
                </label>
            </div>

            <div class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 overflow-x-auto mb-4">
                <table class="w-full text-sm">
                    <thead class="bg-primary text-white text-left">
                        <tr>
                            <th class="px-4 py-3 w-10"><span class="sr-only">選択</span></th>
                            <th class="px-4 py-3 whitespace-nowrap">勤務地ID</th>
                            <th class="px-4 py-3">勤務地名（ジンジャー）</th>
                            <th class="px-4 py-3">このシステム</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as ['workLocation' => $workLocation, 'base' => $base])
                            <tr>
                                <td class="px-4 py-3">
                                    <input type="checkbox" autocomplete="off" name="work_location_ids[]" value="{{ $workLocation->id }}" class="accent-primary w-4 h-4"
                                           @checked(in_array($workLocation->id, (array) old('work_location_ids', []), true))
                                           aria-label="{{ $workLocation->name }} を選ぶ">
                                </td>
                                <td class="px-4 py-3 tabular-nums">{{ $workLocation->id }}</td>
                                <td class="px-4 py-3 font-medium">{{ $workLocation->name }}</td>
                                <td class="px-4 py-3">
                                    @if (! $base)
                                        <span class="text-gray-400">未登録（追加します）</span>
                                    @elseif ($base->jinjer_work_location_id === null)
                                        <span class="text-accent">同じ名前の勤務地あり（勤務地IDを付けます）</span>
                                    @else
                                        <span class="text-teal-dark">登録済み</span>
                                        @if ($base->name !== $workLocation->name)
                                            <span class="block text-xs text-accent">勤務地名が違います（{{ $base->name }}）</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-gray-400">ジンジャーに勤務地がありません。</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white text-sm px-6 py-2.5 rounded-md">選んだ勤務地を取り込む</button>
                <a href="{{ route('admin.bases.index') }}" class="text-sm text-gray-500 hover:underline">キャンセル</a>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    <script>
        document.getElementById('check-all')?.addEventListener('change', (e) => {
            document.querySelectorAll('input[name="work_location_ids[]"]').forEach((box) => (box.checked = e.target.checked));
        });
    </script>
@endpush
