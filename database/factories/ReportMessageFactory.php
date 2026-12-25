<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\ReportMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportMessage>
 */
class ReportMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
