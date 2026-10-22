<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\WorkRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkRecord>
 */
class WorkRecordFactory extends Factory
{
    /**
     * 9:00〜18:00、休憩60分＝稼働480分の1日。
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = fake()->dateTimeBetween('-1 month')->format('Y-m-d');

        return [
            'employee_id' => Employee::factory(),
            'base_id' => fn (array $attributes) => Employee::find($attributes['employee_id'])->base_id,
            'work_date' => $date,
            'attended_at' => $date.' 09:00:00',
            'left_at' => $date.' 18:00:00',
            'break_minutes' => 60,
            'working_minutes' => 480,
            'confirmed_by' => null,
            'confirmed_at' => now(),
        ];
    }
}
