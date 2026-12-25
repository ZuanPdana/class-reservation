<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(100, 100000);

        return [
            'code' => 'R-'.$number,
            'name' => 'Ruang '.$number,
            'category_id' => Category::factory(),
            'building' => 'Gedung Utama',
            'location' => 'Gedung Utama',
            'status' => 'active',
            'access_mode' => 'enter',
            'booking_window_days' => 30,
            'minimum_notice_minutes' => 0,
            'cutoff_minutes' => 0,
            'max_duration_minutes' => 120,
            'door_grace_seconds' => 30,
        ];
    }

    public function openDaily(string $from = '08:00', string $to = '16:00'): static
    {
        return $this->afterCreating(function (Room $room) use ($from, $to): void {
            foreach (range(0, 6) as $day) {
                $room->operatingHours()->create(['day_of_week' => $day, 'starts_at' => $from, 'ends_at' => $to]);
            }
        });
    }
}
