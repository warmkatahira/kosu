<?php

namespace Database\Factories;

use App\Models\Base;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Base>
 */
class BaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().'センター',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
