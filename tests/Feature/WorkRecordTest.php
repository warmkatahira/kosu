<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkRecord;
use App\Support\Holidays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            Holidays::SOURCE_URL => Http::response(mb_convert_encoding("国民の祝日・休日月日,国民の祝日・休日名称\r\n2026/10/12,スポーツの日\r\n2026/11/3,文化の日\r\n", 'SJIS-win', 'UTF-8')),
        ]);
    }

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

    public function test_support_minutes_are_totaled_and_exported_with_base_name(): void
    {
        $base = Base::factory()->create();
        $supportBase = Base::factory()->create(['name' => 'B営業所']);
        $manager = User::factory()->baseManager()->for($base)->create();
        $employee = Employee::factory()->for($base)->create();

        WorkRecord::factory()->for($employee)->create(['base_id' => $base->id, 'work_date' => '2026-10-01'])
            ->details()->create(['support_base_id' => $supportBase->id, 'minutes' => 480]);

        $this->actingAs($manager)
            ->get(route('workRecords.index', ['month' => '2026-10']))
            ->assertOk()
            ->assertSee('応援：B営業所');

        $csv = $this->actingAs($manager)
            ->get(route('workRecords.export', ['month' => '2026-10']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('応援：B営業所', $csv);
    }

    public function test_overtime_is_shown_but_not_exported(): void
    {
        $base = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();
        $customer = Customer::factory()->for($base)->create();
        $employee = Employee::factory()->for($base)->create();
        WorkRecord::factory()->for($employee)
            ->create(['base_id' => $base->id, 'work_date' => '2026-10-01', 'working_minutes' => 540, 'overtime_minutes' => 60])
            ->details()->create(['customer_id' => $customer->id, 'minutes' => 540]);

        $this->actingAs($manager)
            ->get(route('workRecords.index', ['month' => '2026-10']))
            ->assertOk()
            ->assertSee('残業 1:00');

        $csv = $this->actingAs($manager)
            ->get(route('workRecords.export', ['month' => '2026-10']))
            ->streamedContent();

        $this->assertStringNotContainsString('残業', $csv);
        $this->assertStringNotContainsString('稼働時間', $csv);
        $this->assertStringContainsString(",540,9\n", $csv);
    }

    public function test_shows_support_sent_and_received(): void
    {
        $base = Base::factory()->create(['name' => 'A営業所']);
        $otherBase = Base::factory()->create(['name' => 'B営業所']);
        $manager = User::factory()->baseManager()->for($base)->create();

        // A の人が B へ 3時間
        WorkRecord::factory()->for(Employee::factory()->for($base))->create(['base_id' => $base->id, 'work_date' => '2026-10-01'])
            ->details()->create(['support_base_id' => $otherBase->id, 'minutes' => 180]);
        // B の人が A へ 2時間（10月）と 1時間（9月は入らない）
        $otherEmployee = Employee::factory()->for($otherBase)->create();
        WorkRecord::factory()->for($otherEmployee)->create(['base_id' => $otherBase->id, 'work_date' => '2026-10-02'])
            ->details()->create(['support_base_id' => $base->id, 'minutes' => 120]);
        WorkRecord::factory()->for($otherEmployee)->create(['base_id' => $otherBase->id, 'work_date' => '2026-09-30'])
            ->details()->create(['support_base_id' => $base->id, 'minutes' => 60]);

        $response = $this->actingAs($manager)
            ->get(route('workRecords.index', ['month' => '2026-10']))
            ->assertOk()
            ->assertSeeInOrder(['応援に出した時間', '3:00', 'B営業所', '応援を受けた時間', '2:00', 'B営業所 から']);

        $this->assertSame(120, (int) $response->viewData('supportInTotals')->sum('total_minutes'));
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

    public function test_calendar_shows_national_holidays_of_the_month(): void
    {
        $base = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();

        $this->actingAs($manager)
            ->get(route('workRecords.index', ['month' => '2026-10']))
            ->assertOk()
            ->assertSee('スポーツの日')
            ->assertDontSee('文化の日');
    }
}
