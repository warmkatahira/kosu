@extends('layouts.app')

@section('title', $employee->exists ? '従業員の編集' : '従業員の登録')

@section('content')
    @include('admin.partials.page-header', ['title' => $employee->exists ? '従業員の編集' : '従業員の登録'])
    @include('admin.partials.errors')

    <form method="POST" action="{{ $employee->exists ? route('admin.employees.update', $employee) : route('admin.employees.store') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-black/5 p-6 max-w-xl space-y-4">
        @csrf
        @if ($employee->exists) @method('PUT') @endif

        {{-- 拠点責任者が変えられるのは、所属拠点と工数入力が必要かだけ --}}
        @if (auth()->user()->isAdmin())
            @include('admin.partials.field', ['name' => 'name', 'label' => '氏名', 'value' => old('name', $employee->name), 'required' => true])
            @include('admin.partials.field', ['name' => 'jinjer_employee_id', 'label' => 'ジンジャー従業員ID', 'value' => old('jinjer_employee_id', $employee->jinjer_employee_id), 'required' => true, 'hint' => 'ジンジャーの従業員ID（例：0134）。稼働時間の取得に使います。'])
        @else
            <p class="font-medium">{{ $employee->name }}<span class="block text-xs text-gray-400">ジンジャー従業員ID：{{ $employee->jinjer_employee_id }}</span></p>
        @endif

        {{-- 所属拠点を変えると異動になる --}}
        <div>
            <label for="base_id" class="block text-sm font-medium text-gray-700 mb-1">所属拠点</label>
            <select id="base_id" name="base_id" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2">
                @foreach ($bases as $base)
                    <option value="{{ $base->id }}" @selected((int) old('base_id', $employee->base_id) === $base->id)>{{ $base->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex flex-col gap-3">
            @if (auth()->user()->isAdmin())
                @include('admin.partials.toggle', ['name' => 'is_active', 'label' => '有効にする（オフにすると工数入力に出ません）', 'checked' => old('is_active', $employee->is_active)])
            @endif
            @include('admin.partials.toggle', ['name' => 'requires_work_input', 'label' => '工数入力が必要（オフにすると工数入力・未入力の一覧に出ません）', 'checked' => old('requires_work_input', $employee->requires_work_input)])
        </div>
        @include('admin.partials.form-buttons', ['cancel' => route('admin.employees.index')])
    </form>
@endsection
