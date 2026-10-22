<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesJinjer;
use Tests\TestCase;

class EmployeeImportTest extends TestCase
{
    use FakesJinjer, RefreshDatabase;

    public function test_selected_jinjer_employees_are_added_to_current_base(): void
    {
        $base = Base::factory()->create();
        $otherBase = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();
        $mine = Employee::factory()->for($base)->create(['jinjer_employee_id' => '0002', 'name' => '旧姓 太郎']);
        Employee::factory()->for($otherBase)->create(['jinjer_employee_id' => '0003', 'name' => '他拠点 次郎']);

        $this->fakeJinjer(['employees' => [[
            $this->jinjerEmployeeRow('0002', '山田', '太郎'),
            $this->jinjerEmployeeRow('0003', '他拠点', '次郎'),
            $this->jinjerEmployeeRow('0134', '佐藤', '花子'),
        ]]]);

        $this->actingAs($manager)
            ->get(route('admin.employees.import'))
            ->assertOk()
            ->assertSee('佐藤 花子')
            ->assertSee('他の拠点 に登録済み')
            ->assertDontSee($otherBase->name);

        $this->actingAs($manager)
            ->post(route('admin.employees.import.store'), ['jinjer_ids' => ['0002', '0003', '0134', '9999']])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertSame('山田 太郎', $mine->fresh()->name);
        $this->assertDatabaseHas('employees', ['jinjer_employee_id' => '0134', 'name' => '佐藤 花子', 'base_id' => $base->id]);
        $this->assertDatabaseHas('employees', ['jinjer_employee_id' => '0003', 'base_id' => $otherBase->id]);
        $this->assertDatabaseMissing('employees', ['jinjer_employee_id' => '9999']);
    }
}
