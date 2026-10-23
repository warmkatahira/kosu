<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Base;
use App\Models\Employee;
use App\Models\WorkRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesJinjer;
use Tests\TestCase;

class CheckAttendancesTest extends TestCase
{
    use FakesJinjer, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 昨日（10/22）から10日さかのぼる → 10/13〜10/22
        Carbon::setTestNow('2026-10-23 03:00:00');
    }

    public function test_imports_attendances_within_the_period(): void
    {
        $employee = Employee::factory()->create(['jinjer_employee_id' => '0134']);
        $this->fakeJinjer(['attendances' => [[
            'employee_id' => '0134',
            'attendances' => [
                $this->attendanceRow('2026-10-12', '09:00', '18:00'), // 期間より前
                $this->attendanceRow('2026-10-13', '09:00', '18:00'),
                $this->attendanceRow('2026-10-22', '22:00', '07:00'), // 夜勤（翌日退勤）
                $this->attendanceRow('2026-10-23', '09:00', '18:00'), // 今日（期間外）
            ],
        ]]]);

        $this->artisan('kosu:check-attendances')->assertSuccessful();

        $this->assertSame(
            ['2026-10-13', '2026-10-22'],
            $employee->attendances()->orderBy('work_date')->get()->map(fn ($a) => $a->work_date->toDateString())->all(),
        );
        $this->assertSame(540, $employee->attendances()->whereDate('work_date', '2026-10-22')->value('working_minutes'));
    }

    public function test_calls_api_for_each_month_in_the_period(): void
    {
        Carbon::setTestNow('2026-10-05 03:00:00'); // 9/25〜10/4
        Employee::factory()->create(['jinjer_employee_id' => '0134']);
        $this->fakeJinjer(['attendances' => []]);

        $this->artisan('kosu:check-attendances')->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'attendances') && $request['month'] === '2026-09');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'attendances') && $request['month'] === '2026-10');
    }

    public function test_removes_attendances_deleted_in_jinjer_but_keeps_older_ones(): void
    {
        $employee = Employee::factory()->create(['jinjer_employee_id' => '0134']);
        $old = Attendance::factory()->for($employee)->create(['work_date' => '2026-10-01']);
        $deleted = Attendance::factory()->for($employee)->create(['work_date' => '2026-10-15']);
        $this->fakeJinjer(['attendances' => []]);

        $this->artisan('kosu:check-attendances')->assertSuccessful();

        $this->assertModelExists($old);
        $this->assertModelMissing($deleted);
    }

    public function test_skips_employees_not_requiring_work_input_or_inactive(): void
    {
        Employee::factory()->create(['jinjer_employee_id' => '0001', 'requires_work_input' => false]);
        Employee::factory()->create(['jinjer_employee_id' => '0002', 'is_active' => false]);
        $this->fakeJinjer(['attendances' => []]);

        $this->artisan('kosu:check-attendances')->assertSuccessful();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'attendances'));
    }

    public function test_moves_employee_to_base_of_latest_store(): void
    {
        $honsha = Base::factory()->create(['jinjer_store_id' => '1']);
        $eigyosho = Base::factory()->create(['jinjer_store_id' => '2']);
        $employee = Employee::factory()->for($honsha)->create(['jinjer_employee_id' => '0134']);
        $record = WorkRecord::factory()->for($employee)->create(['base_id' => $honsha->id, 'work_date' => '2026-10-14']);
        $this->fakeJinjer(['attendances' => [[
            'employee_id' => '0134',
            'attendances' => [
                $this->attendanceRow('2026-10-14', '09:00', '18:00', '1'),
                $this->attendanceRow('2026-10-21', '09:00', '18:00', '2'),
            ],
        ]]]);

        $this->artisan('kosu:check-attendances')->assertSuccessful();

        $this->assertSame($eigyosho->id, $employee->fresh()->base_id);
        // 確定済みの工数は元の拠点のまま
        $this->assertSame($honsha->id, $record->fresh()->base_id);
    }

    public function test_does_not_move_when_store_is_not_linked_to_any_base(): void
    {
        $honsha = Base::factory()->create(['jinjer_store_id' => '1']);
        $employee = Employee::factory()->for($honsha)->create(['jinjer_employee_id' => '0134']);
        $this->fakeJinjer(['attendances' => [[
            'employee_id' => '0134',
            'attendances' => [$this->attendanceRow('2026-10-21', '09:00', '18:00', '99')],
        ]]]);

        $this->artisan('kosu:check-attendances')->assertSuccessful();

        $this->assertSame($honsha->id, $employee->fresh()->base_id);
    }

    /** @return array<string, mixed> ジンジャーの打刻実績1日ぶん（休憩なし） */
    private function attendanceRow(string $date, string $attendedAt, string $leftAt, string $storeId = '1'): array
    {
        $leftDate = $leftAt < $attendedAt ? Carbon::parse($date)->addDay()->toDateString() : $date;

        return [
            'date' => $date,
            'attended_at' => "{$date} {$attendedAt}:00",
            'left_at' => "{$leftDate} {$leftAt}:00",
            'is_absent' => false,
            'store' => ['id' => $storeId, 'name' => '勤務地'.$storeId],
            'stamps' => [],
        ];
    }
}
