<?php

namespace Database\Factories;

use App\Models\Base;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'base_id' => Base::factory(),
            'jinjer_employee_id' => fake()->unique()->numerify('####'),
            'name' => fake()->name(),
            'is_active' => true,
            'requires_work_input' => true,
        ];
    }
}
