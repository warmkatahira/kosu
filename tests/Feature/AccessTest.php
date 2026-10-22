<?php

namespace Tests\Feature;

use App\Models\Base;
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
            'login_id' => 'new-user',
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

        $this->assertDatabaseHas('users', ['login_id' => 'new-user', 'base_id' => $base->id]);
    }

    public function test_non_admin_user_requires_base(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.users.store'), [
                'name' => '拠点なし',
                'login_id' => 'no-base',
                'role' => User::ROLE_GENERAL,
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('base_id');
    }

    public function test_admin_can_switch_current_base(): void
    {
        Base::factory()->create(['sort_order' => 1]);
        $second = Base::factory()->create(['sort_order' => 2, 'name' => '第二センター']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('currentBase.update'), ['base_id' => $second->id])
            ->assertRedirect(route('input.index'));

        $this->assertSame($second->id, $admin->currentBase()->id);
    }

    public function test_user_without_base_cannot_open_input(): void
    {
        $user = User::factory()->create(['base_id' => null]);

        $this->actingAs($user)->get(route('input.index'))->assertForbidden();
    }
}
