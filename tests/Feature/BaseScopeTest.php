<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Customer;
use App\Models\CustomerTab;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 拠点責任者は、荷主・従業員・タブを自拠点のものしか見られない・追加/更新/削除できない。
 */
class BaseScopeTest extends TestCase
{
    use RefreshDatabase;

    private Base $myBase;

    private Base $otherBase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->myBase = Base::factory()->create();
        $this->otherBase = Base::factory()->create();
        $this->manager = User::factory()->baseManager()->for($this->myBase)->create();
    }

    public function test_lists_show_only_own_base(): void
    {
        Customer::factory()->for($this->myBase)->create(['name' => '自拠点の荷主']);
        Customer::factory()->for($this->otherBase)->create(['name' => '他拠点の荷主']);
        Employee::factory()->for($this->myBase)->create(['name' => '自拠点の従業員']);
        Employee::factory()->for($this->otherBase)->create(['name' => '他拠点の従業員']);
        CustomerTab::factory()->for($this->myBase)->create(['name' => '自拠点のタブ']);
        CustomerTab::factory()->for($this->otherBase)->create(['name' => '他拠点のタブ']);

        $this->actingAs($this->manager)->get(route('admin.customers.index'))
            ->assertSee('自拠点の荷主')->assertDontSee('他拠点の荷主');
        $this->actingAs($this->manager)->get(route('admin.employees.index'))
            ->assertSee('自拠点の従業員')->assertDontSee('他拠点の従業員');
        $this->actingAs($this->manager)->get(route('admin.customer-tabs.index'))
            ->assertSee('自拠点のタブ')->assertDontSee('他拠点のタブ');
    }

    public function test_cannot_edit_update_or_delete_other_base_records(): void
    {
        $customer = Customer::factory()->for($this->otherBase)->create();
        $employee = Employee::factory()->for($this->otherBase)->create();
        $tab = CustomerTab::factory()->for($this->otherBase)->create();

        $this->actingAs($this->manager);

        $this->get(route('admin.customers.edit', $customer))->assertNotFound();
        $this->put(route('admin.customers.update', $customer), ['name' => '乗っ取り', 'is_active' => '1'])->assertNotFound();
        $this->delete(route('admin.customers.destroy', $customer))->assertNotFound();

        $this->get(route('admin.employees.edit', $employee))->assertNotFound();
        $this->put(route('admin.employees.update', $employee), ['name' => '乗っ取り', 'jinjer_employee_id' => $employee->jinjer_employee_id, 'base_id' => $this->myBase->id, 'is_active' => '1'])->assertNotFound();
        $this->delete(route('admin.employees.destroy', $employee))->assertNotFound();

        $this->get(route('admin.customer-tabs.edit', $tab))->assertNotFound();
        $this->put(route('admin.customer-tabs.update', $tab), ['name' => '乗っ取り'])->assertNotFound();
        $this->delete(route('admin.customer-tabs.destroy', $tab))->assertNotFound();

        $this->assertModelExists($customer);
        $this->assertModelExists($employee);
        $this->assertModelExists($tab);
        $this->assertNotSame('乗っ取り', $customer->fresh()->name);
    }

    public function test_new_records_always_go_to_own_base(): void
    {
        $this->actingAs($this->manager);

        $this->post(route('admin.customers.store'), ['name' => '新しい荷主', 'is_active' => '1']);
        $this->post(route('admin.customer-tabs.store'), ['name' => '新しいタブ']);

        $this->assertDatabaseHas('customers', ['name' => '新しい荷主', 'base_id' => $this->myBase->id]);
        $this->assertDatabaseHas('customer_tabs', ['name' => '新しいタブ', 'base_id' => $this->myBase->id]);
    }

    public function test_manager_can_change_employee_except_name_and_jinjer_id(): void
    {
        $employee = Employee::factory()->for($this->myBase)->create(['name' => '変更前', 'jinjer_employee_id' => '1111']);

        $this->actingAs($this->manager);
        $this->get(route('admin.employees.index'))->assertOk()->assertSee(route('admin.employees.edit', $employee));
        $this->get(route('admin.employees.edit', $employee))
            ->assertOk()
            ->assertSee('変更前')
            ->assertSee('name="base_id"', false)
            ->assertSee('name="requires_work_input"', false)
            ->assertDontSee('name="name"', false)
            ->assertSee('name="is_active"', false)
            ->assertDontSee('name="jinjer_employee_id"', false);

        // 氏名とジンジャー従業員IDは送っても変わらない
        $this->put(route('admin.employees.update', $employee), ['name' => '変更後', 'jinjer_employee_id' => '5555', 'base_id' => $this->otherBase->id, 'is_active' => '0', 'requires_work_input' => '0'])
            ->assertRedirect(route('admin.employees.index'));
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => '変更前', 'jinjer_employee_id' => '1111', 'base_id' => $this->otherBase->id, 'is_active' => false, 'requires_work_input' => false]);

        // 移した後は、ほかの拠点の従業員なので変えられない
        $this->put(route('admin.employees.update', $employee), ['base_id' => $this->myBase->id])->assertNotFound();
    }

    public function test_admin_can_edit_all_employee_fields(): void
    {
        $employee = Employee::factory()->for($this->myBase)->create();

        $this->actingAs(User::factory()->admin()->for($this->myBase)->create());
        $this->get(route('admin.employees.edit', $employee))->assertOk()->assertSee('name="jinjer_employee_id"', false);
        $this->put(route('admin.employees.update', $employee), ['name' => '変更後', 'jinjer_employee_id' => '5555', 'base_id' => $this->otherBase->id, 'is_active' => '1'])
            ->assertRedirect(route('admin.employees.index'));
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => '変更後', 'jinjer_employee_id' => '5555', 'base_id' => $this->otherBase->id]);
    }

    public function test_only_admin_can_add_employee_by_hand(): void
    {
        $data = ['name' => '新しい従業員', 'jinjer_employee_id' => '5555', 'base_id' => $this->otherBase->id, 'is_active' => '1'];

        $this->actingAs($this->manager);
        $this->get(route('admin.employees.index'))->assertOk()->assertDontSee('新規従業員');
        $this->get(route('admin.employees.create'))->assertForbidden();
        $this->post(route('admin.employees.store'), $data)->assertForbidden();
        $this->assertDatabaseMissing('employees', ['jinjer_employee_id' => '5555']);

        $this->actingAs(User::factory()->admin()->for($this->myBase)->create());
        $this->get(route('admin.employees.index'))->assertOk()->assertSee('新規従業員');
        $this->get(route('admin.employees.create'))->assertOk();
        $this->post(route('admin.employees.store'), $data)->assertRedirect(route('admin.employees.index'));
        $this->assertDatabaseHas('employees', ['jinjer_employee_id' => '5555', 'base_id' => $this->otherBase->id]);
    }

    public function test_tab_cannot_include_other_base_customers(): void
    {
        $otherCustomer = Customer::factory()->for($this->otherBase)->create();

        $this->actingAs($this->manager)
            ->post(route('admin.customer-tabs.store'), ['name' => 'タブ', 'customer_ids' => [$otherCustomer->id]])
            ->assertSessionHasErrors('customer_ids.0');
    }

    public function test_base_manager_cannot_switch_base(): void
    {
        $this->actingAs($this->manager)
            ->post(route('currentBase.update'), ['base_id' => $this->otherBase->id])
            ->assertSessionHasErrors('base_id');

        $this->assertSame($this->myBase->id, $this->manager->currentBase()->id);
    }
}
