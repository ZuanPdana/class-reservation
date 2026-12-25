<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now('UTC')->addDay()->startOfHour();

        return [
            'reference' => 'RSV-'.strtoupper(bin2hex(random_bytes(4))),
            'room_id' => Room::factory(),
            'owner_id' => User::factory(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'status' => 'confirmed',
            'access_mode' => 'enter',
        ];
    }

    public function between(CarbonInterface $startsAt, CarbonInterface $endsAt): static
    {
        return $this->state(fn (): array => [
            'starts_at' => $startsAt->copy()->utc(),
            'ends_at' => $endsAt->copy()->utc(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => 'cancelled', 'cancelled_at' => now('UTC')]);
    }
}
