<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_issued_password_must_change_it_first(): void
    {
        $user = User::factory()->admin()->create();
        $password = $user->issuePassword();

        $this->actingAs($user);
        $this->get(route('input.index'))->assertRedirect(route('password.edit'));
        $this->get(route('admin.users.index'))->assertRedirect(route('password.edit'));
        $this->get(route('password.edit'))->assertOk()->assertSee('使い始める前に')->assertDontSee(route('admin.users.index'));

        // 発行されたパスワードのままにはできない
        $this->change($password, $password)->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);

        $this->change($password, 'newPassword1')->assertRedirect(route('input.index'));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->get(route('input.index'))->assertOk();
    }

    public function test_user_can_change_own_password_from_menu(): void
    {
        foreach ([User::factory(), User::factory()->baseManager(), User::factory()->admin()] as $factory) {
            $user = $factory->create();

            $this->actingAs($user)->get(route('input.index'))->assertSee(route('password.edit'));
            $this->change('wrong', 'newPassword1')->assertSessionHasErrors('current_password');
            $this->change('password', 'short1')->assertSessionHasErrors('password');
            $this->change('password', 'new-password')->assertSessionHasErrors('password');
            $this->change('password', 'newPassword1')->assertSessionHasNoErrors();

            $this->assertTrue(Hash::check('newPassword1', $user->fresh()->password));
        }
    }

    public function test_tablet_cannot_change_password(): void
    {
        $this->actingAs(User::factory()->tablet()->create());

        $this->get(route('input.index'))->assertOk()->assertDontSee(route('password.edit'));
        $this->get(route('password.edit'))->assertForbidden();
        $this->change('password', 'newPassword1')->assertForbidden();
    }

    public function test_user_who_must_change_password_can_log_out(): void
    {
        $user = User::factory()->create();
        $user->issuePassword();

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function change(string $current, string $new): TestResponse
    {
        return $this->put(route('password.update'), [
            'current_password' => $current, 'password' => $new, 'password_confirmation' => $new,
        ]);
    }
}
