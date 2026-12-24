@extends('layouts.app')

@section('title', $customer->exists ? '荷主の編集' : '荷主の登録')

@section('content')
    @include('admin.partials.page-header', ['title' => $customer->exists ? '荷主の編集' : '荷主の登録'])
    @include('admin.partials.errors')

    <form method="POST" action="{{ $customer->exists ? route('admin.customers.update', $customer) : route('admin.customers.store') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl space-y-4">
        @csrf
        @if ($customer->exists) @method('PUT') @endif

        @include('admin.partials.field', ['name' => 'name', 'label' => '荷主名', 'value' => old('name', $customer->name), 'required' => true, 'hint' => $customer->exists ? '並び順は、荷主マスタの一覧でドラッグして変えられます。' : '新しい荷主は最後に並びます。並び順は、荷主マスタの一覧でドラッグして変えられます。'])

        <fieldset>
            <legend class="block text-sm font-medium text-gray-700 mb-1">タブ</legend>
            @if ($tabs->isEmpty())
                <p class="text-sm text-gray-400">タブがまだありません。<a href="{{ route('admin.customer-tabs.create') }}" class="text-primary underline">タブを作る</a></p>
            @else
                <div class="flex flex-wrap gap-2">
                    @foreach ($tabs as $tab)
                        <label class="inline-flex items-center gap-2 rounded-full ring-1 ring-gray-300 px-3 py-1.5 text-sm has-checked:bg-primary-light has-checked:ring-primary cursor-pointer">
                            <input type="checkbox" autocomplete="off" name="tab_ids[]" value="{{ $tab->id }}" class="accent-primary"
                                   @checked(in_array($tab->id, array_map('intval', (array) old('tab_ids', $selectedTabIds)), true))>
                            {{ $tab->name }}
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-400 mt-1">「全て」タブにはどの荷主も必ず出ます。</p>
            @endif
        </fieldset>

        @include('admin.partials.toggle', ['name' => 'is_active', 'label' => '有効にする（オフにすると工数入力に出ません）', 'checked' => old('is_active', $customer->is_active)])
        @include('admin.partials.form-buttons', ['cancel' => route('admin.customers.index')])
    </form>
@endsection
