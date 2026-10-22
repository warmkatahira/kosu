<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_sees_records_and_customer_totals_of_the_month(): void
    {
        $base = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();
        $customer = Customer::factory()->for($base)->create(['name' => '集計される荷主']);
        $employee = Employee::factory()->for($base)->create();

        foreach (['2026-10-01', '2026-10-02', '2026-09-30'] as $date) {
            WorkRecord::factory()->for($employee)->create(['base_id' => $base->id, 'work_date' => $date])
                ->details()->create(['customer_id' => $customer->id, 'minutes' => 480]);
        }

        $this->actingAs($manager)
            ->get(route('workRecords.index', ['month' => '2026-10']))
            ->assertOk()
            ->assertSee('集計される荷主')
            ->assertSee('16:00'); // 10月の2日ぶん（9月は入らない）

        $csv = $this->actingAs($manager)
            ->get(route('workRecords.export', ['month' => '2026-10']))
            ->assertOk()
            ->streamedContent();

        $this->assertSame(3, substr_count($csv, "\n")); // ヘッダー＋2行
    }

    public function test_manager_can_cancel_record_of_own_base_only(): void
    {
        $base = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();
        $mine = WorkRecord::factory()->for(Employee::factory()->for($base))->create(['base_id' => $base->id]);
        $others = WorkRecord::factory()->create();

        $this->actingAs($manager)->delete(route('workRecords.destroy', $others))->assertNotFound();
        $this->actingAs($manager)->delete(route('workRecords.destroy', $mine))->assertRedirect();

        $this->assertModelMissing($mine);
        $this->assertModelExists($others);
    }

    public function test_records_can_be_narrowed_to_a_day(): void
    {
        $base = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();
        $customer = Customer::factory()->for($base)->create();

        foreach (['2026-10-01' => '1日の人', '2026-10-02' => '2日の人'] as $date => $name) {
            WorkRecord::factory()->for(Employee::factory()->for($base)->create(['name' => $name]))
                ->create(['base_id' => $base->id, 'work_date' => $date])
                ->details()->create(['customer_id' => $customer->id, 'minutes' => 480]);
        }

        $this->actingAs($manager)
            ->get(route('workRecords.index', ['month' => '2026-10', 'day' => 2]))
            ->assertOk()
            ->assertSee('10/2（')
            ->assertDontSee('10/1（')
            ->assertSee('8:00'); // 荷主別の合計も2日ぶんだけ

        $csv = $this->actingAs($manager)
            ->get(route('workRecords.export', ['month' => '2026-10', 'day' => 2]))
            ->assertOk()
            ->streamedContent();

        $this->assertSame(2, substr_count($csv, "\n")); // ヘッダー＋1行
    }
}
