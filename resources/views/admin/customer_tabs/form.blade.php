@extends('layouts.app')

@section('title', $tab->exists ? 'タブの編集' : 'タブの登録')

@section('content')
    @include('admin.partials.page-header', ['title' => $tab->exists ? 'タブの編集' : 'タブの登録'])
    @include('admin.partials.errors')

    <form method="POST" action="{{ $tab->exists ? route('admin.customer-tabs.update', $tab) : route('admin.customer-tabs.store') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-2xl space-y-4">
        @csrf
        @if ($tab->exists) @method('PUT') @endif

        <div class="grid sm:grid-cols-2 gap-4">
            @include('admin.partials.field', ['name' => 'name', 'label' => 'タブ名', 'value' => old('name', $tab->name), 'required' => true, 'attrs' => 'maxlength="30"'])
            @include('admin.partials.field', ['name' => 'sort_order', 'label' => '表示順', 'type' => 'number', 'value' => old('sort_order', $tab->sort_order ?? 0), 'attrs' => 'min="0" max="9999"', 'hint' => '小さいほど左に表示します（「全て」の次から）。'])
        </div>

        <fieldset>
            <legend class="block text-sm font-medium text-gray-700 mb-2">このタブに入れる荷主</legend>
            @if ($customers->isEmpty())
                <p class="text-sm text-gray-400">荷主がまだありません。</p>
            @else
                @php $checkedIds = array_map('intval', (array) old('customer_ids', $selectedIds)); @endphp
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    @foreach ($customers as $customer)
                        <label class="flex items-center gap-2 rounded-lg ring-1 ring-gray-200 px-3 py-2 text-sm cursor-pointer has-checked:bg-primary-light has-checked:ring-primary">
                            <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" class="accent-primary"
                                   @checked(in_array($customer->id, $checkedIds, true))>
                            <span class="{{ $customer->is_active ? '' : 'text-gray-400' }}">{{ $customer->name }}{{ $customer->is_active ? '' : '（無効）' }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </fieldset>

        @include('admin.partials.form-buttons', ['cancel' => route('admin.customer-tabs.index')])
    </form>
@endsection
