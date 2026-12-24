<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Base;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MissingInputTest extends TestCase
{
    use RefreshDatabase;

    private Base $base;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-23 09:00:00');

        $this->base = Base::factory()->create();
        $this->manager = User::factory()->baseManager()->for($this->base)->create();
    }

    public function test_lists_employees_with_attendance_but_without_work_record(): void
    {
        $missing = Employee::factory()->for($this->base)->create(['name' => '未入力の人']);
        $confirmed = Employee::factory()->for($this->base)->create(['name' => '確定した人']);
        Attendance::factory()->for($missing)->create(['work_date' => '2026-10-20']);
        Attendance::factory()->for($confirmed)->create(['work_date' => '2026-10-20']);
        WorkRecord::factory()->for($confirmed)->create(['work_date' => '2026-10-20']);

        $this->actingAs($this->manager)
            ->get(route('missingInputs.index'))
            ->assertOk()
            ->assertSee('未入力の人')
            ->assertSee(route('input.show', ['employee' => $missing, 'date' => '2026-10-20']), false)
            ->assertDontSee('確定した人');
    }

    public function test_hides_employees_not_requiring_work_input_inactive_or_in_other_base(): void
    {
        $notRequired = Employee::factory()->for($this->base)->create(['name' => '入力不要の人', 'requires_work_input' => false]);
        $inactive = Employee::factory()->for($this->base)->create(['name' => '無効の人', 'is_active' => false]);
        $otherBase = Employee::factory()->create(['name' => '他拠点の人']);

        foreach ([$notRequired, $inactive, $otherBase] as $employee) {
            Attendance::factory()->for($employee)->create(['work_date' => '2026-10-20']);
        }

        $this->actingAs($this->manager)
            ->get(route('missingInputs.index'))
            ->assertOk()
            ->assertSee('未入力の人はいません')
            ->assertDontSee('入力不要の人')
            ->assertDontSee('無効の人')
            ->assertDontSee('他拠点の人');
    }

    public function test_lists_newer_dates_first(): void
    {
        $employee = Employee::factory()->for($this->base)->create();
        Attendance::factory()->for($employee)->create(['work_date' => '2026-10-15']);
        Attendance::factory()->for($employee)->create(['work_date' => '2026-10-21']);

        $this->actingAs($this->manager)
            ->get(route('missingInputs.index'))
            ->assertOk()
            ->assertSeeInOrder(['10月21日', '10月15日']);
    }

    public function test_general_user_can_open_but_tablet_cannot(): void
    {
        $general = User::factory()->for($this->base)->create();
        $tablet = User::factory()->tablet()->for($this->base)->create();

        $this->actingAs($general)->get(route('missingInputs.index'))->assertOk();
        $this->actingAs($tablet)->get(route('missingInputs.index'))->assertForbidden();
    }

    public function test_requires_work_input_can_be_turned_off_in_employee_settings(): void
    {
        $employee = Employee::factory()->for($this->base)->create();

        $this->actingAs(User::factory()->admin()->for($this->base)->create())
            ->put(route('admin.employees.update', $employee), [
                'name' => $employee->name,
                'jinjer_employee_id' => $employee->jinjer_employee_id,
                'is_active' => '1',
                'requires_work_input' => '0',
            ])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertFalse($employee->fresh()->requires_work_input);
    }
}
