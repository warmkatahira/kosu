<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_is_created_with_configured_password(): void
    {
        config(['auth.initial_admin_password' => 'test-password', 'auth.initial_admin_email' => 'admin@example.com']);

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('login_id', 'katahira')->sole();
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertSame('admin@example.com', $admin->email);
        $this->assertTrue(Hash::check('test-password', $admin->password));
    }

    public function test_seeder_stops_without_admin_password(): void
    {
        config(['auth.initial_admin_password' => null]);

        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('パスワード未設定でもシーダーが実行された');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_PASSWORD', $e->getMessage());
        }

        $this->assertSame(0, Base::count());
    }
}
