@extends('layouts.app')

@section('title', '勤務地の編集')

@section('content')
    @include('admin.partials.page-header', ['title' => '勤務地の編集'])
    @include('admin.partials.errors')

    <form method="POST" action="{{ route('admin.bases.update', $base) }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl space-y-4">
        @csrf
        @method('PUT')

        @include('admin.partials.field', ['name' => 'name', 'label' => '勤務地名', 'value' => old('name', $base->name), 'required' => true])
        @include('admin.partials.field', ['name' => 'jinjer_work_location_id', 'label' => 'ジンジャーの勤務地ID', 'value' => old('jinjer_work_location_id', $base->jinjer_work_location_id), 'attrs' => 'maxlength="50"', 'hint' => 'ジンジャーの所属の勤務地（例：本社は 1）。「ジンジャーから取り込む」で自動で入ります。'])
        @include('admin.partials.field', ['name' => 'jinjer_store_id', 'label' => 'ジンジャーの打刻グループID', 'value' => old('jinjer_store_id', $base->jinjer_store_id), 'attrs' => 'maxlength="50"', 'hint' => 'ジンジャーの打刻グループ（例：第1営業所は 1stO）。設定すると、打刻グループが変わった従業員を毎晩この勤務地へ移します。'])
        @include('admin.partials.field', ['name' => 'sort_order', 'label' => '表示順', 'type' => 'number', 'value' => old('sort_order', $base->sort_order ?? 0), 'attrs' => 'min="0" max="9999"', 'hint' => '小さいほど先に表示します。'])
        @include('admin.partials.toggle', ['name' => 'is_active', 'label' => '有効にする', 'checked' => old('is_active', $base->is_active)])
        @include('admin.partials.form-buttons', ['cancel' => route('admin.bases.index')])
    </form>
@endsection
