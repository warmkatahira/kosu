@extends('layouts.app')

@section('title', $base->exists ? '拠点の編集' : '拠点の登録')

@section('content')
    @include('admin.partials.page-header', ['title' => $base->exists ? '拠点の編集' : '拠点の登録'])
    @include('admin.partials.errors')

    <form method="POST" action="{{ $base->exists ? route('admin.bases.update', $base) : route('admin.bases.store') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl space-y-4">
        @csrf
        @if ($base->exists) @method('PUT') @endif

        @include('admin.partials.field', ['name' => 'name', 'label' => '拠点名', 'value' => old('name', $base->name), 'required' => true])
        @include('admin.partials.field', ['name' => 'jinjer_store_id', 'label' => 'ジンジャーの勤務地ID', 'value' => old('jinjer_store_id', $base->jinjer_store_id), 'attrs' => 'maxlength="50"', 'hint' => 'ジンジャーの打刻の勤務地（例：本社は 1）。設定すると、ジンジャーで勤務地が変わった従業員を毎晩この拠点へ移します。'])
        @include('admin.partials.field', ['name' => 'sort_order', 'label' => '表示順', 'type' => 'number', 'value' => old('sort_order', $base->sort_order ?? 0), 'attrs' => 'min="0" max="9999"', 'hint' => '小さいほど先に表示します。'])
        @include('admin.partials.toggle', ['name' => 'is_active', 'label' => '有効にする', 'checked' => old('is_active', $base->is_active)])
        @include('admin.partials.form-buttons', ['cancel' => route('admin.bases.index')])
    </form>
@endsection
