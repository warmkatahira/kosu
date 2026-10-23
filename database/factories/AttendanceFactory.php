<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * 9:00〜18:00、休憩60分＝稼働480分の1日。
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = fake()->dateTimeBetween('-10 days', '-1 day')->format('Y-m-d');

        return [
            'employee_id' => Employee::factory(),
            'work_date' => $date,
            'attended_at' => $date.' 09:00:00',
            'left_at' => $date.' 18:00:00',
            'break_minutes' => 60,
            'working_minutes' => 480,
        ];
    }
}
