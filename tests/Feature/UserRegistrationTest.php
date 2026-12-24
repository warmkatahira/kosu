<?php

namespace Tests\Feature;

use App\Mail\UserRegistered;
use App\Models\Base;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class UserRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_url_login_id_and_initial_password_are_mailed(): void
    {
        Mail::fake();

        $this->register(['email' => 'yamada@example.com'])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', 'ユーザーを登録し、案内メールを送りました。')
            ->assertSessionMissing('issuedPassword');

        $user = User::where('login_id', 'yamada')->sole();
        $this->assertTrue($user->must_change_password);

        Mail::assertSent(UserRegistered::class, function (UserRegistered $mail) use ($user) {
            $mail->assertSeeInText(route('login'));
            $mail->assertSeeInText('ログインID: yamada');
            $mail->assertSeeInText('初期パスワード: '.$mail->password);
            $mail->assertSeeInText('パスワードの変更が必要です');

            return $mail->hasTo('yamada@example.com')
                && preg_match('/\A[A-Za-z0-9]{12}\z/', $mail->password) === 1
                && Hash::check($mail->password, $user->password);
        });
    }

    public function test_password_is_shown_once_when_there_is_no_email(): void
    {
        Mail::fake();

        $this->register()->assertRedirect(route('admin.users.index'));
        $password = session('issuedPassword')['password'];

        Mail::assertNothingSent();
        $this->assertTrue(Hash::check($password, User::where('login_id', 'yamada')->sole()->password));
        $this->get(route('admin.users.index'))->assertOk()->assertSee($password)->assertSee('メールアドレスが無いため');
        $this->get(route('admin.users.index'))->assertOk()->assertDontSee($password);
    }

    public function test_password_is_shown_when_mail_cannot_be_sent(): void
    {
        Mail::shouldReceive('to->send')->andThrow(new RuntimeException('SMTP error'));

        $this->register(['email' => 'yamada@example.com'])->assertRedirect(route('admin.users.index'));
        $password = session('issuedPassword')['password'];

        $this->assertDatabaseHas('users', ['login_id' => 'yamada']);
        $this->get(route('admin.users.index'))
            ->assertSee($password)
            ->assertSee('案内メールを送信できませんでした。');
    }

    public function test_mail_is_not_sent_to_inactive_user(): void
    {
        Mail::fake();

        $this->register(['email' => 'yamada@example.com', 'is_active' => '0'])->assertSessionHas('issuedPassword');

        Mail::assertNothingSent();
    }

    public function test_tablet_does_not_need_to_change_password(): void
    {
        $this->register(['role' => User::ROLE_TABLET]);

        $this->assertFalse(User::where('login_id', 'yamada')->sole()->must_change_password);
    }

    /** @param  array<string, mixed>  $data */
    private function register(array $data = []): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.users.store'), $data + [
            'name' => '山田', 'login_id' => 'yamada', 'role' => User::ROLE_GENERAL,
            'base_id' => Base::factory()->create()->id, 'is_active' => '1',
        ]);
    }
}
