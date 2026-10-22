<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\WorkRecord;
use App\Models\WorkRecordDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkRecordDetail>
 */
class WorkRecordDetailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_record_id' => WorkRecord::factory(),
            'customer_id' => Customer::factory(),
            'minutes' => 60,
        ];
    }
}
