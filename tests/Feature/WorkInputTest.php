<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Customer;
use App\Models\CustomerTab;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\FakesJinjer;
use Tests\TestCase;

class WorkInputTest extends TestCase
{
    use FakesJinjer, RefreshDatabase;

    private Base $base;

    private Employee $employee;

    private User $tablet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-12 21:30:00');

        $this->base = Base::factory()->create();
        $this->employee = Employee::factory()->for($this->base)->create(['jinjer_employee_id' => '0134']);
        $this->tablet = User::factory()->for($this->base)->create();

        // 9:00〜18:00、休憩60分 ＝ 稼働480分
        $this->fakeAttendance('0134', '2026-10-12', '2026-10-12 09:00:00', '2026-10-12 18:00:00', [
            ['2026-10-12 12:00:00', '2026-10-12 13:00:00'],
        ]);
    }

    public function test_index_shows_only_employees_of_current_base(): void
    {
        $other = Employee::factory()->create(['name' => '他拠点の人']);

        $this->actingAs($this->tablet)
            ->get(route('input.index'))
            ->assertOk()
            ->assertSee($this->employee->name)
            ->assertDontSee($other->name);
    }

    public function test_index_lists_pending_employees_before_confirmed_ones(): void
    {
        $this->employee->update(['name' => '確定した人', 'sort_order' => 1]);
        Employee::factory()->for($this->base)->create(['name' => 'まだの人', 'sort_order' => 2]);
        $this->confirmedRecord(Customer::factory()->for($this->base)->create());

        $this->actingAs($this->tablet)
            ->get(route('input.index', ['date' => '2026-10-12']))
            ->assertOk()
            ->assertSeeInOrder(['未入力', 'まだの人', '確定済', '確定した人']);
    }

    public function test_show_displays_working_time_and_base_customers_with_tabs(): void
    {
        $customer = Customer::factory()->for($this->base)->create(['name' => '荷主あ']);
        $otherCustomer = Customer::factory()->create(['name' => '他拠点の荷主']);
        CustomerTab::factory()->for($this->base)->create(['name' => '通販'])->customers()->attach($customer);

        $this->actingAs($this->tablet)
            ->get(route('input.show', $this->employee))
            ->assertOk()
            ->assertSee('8<span class="text-[0.6em] font-medium mx-0.5">時間</span>00', false)
            ->assertSee('09:00')
            ->assertSee('18:00')
            ->assertSee('荷主あ')
            ->assertSee('通販')
            ->assertDontSee('他拠点の荷主');
    }

    public function test_can_confirm_when_all_minutes_are_allocated(): void
    {
        [$a, $b] = Customer::factory()->for($this->base)->count(2)->create();

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$a->id => 300, $b->id => 180],
            ])
            ->assertRedirect(route('input.index', ['date' => '2026-10-12']));

        $record = WorkRecord::sole();
        $this->assertSame(480, $record->working_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame($this->base->id, $record->base_id);
        $this->assertSame($this->tablet->id, $record->confirmed_by);
        $this->assertEqualsCanonicalizing([300, 180], $record->details->pluck('minutes')->all());
    }

    public function test_cannot_confirm_when_minutes_remain(): void
    {
        $customer = Customer::factory()->for($this->base)->create();

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$customer->id => 470],
            ])
            ->assertSessionHasErrors('allocations');

        $this->assertDatabaseCount('work_records', 0);
    }

    public function test_cannot_allocate_more_than_working_time(): void
    {
        $customer = Customer::factory()->for($this->base)->create();

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$customer->id => 481],
            ])
            ->assertSessionHasErrors('allocations');
    }

    public function test_cannot_allocate_to_customer_of_another_base(): void
    {
        $otherCustomer = Customer::factory()->create();

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$otherCustomer->id => 480],
            ])
            ->assertSessionHasErrors('allocations');

        $this->assertDatabaseCount('work_records', 0);
    }

    public function test_cannot_confirm_before_leaving(): void
    {
        $this->fakeAttendance('0134', '2026-10-12', '2026-10-12 09:00:00', null);
        $customer = Customer::factory()->for($this->base)->create();

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$customer->id => 480],
            ])
            ->assertSessionHasErrors('allocations');
    }

    public function test_employee_of_another_base_cannot_be_opened(): void
    {
        $other = Employee::factory()->create();

        $this->actingAs($this->tablet)->get(route('input.show', $other))->assertNotFound();
    }

    public function test_future_date_cannot_be_selected(): void
    {
        $this->actingAs($this->tablet)
            ->get(route('input.show', ['employee' => $this->employee, 'date' => '2026-10-13']))
            ->assertSessionHasErrors('date');
    }

    public function test_general_user_cannot_change_confirmed_record(): void
    {
        $customer = Customer::factory()->for($this->base)->create();
        $record = $this->confirmedRecord($customer);

        $this->actingAs($this->tablet)
            ->get(route('input.show', ['employee' => $this->employee, 'date' => '2026-10-12']))
            ->assertOk()
            ->assertSee('確定済みです');

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$customer->id => 480],
            ])
            ->assertForbidden();

        $this->assertSame(480, $record->details()->sole()->minutes);
    }

    public function test_base_manager_can_correct_confirmed_record(): void
    {
        [$a, $b] = Customer::factory()->for($this->base)->count(2)->create();
        $record = $this->confirmedRecord($a);
        $manager = User::factory()->baseManager()->for($this->base)->create();

        $this->actingAs($manager)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$a->id => 240, $b->id => 240],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('work_records', 1);
        $this->assertSame([240, 240], $record->details()->orderBy('customer_id')->pluck('minutes')->all());
        $this->assertSame($manager->id, $record->fresh()->confirmed_by);
    }

    private function confirmedRecord(Customer $customer): WorkRecord
    {
        $record = WorkRecord::factory()->for($this->employee)->create([
            'base_id' => $this->base->id,
            'work_date' => '2026-10-12',
        ]);
        $record->details()->create(['customer_id' => $customer->id, 'minutes' => 480]);

        return $record;
    }
}
