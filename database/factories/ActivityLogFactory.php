<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityLog>
 */
class ActivityLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory()->state(['role' => 'Admin']),
            'action' => 'account.updated',
            'target_label' => fake()->name(),
            'outcome' => 'Berhasil',
        ];
    }
}
