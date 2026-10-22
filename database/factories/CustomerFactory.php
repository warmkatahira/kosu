<?php

namespace Database\Factories;

use App\Models\Base;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'base_id' => Base::factory(),
            'name' => fake()->unique()->company(),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
