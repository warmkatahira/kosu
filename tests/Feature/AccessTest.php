<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_login_id(): void
    {
        $user = User::factory()->create(['login_id' => 'honsha']);

        $this->post(route('login'), ['login_id' => 'honsha', 'password' => 'password'])
            ->assertRedirect(route('input.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->inactive()->create(['login_id' => 'honsha']);

        $this->post(route('login'), ['login_id' => 'honsha', 'password' => 'password'])
            ->assertSessionHasErrors('login_id');

        $this->assertGuest();
    }

    public function test_general_user_can_only_use_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('input.index'))->assertOk();

        foreach (['workRecords.index', 'admin.customers.index', 'admin.employees.index', 'admin.customer-tabs.index', 'admin.bases.index', 'admin.users.index'] as $route) {
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }

    public function test_tablet_can_only_use_input(): void
    {
        $tablet = User::factory()->tablet()->create();

        $this->actingAs($tablet)->get(route('input.index'))->assertOk();

        foreach (['missingInputs.index', 'workRecords.index', 'admin.customers.index', 'admin.employees.index', 'admin.users.index'] as $route) {
            $this->actingAs($tablet)->get(route($route))->assertForbidden();
        }
    }

    public function test_tablet_sees_no_navigation_menu(): void
    {
        $tablet = User::factory()->tablet()->create();
        $general = User::factory()->create();

        $this->actingAs($tablet)->get(route('input.index'))
            ->assertOk()
            ->assertDontSee(route('missingInputs.index'))
            ->assertSee('ログアウト');

        $this->actingAs($general)->get(route('input.index'))
            ->assertOk()
            ->assertSee(route('missingInputs.index'));
    }

    public function test_base_manager_cannot_manage_users_or_bases(): void
    {
        $user = User::factory()->baseManager()->create();

        foreach (['workRecords.index', 'admin.customers.index', 'admin.employees.index', 'admin.customer-tabs.index'] as $route) {
            $this->actingAs($user)->get(route($route))->assertOk();
        }

        foreach (['admin.bases.index', 'admin.users.index'] as $route) {
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }

    public function test_only_admin_can_register_users(): void
    {
        $base = Base::factory()->create();
        $payload = [
            'name' => '新しい人',
            'login_id' => 'newuser',
            'role' => User::ROLE_GENERAL,
            'base_id' => $base->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_active' => '1',
        ];

        $this->actingAs(User::factory()->baseManager()->create())
            ->post(route('admin.users.store'), $payload)
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.users.store'), $payload)
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', ['login_id' => 'newuser', 'base_id' => $base->id]);
    }

    public function test_every_user_requires_base_including_admin(): void
    {
        foreach ([User::ROLE_GENERAL, User::ROLE_ADMIN] as $role) {
            $this->actingAs(User::factory()->admin()->create())
                ->post(route('admin.users.store'), [
                    'name' => '拠点なし',
                    'login_id' => "no-base-{$role}",
                    'role' => $role,
                    'password' => 'password123',
                    'password_confirmation' => 'password123',
                ])
                ->assertSessionHasErrors('base_id');
        }
    }

    public function test_user_with_multiple_bases_can_switch_only_to_own_bases(): void
    {
        $main = Base::factory()->create(['sort_order' => 1]);
        $second = Base::factory()->create(['sort_order' => 2, 'name' => '第二センター']);
        $notMine = Base::factory()->create(['sort_order' => 3, 'name' => '見られないセンター']);
        $manager = User::factory()->baseManager()->for($main)->create();
        $manager->additionalBases()->attach($second);

        $this->assertTrue($manager->canSwitchBase());
        $this->assertSame($main->id, $manager->currentBase()->id);

        $this->actingAs($manager)->get(route('input.index'))
            ->assertOk()->assertSee('第二センター')->assertDontSee('見られないセンター');

        $this->actingAs($manager)
            ->post(route('currentBase.update'), ['base_id' => $second->id])
            ->assertRedirect(route('input.index'));
        $this->assertSame($second->id, $manager->currentBase()->id);

        $this->actingAs($manager)
            ->post(route('currentBase.update'), ['base_id' => $notMine->id])
            ->assertSessionHasErrors('base_id');
        $this->assertSame($second->id, $manager->currentBase()->id);
    }

    public function test_switching_base_stays_on_the_same_page(): void
    {
        $main = Base::factory()->create();
        $second = Base::factory()->create();
        $manager = User::factory()->baseManager()->for($main)->create();
        $manager->additionalBases()->attach($second);
        $employee = Employee::factory()->for($main)->create();

        $redirects = [
            // 条件は残す。前の拠点の従業員での絞り込みとページ番号は外す
            [route('workRecords.index', ['month' => '2026-10', 'day' => 12, 'employee_id' => $employee->id, 'page' => 2]), route('workRecords.index', ['month' => '2026-10', 'day' => 12])],
            [route('admin.employees.index'), route('admin.employees.index')],
            // 前の拠点の従業員を開いていたら一覧へ
            [route('admin.employees.edit', $employee), route('admin.employees.index')],
            [route('input.show', ['employee' => $employee, 'date' => '2026-10-12']), route('input.index', ['date' => '2026-10-12'])],
            ['https://example.com/unknown', route('input.index')],
        ];

        foreach ($redirects as [$from, $to]) {
            $this->actingAs($manager)
                ->from($from)
                ->post(route('currentBase.update'), ['base_id' => $second->id])
                ->assertRedirect($to);
        }
    }

    public function test_admin_sees_only_assigned_bases(): void
    {
        $main = Base::factory()->create();
        $notAssigned = Base::factory()->create();
        $admin = User::factory()->admin()->for($main)->create();

        $this->assertFalse($admin->canSwitchBase());

        $this->actingAs($admin)
            ->post(route('currentBase.update'), ['base_id' => $notAssigned->id])
            ->assertSessionHasErrors('base_id');

        // 拠点マスタ・ユーザーマスタは拠点に関係なく使える
        $this->actingAs($admin)->get(route('admin.bases.index'))->assertOk();
    }

    public function test_user_form_saves_additional_bases_except_main(): void
    {
        $admin = User::factory()->admin()->create();
        [$main, $second] = Base::factory()->count(2)->create();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => '兼務の人', 'login_id' => 'kenmu', 'role' => 'base_manager', 'base_id' => $main->id,
                'additional_base_ids' => [$main->id, $second->id],
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame([$second->id], User::where('login_id', 'kenmu')->sole()->additionalBases()->pluck('bases.id')->all());
    }

    public function test_user_without_base_cannot_open_input(): void
    {
        $user = User::factory()->create(['base_id' => null]);

        $this->actingAs($user)->get(route('input.index'))->assertForbidden();
    }

    public function test_admin_can_filter_users(): void
    {
        $admin = User::factory()->admin()->create(['name' => '管理者さん']);
        $base = Base::factory()->create();
        User::factory()->tablet()->for($base)->create(['name' => '本社タブレット', 'login_id' => 'honsha-tab']);
        User::factory()->baseManager()->for($base)->create(['name' => '責任者さん', 'is_active' => false]);

        $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'tablet']))
            ->assertOk()->assertSee('本社タブレット')->assertDontSee('責任者さん');

        // 編集・削除ボタンの文言が、絞り込みのプルダウンの値に置き換わらない
        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()->assertSeeInOrder(['本社タブレット', '編集', '削除']);

        $this->actingAs($admin)->get(route('admin.users.index', ['keyword' => 'honsha']))
            ->assertOk()->assertSee('本社タブレット')->assertDontSee('責任者さん');

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'inactive']))
            ->assertOk()->assertSee('責任者さん')->assertDontSee('本社タブレット');

        $this->actingAs($admin)->get(route('admin.users.index', ['base_id' => 'none']))
            ->assertOk()->assertSee('管理者さん')->assertDontSee('本社タブレット');
    }

    public function test_last_login_is_recorded_and_shown(): void
    {
        $user = User::factory()->create(['login_id' => 'yamada', 'password' => 'secret-pass']);
        $updatedAt = $user->updated_at;

        $this->post('/login', ['login_id' => 'yamada', 'password' => 'secret-pass'])->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->last_login_at);
        $this->assertTrue($user->updated_at->equalTo($updatedAt));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.users.index'))
            ->assertSee($user->last_login_at->isoFormat('YYYY/M/D（ddd） HH:mm'));
    }

    public function test_login_id_and_password_must_be_half_width_alphanumeric(): void
    {
        $admin = User::factory()->admin()->create();
        $base = Base::factory()->create();
        $user = User::factory()->for($base)->create();
        $put = fn (string $loginId, string $password) => $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'テスト', 'login_id' => $loginId, 'role' => User::ROLE_GENERAL, 'base_id' => $base->id,
            'password' => $password, 'password_confirmation' => $password, 'is_active' => '1',
        ]);

        $put('やまだ', 'password123')->assertSessionHasErrors('login_id');
        $put('ｙａｍａｄａ', 'password123')->assertSessionHasErrors('login_id');
        $put('yamada_01', 'password123')->assertSessionHasErrors('login_id');
        $put('yamada-01', 'password123')->assertSessionHasErrors('login_id');
        $put('yamada', 'pass-word123')->assertSessionHasErrors('password');
        $put('yamada', 'ぱすわーど１２３４')->assertSessionHasErrors('password');
        $put('Yamada01', 'Password123')->assertSessionHasNoErrors();
    }

    public function test_only_users_turned_on_can_open_analysis(): void
    {
        // 権限に関係なく、オンにした人だけ
        foreach ([User::factory()->admin(), User::factory()->baseManager(), User::factory(), User::factory()->tablet()] as $factory) {
            $allowed = $factory->create(['can_view_analysis' => true]);
            $this->actingAs($allowed)->get(route('analysis.index'))->assertOk();
            $this->actingAs($allowed)->get(route('input.index'))->assertSee(route('analysis.index'));

            $denied = $factory->create(['can_view_analysis' => false]);
            $this->actingAs($denied)->get(route('analysis.index'))->assertForbidden();
            $this->actingAs($denied)->get(route('input.index'))->assertDontSee(route('analysis.index'));
        }
    }

    public function test_admin_role_user_cannot_be_deactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create(['login_id' => 'other']);
        $data = ['name' => '管理者', 'login_id' => 'other', 'base_id' => $other->base_id, 'is_active' => '0'];

        $this->actingAs($admin);
        $this->put(route('admin.users.update', $other), [...$data, 'role' => User::ROLE_ADMIN])->assertSessionHasErrors('is_active');
        $this->put(route('admin.users.update', $admin), [...$data, 'login_id' => 'me', 'role' => User::ROLE_ADMIN])->assertSessionHasErrors('is_active');
        $this->post(route('admin.users.store'), [...$data, 'login_id' => 'new', 'role' => User::ROLE_ADMIN])->assertSessionHasErrors('is_active');
        $this->assertTrue($other->fresh()->is_active);
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertDatabaseMissing('users', ['login_id' => 'new']);

        // 権限を管理者以外に変えれば無効にできる
        $this->put(route('admin.users.update', $other), [...$data, 'role' => User::ROLE_GENERAL])->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->is_active);
    }

    public function test_admin_can_turn_on_analysis_for_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.users.update', $user), [
                'name' => $user->name, 'login_id' => 'yamada', 'role' => $user->role, 'base_id' => $user->base_id,
                'is_active' => '1', 'can_view_analysis' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertTrue($user->fresh()->can_view_analysis);
    }
}
