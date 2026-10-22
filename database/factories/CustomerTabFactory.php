<?php

namespace Database\Factories;

use App\Models\Base;
use App\Models\CustomerTab;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerTab>
 */
class CustomerTabFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'base_id' => Base::factory(),
            'name' => fake()->unique()->word(),
            'sort_order' => 0,
        ];
    }
}
