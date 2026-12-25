<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'submitter_id' => User::factory(),
            'recipient_id' => null,
            'subject' => 'Laporan '.fake()->word(),
            'type' => 'Umum',
            'description' => fake()->sentence(),
            'status' => 'Baru',
        ];
    }
}
