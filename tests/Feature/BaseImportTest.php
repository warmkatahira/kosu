<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesJinjer;
use Tests\TestCase;

class BaseImportTest extends TestCase
{
    use FakesJinjer, RefreshDatabase;

    public function test_selected_work_locations_are_added_or_updated_as_bases(): void
    {
        $admin = User::factory()->admin()->for(Base::factory()->create(['name' => '管理用']))->create();
        $linked = Base::factory()->create(['name' => '旧第2営業所', 'jinjer_work_location_id' => '3', 'sort_order' => 50, 'is_active' => false]);
        $sameName = Base::factory()->create(['name' => '第1営業所']);

        // 同じ勤務地の人が何人いても1件。「未選択」（ID 0）と打刻グループは出さない
        $this->fakeJinjer(['affiliations' => [
            [
                $this->jinjerAffiliationRow('0001', '9', 'IMP三郷'),
                $this->jinjerAffiliationRow('0002', '2', '第1営業所'),
                $this->jinjerAffiliationRow('0003', '0', '未選択'),
            ],
            [
                $this->jinjerAffiliationRow('0004', '3', '第2営業所'),
                $this->jinjerAffiliationRow('0005', '2', '第1営業所'),
                $this->jinjerAffiliationRow('0006', '4', '第3営業所'),
            ],
        ]]);

        $this->actingAs($admin)
            ->get(route('admin.bases.import'))
            ->assertOk()
            ->assertSeeInOrder(['第1営業所', '第2営業所', '第3営業所', 'IMP三郷'])
            ->assertSee('勤務地名が違います（旧第2営業所）')
            ->assertDontSee('未選択')
            ->assertDontSee('システム課');

        $this->actingAs($admin)
            ->post(route('admin.bases.import.store'), ['work_location_ids' => ['2', '3', '9', '999']])
            ->assertRedirect(route('admin.bases.index'))
            ->assertSessionHas('status', 'ジンジャーから取り込みました（追加 1 件 ／ 更新 2 件）。');

        // 表示順と有効・無効はこのシステムの設定のまま
        $this->assertDatabaseHas('bases', ['id' => $linked->id, 'name' => '第2営業所', 'sort_order' => 50, 'is_active' => false]);
        $this->assertDatabaseHas('bases', ['id' => $sameName->id, 'jinjer_work_location_id' => '2']);
        $this->assertDatabaseHas('bases', ['jinjer_work_location_id' => '9', 'name' => 'IMP三郷', 'sort_order' => 9, 'is_active' => true]);
        $this->assertDatabaseMissing('bases', ['name' => '第3営業所']);
        $this->assertDatabaseCount('bases', 4);
    }

    public function test_work_location_selection_is_required(): void
    {
        $admin = User::factory()->admin()->for(Base::factory())->create();

        $this->actingAs($admin)
            ->post(route('admin.bases.import.store'))
            ->assertSessionHasErrors('work_location_ids');
    }

    public function test_only_admin_can_import_bases(): void
    {
        $manager = User::factory()->baseManager()->for(Base::factory())->create();

        $this->actingAs($manager)->get(route('admin.bases.import'))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.bases.import.store'), ['work_location_ids' => ['1']])->assertForbidden();
    }
}
