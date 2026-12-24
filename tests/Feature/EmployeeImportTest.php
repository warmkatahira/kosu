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

    private Base $base;

    private Base $otherBase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-17 10:00:00');

        $this->base = Base::factory()->create(['name' => '第1営業所', 'jinjer_work_location_id' => '2']);
        $this->otherBase = Base::factory()->create(['name' => '第2営業所', 'jinjer_work_location_id' => '3']);

        $this->fakeJinjer([
            'employees' => [[
                $this->jinjerEmployeeRow('0002', '山田', '太郎'),
                $this->jinjerEmployeeRow('0003', '異動', '次郎'),
                $this->jinjerEmployeeRow('0134', '佐藤', '花子'),
                $this->jinjerEmployeeRow('0200', '第二', '三郎'),
                $this->jinjerEmployeeRow('0300', '未選択', '四郎'),
                $this->jinjerEmployeeRow('0400', '退職', '五郎', '2026-11-30'),
                $this->jinjerEmployeeRow('0500', '所属', '無子'),
            ]],
            'affiliations' => [
                [
                    $this->jinjerAffiliationRow('0002', '2', '第1営業所'),
                    // 第2 → 第1 に異動済み。先の日付の異動はまだ使わない
                    ['employee_id' => '0003', 'affiliations' => [
                        ...$this->jinjerAffiliationRow('0003', '3', '第2営業所', '2027-01-01')['affiliations'],
                        ...$this->jinjerAffiliationRow('0003', '2', '第1営業所', '2026-12-01')['affiliations'],
                        ...$this->jinjerAffiliationRow('0003', '3', '第2営業所', '2026-10-01')['affiliations'],
                    ]],
                    $this->jinjerAffiliationRow('0134', '2', '第1営業所'),
                ],
                [
                    $this->jinjerAffiliationRow('0200', '3', '第2営業所'),
                    $this->jinjerAffiliationRow('0300', '0', '未選択'),
                    $this->jinjerAffiliationRow('0400', '2', '第1営業所'),
                ],
            ],
        ]);
    }

    public function test_employees_of_the_current_work_location_are_imported(): void
    {
        $manager = User::factory()->baseManager()->for($this->base)->create();
        $mine = Employee::factory()->for($this->base)->create(['jinjer_employee_id' => '0002', 'name' => '旧姓 太郎']);
        $inOtherBase = Employee::factory()->for($this->otherBase)->create(['jinjer_employee_id' => '0003', 'name' => '旧姓 次郎']);

        $this->actingAs($manager)
            ->get(route('admin.employees.import'))
            ->assertOk()
            ->assertSee('佐藤 花子')
            ->assertSee('他の勤務地 に登録済み')
            ->assertDontSee('第二 三郎')
            ->assertDontSee('未選択 四郎')
            ->assertDontSee($this->otherBase->name)
            ->assertDontSee('全勤務地をまとめて取り込む');

        // 他の勤務地の人（0200）・ジンジャーにいない人（9999）は選んでも取り込まない
        $this->actingAs($manager)
            ->post(route('admin.employees.import.store'), ['jinjer_ids' => ['0002', '0003', '0134', '0200', '9999']])
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHas('status', 'ジンジャーから取り込みました（追加 1 件 ／ 登録済み 2 件）。');

        $this->assertSame('山田 太郎', $mine->fresh()->name);
        // 他の拠点に登録済みの人は、氏名だけ合わせて所属は変えない
        $this->assertSame('異動 次郎', $inOtherBase->fresh()->name);
        $this->assertSame($this->otherBase->id, $inOtherBase->fresh()->base_id);
        $this->assertDatabaseHas('employees', ['jinjer_employee_id' => '0134', 'name' => '佐藤 花子', 'base_id' => $this->base->id]);
        $this->assertDatabaseCount('employees', 3);
    }

    public function test_admin_imports_employees_of_all_work_locations(): void
    {
        $admin = User::factory()->admin()->for($this->base)->create();

        $this->actingAs($admin)->get(route('admin.employees.import'))->assertSee('全勤務地をまとめて取り込む');

        $this->actingAs($admin)
            ->post(route('admin.employees.import.storeAll'))
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHas('status', 'ジンジャーから取り込みました（追加 4 件 ／ 登録済み 0 件）。勤務地が未選択か、勤務地マスタに無い 2 件は取り込んでいません。');

        $this->assertEqualsCanonicalizing(['0002', '0003', '0134'], $this->base->employees()->pluck('jinjer_employee_id')->all());
        $this->assertSame(['0200'], $this->otherBase->employees()->pluck('jinjer_employee_id')->all());
    }

    public function test_importing_all_keeps_the_base_of_registered_employees(): void
    {
        $admin = User::factory()->admin()->for($this->base)->create();
        $employee = Employee::factory()->for($this->otherBase)->create(['jinjer_employee_id' => '0002', 'name' => '旧姓 太郎']);

        $this->actingAs($admin)
            ->post(route('admin.employees.import.storeAll'))
            ->assertRedirect(route('admin.employees.index'));

        $this->assertSame('山田 太郎', $employee->fresh()->name);
        $this->assertSame($this->otherBase->id, $employee->fresh()->base_id);
    }

    public function test_base_manager_cannot_import_all_work_locations(): void
    {
        $manager = User::factory()->baseManager()->for($this->base)->create();

        $this->actingAs($manager)->post(route('admin.employees.import.storeAll'))->assertForbidden();
        $this->assertDatabaseCount('employees', 0);
    }

    public function test_base_without_work_location_id_cannot_import(): void
    {
        $base = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($base)->create();

        $this->actingAs($manager)
            ->get(route('admin.employees.import'))
            ->assertOk()
            ->assertSee('勤務地IDが設定されていないため、取り込めません。');
    }
}
