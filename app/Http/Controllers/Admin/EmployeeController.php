<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 従業員マスタ（拠点責任者・管理者。いまの拠点の従業員だけ）。
 * 手入力での新規登録は管理者だけができる。編集は、管理者は全項目、拠点責任者は氏名とジンジャー従業員ID以外。
 */
class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $base = $this->currentBase($request);
        $employees = $base->employees()->ordered()->get();

        return view('admin.employees.index', compact('base', 'employees'));
    }

    public function create(Request $request): View
    {
        $base = $this->currentBase($request);

        return view('admin.employees.form', [
            'employee' => new Employee(['base_id' => $base->id, 'is_active' => true, 'requires_work_input' => true]),
            'bases' => Base::ordered()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Employee::create($this->validateData($request));

        return redirect()->route('admin.employees.index')->with('status', '従業員を登録しました。');
    }

    public function edit(Request $request, Employee $employee): View
    {
        $this->ensureInBase($request, $employee);

        return view('admin.employees.form', [
            'employee' => $employee,
            'bases' => Base::ordered()->get(),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->ensureInBase($request, $employee);
        $employee->update($request->user()->isAdmin()
            ? $this->validateData($request, $employee)
            : $this->validateManagerData($request));

        return redirect()->route('admin.employees.index')->with('status', '従業員を更新しました。');
    }

    /** 削除（工数実績がある従業員は消せない。無効にして一覧から外す） */
    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        $this->ensureInBase($request, $employee);

        if ($employee->workRecords()->exists()) {
            return back()->with('status', '工数実績があるため削除できません。無効にしてください。');
        }

        $employee->delete();

        return redirect()->route('admin.employees.index')->with('status', '従業員を削除しました。');
    }

    /** @return array<string, mixed> */
    private function validateData(Request $request, ?Employee $employee = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'jinjer_employee_id' => ['required', 'string', 'max:50', Rule::unique('employees', 'jinjer_employee_id')->ignore($employee?->id)],
            'base_id' => ['nullable', 'integer', 'exists:bases,id'],
        ], [], [
            'name' => '氏名',
            'jinjer_employee_id' => 'ジンジャー従業員ID',
            'base_id' => '所属拠点',
        ]);

        // 拠点の指定が無いときは、いまの拠点に入れる
        $data['base_id'] = (int) ($data['base_id'] ?? $this->currentBase($request)->id);

        return [
            ...$data,
            'is_active' => $request->boolean('is_active'),
            'requires_work_input' => $request->boolean('requires_work_input'),
        ];
    }

    /**
     * 拠点責任者が変えられる項目（所属拠点・有効・工数入力が必要か）だけ。ほかの項目は送られてきても使わない。
     *
     * @return array<string, mixed>
     */
    private function validateManagerData(Request $request): array
    {
        return $request->validate([
            'base_id' => ['required', 'integer', 'exists:bases,id'],
        ], [], ['base_id' => '所属拠点']) + [
            'is_active' => $request->boolean('is_active'),
            'requires_work_input' => $request->boolean('requires_work_input'),
        ];
    }

    private function currentBase(Request $request): Base
    {
        return $request->attributes->get('currentBase');
    }

    private function ensureInBase(Request $request, Employee $employee): void
    {
        abort_unless($employee->base_id === $this->currentBase($request)->id, 404);
    }
}
