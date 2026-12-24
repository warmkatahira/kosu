<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesJinjer;
use Tests\TestCase;

class ImportEmployeesTest extends TestCase
{
    use FakesJinjer, RefreshDatabase;

    public function test_registers_only_unregistered_employees_to_the_base_of_their_work_location(): void
    {
        $this->travelTo('2026-12-24 02:30:00');
        $base = Base::factory()->create(['jinjer_work_location_id' => '2']);
        $otherBase = Base::factory()->create(['jinjer_work_location_id' => '3']);
        $registered = Employee::factory()->for($otherBase)->create(['jinjer_employee_id' => '0002', 'name' => '旧姓 太郎']);
        $inactive = Employee::factory()->for($base)->create(['jinjer_employee_id' => '0003', 'is_active' => false]);

        $this->fakeJinjer([
            'employees' => [[
                $this->jinjerEmployeeRow('0002', '山田', '太郎'),
                $this->jinjerEmployeeRow('0003', '無効', '次郎'),
                $this->jinjerEmployeeRow('0134', '佐藤', '花子'),
                $this->jinjerEmployeeRow('0300', '未選択', '四郎'),
                $this->jinjerEmployeeRow('0400', '退職', '五郎', '2026-11-30'),
                $this->jinjerEmployeeRow('0500', '拠点', '無子'),
            ]],
            'affiliations' => [[
                $this->jinjerAffiliationRow('0002', '2', '第1営業所'),
                $this->jinjerAffiliationRow('0003', '2', '第1営業所'),
                $this->jinjerAffiliationRow('0134', '2', '第1営業所'),
                $this->jinjerAffiliationRow('0300', '0', '未選択'),
                $this->jinjerAffiliationRow('0400', '2', '第1営業所'),
                $this->jinjerAffiliationRow('0500', '99', 'マスタに無い勤務地'),
            ]],
        ]);

        // 続けて実行しても二重に登録しない
        $this->artisan('kosu:import-employees')->assertSuccessful();
        $this->artisan('kosu:import-employees')->assertSuccessful();

        $this->assertDatabaseCount('employees', 3);
        $this->assertDatabaseHas('employees', ['jinjer_employee_id' => '0134', 'name' => '佐藤 花子', 'base_id' => $base->id, 'is_active' => true, 'requires_work_input' => true]);
        // 登録済みの人は氏名も所属も有効・無効も変えない
        $this->assertSame('旧姓 太郎', $registered->fresh()->name);
        $this->assertSame($otherBase->id, $registered->fresh()->base_id);
        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_fails_without_registering_when_jinjer_is_unavailable(): void
    {
        Http::fake(['*' => Http::response(['results' => 'failure'], 500)]);

        $this->artisan('kosu:import-employees')->assertFailed();

        $this->assertDatabaseCount('employees', 0);
    }
}
