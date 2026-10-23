<?php

namespace Database\Factories;

use App\Models\Base;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'login_id' => fake()->unique()->userName(),
            'role' => User::ROLE_GENERAL,
            'base_id' => Base::factory(),
            'is_active' => true,
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** 管理者（全拠点を扱うので所属拠点なし） */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_ADMIN,
        ]);
    }

    /** 拠点のタブレット */
    public function tablet(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_TABLET,
        ]);
    }

    /** 拠点責任者 */
    public function baseManager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_BASE_MANAGER,
        ]);
    }

    /** 無効（ログインできない） */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
