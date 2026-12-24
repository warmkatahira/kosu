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
        $this->tablet = User::factory()->tablet()->for($this->base)->create();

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

    public function test_index_hides_employees_not_requiring_work_input(): void
    {
        Employee::factory()->for($this->base)->create(['name' => '入力不要の人', 'requires_work_input' => false]);

        $this->actingAs($this->tablet)
            ->get(route('input.index'))
            ->assertOk()
            ->assertSee($this->employee->name)
            ->assertDontSee('入力不要の人');
    }

    public function test_index_lists_pending_employees_before_confirmed_ones(): void
    {
        $this->employee->update(['name' => '確定した人']); // ID 0134
        Employee::factory()->for($this->base)->create(['name' => 'まだの人', 'jinjer_employee_id' => '0228']);
        $this->confirmedRecord(Customer::factory()->for($this->base)->create());

        $this->actingAs($this->tablet)
            ->get(route('input.index', ['date' => '2026-10-12']))
            ->assertOk()
            ->assertSeeInOrder(['未入力', 'まだの人', '確定済', '確定した人']);
    }

    public function test_index_lists_employees_in_jinjer_id_order(): void
    {
        $this->employee->update(['name' => 'IDが0134の人']);
        Employee::factory()->for($this->base)->create(['name' => 'IDが100の人', 'jinjer_employee_id' => '100']);
        Employee::factory()->for($this->base)->create(['name' => 'IDが99の人', 'jinjer_employee_id' => '99']);

        $this->actingAs($this->tablet)
            ->get(route('input.index'))
            ->assertOk()
            ->assertSeeInOrder(['IDが99の人', 'IDが100の人', 'IDが0134の人']);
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

    public function test_confirm_with_support_to_other_base(): void
    {
        $customer = Customer::factory()->for($this->base)->create();
        $otherBase = Base::factory()->create(['name' => 'B営業所']);

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'allocations' => [$customer->id => 300],
                'supports' => [$otherBase->id => 180],
            ])
            ->assertRedirect(route('input.index', ['date' => '2026-10-12']));

        $record = WorkRecord::sole();
        $support = $record->details->firstWhere('support_base_id', $otherBase->id);
        $this->assertSame(180, $support->minutes);
        $this->assertNull($support->customer_id);
        $this->assertSame('応援：B営業所', $support->label());
    }

    public function test_cannot_support_own_base(): void
    {
        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'supports' => [$this->base->id => 480],
            ])
            ->assertSessionHasErrors('allocations');

        $this->assertDatabaseCount('work_records', 0);
    }

    public function test_show_has_support_tab_with_other_active_bases(): void
    {
        Customer::factory()->for($this->base)->create();
        Base::factory()->create(['name' => 'B営業所']);
        Base::factory()->create(['name' => '無効の営業所', 'is_active' => false]);

        $this->actingAs($this->tablet)
            ->get(route('input.show', ['employee' => $this->employee, 'date' => '2026-10-12']))
            ->assertOk()
            ->assertSee('data-tab="support"', false)
            ->assertSee('B営業所')
            ->assertDontSee('無効の営業所');
    }

    public function test_confirmed_record_stays_in_the_old_base_after_transfer(): void
    {
        $customer = Customer::factory()->for($this->base)->create();
        $record = $this->confirmedRecord($customer);
        $newBase = Base::factory()->create();
        $newCustomer = Customer::factory()->for($newBase)->create();
        $this->employee->update(['base_id' => $newBase->id]);

        // 異動の前の拠点の責任者も、異動の後の拠点の責任者も直せる。工数は異動の前の拠点についたまま
        foreach ([$this->base, $newBase] as $managerBase) {
            $manager = User::factory()->baseManager()->for($managerBase)->create();

            $this->actingAs($manager)
                ->get(route('input.show', ['employee' => $this->employee, 'date' => '2026-10-12']))
                ->assertOk()
                ->assertSee($customer->name)
                ->assertDontSee($newCustomer->name);

            $this->actingAs($manager)
                ->post(route('input.store', $this->employee), ['date' => '2026-10-12', 'allocations' => [$customer->id => 480]])
                ->assertSessionHasNoErrors();

            $this->assertSame($this->base->id, $record->fresh()->base_id);
        }
    }

    public function test_new_record_after_transfer_goes_to_the_new_base(): void
    {
        $newBase = Base::factory()->create();
        $newCustomer = Customer::factory()->for($newBase)->create();
        $this->employee->update(['base_id' => $newBase->id]);

        $this->actingAs(User::factory()->tablet()->for($newBase)->create())
            ->post(route('input.store', $this->employee), ['date' => '2026-10-12', 'allocations' => [$newCustomer->id => 480]])
            ->assertSessionHasNoErrors();

        $this->assertSame($newBase->id, WorkRecord::sole()->base_id);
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

    public function test_overtime_can_be_added_up_to_the_rounded_off_time(): void
    {
        $this->fakeOvertimeDay();
        $customer = Customer::factory()->for($this->base)->create();

        $this->actingAs($this->tablet)
            ->get(route('input.show', ['employee' => $this->employee, 'date' => '2026-10-12']))
            ->assertOk()
            ->assertSee('id="overtime-button"', false)
            ->assertSee('09:00〜18:00 で計算しています');

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), [
                'date' => '2026-10-12',
                'overtime_minutes' => 60,
                'allocations' => [$customer->id => 540],
            ])
            ->assertSessionHasNoErrors();

        $record = WorkRecord::sole();
        $this->assertSame(540, $record->working_minutes);
        $this->assertSame(60, $record->overtime_minutes);
        $this->assertSame('08:03', $record->attended_at->format('H:i'));
    }

    public function test_cannot_add_invalid_overtime(): void
    {
        $this->fakeOvertimeDay(); // 上限は 57＋60＝117分 → 15分単位で105分
        $customer = Customer::factory()->for($this->base)->create();

        foreach ([120, 50, -15] as $overtime) {
            $this->actingAs($this->tablet)
                ->post(route('input.store', $this->employee), [
                    'date' => '2026-10-12',
                    'overtime_minutes' => $overtime,
                    'allocations' => [$customer->id => 480 + $overtime],
                ])
                ->assertSessionHasErrors('overtime_minutes');
        }

        $this->assertDatabaseCount('work_records', 0);
    }

    public function test_time_outside_the_schedule_cannot_be_allocated_without_overtime(): void
    {
        $this->fakeOvertimeDay();
        $customer = Customer::factory()->for($this->base)->create();

        $this->actingAs($this->tablet)
            ->post(route('input.store', $this->employee), ['date' => '2026-10-12', 'allocations' => [$customer->id => 540]])
            ->assertSessionHasErrors('allocations');
    }

    public function test_overtime_button_is_hidden_when_nothing_was_rounded_off(): void
    {
        $this->actingAs($this->tablet)
            ->get(route('input.show', ['employee' => $this->employee, 'date' => '2026-10-12']))
            ->assertOk()
            ->assertDontSee('id="overtime-button"', false);
    }

    /** 08:03〜19:00 の打刻で、スケジュールは 9:00〜18:00、休憩60分 ＝ まるめて稼働480分 */
    private function fakeOvertimeDay(): void
    {
        $this->fakeAttendance('0134', '2026-10-12', '2026-10-12 08:03:00', '2026-10-12 19:00:00', [
            ['2026-10-12 12:00:00', '2026-10-12 13:00:00'],
        ], schedule: ['9:00:00', '18:00:00']);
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
