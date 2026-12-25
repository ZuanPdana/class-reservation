<?php

namespace Database\Factories;

use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $deviceId = 'ESP-'.fake()->unique()->numberBetween(1000, 999999);

        return [
            'device_id' => $deviceId,
            'name' => 'Perangkat '.$deviceId,
            'mqtt_client_id' => 'device-'.$deviceId,
            'mqtt_username' => 'device-'.$deviceId,
            'status' => 'pending',
            'is_active' => true,
        ];
    }

    public function online(): static
    {
        return $this->state(fn (): array => ['status' => 'online', 'last_heartbeat_at' => now('UTC')]);
    }

    /** Still marked online, but the last heartbeat is older than the timeout. */
    public function stale(): static
    {
        return $this->state(fn (): array => ['status' => 'online', 'last_heartbeat_at' => now('UTC')->subMinutes(5)]);
    }

    public function offline(): static
    {
        return $this->state(fn (): array => ['status' => 'offline', 'last_heartbeat_at' => now('UTC')->subHour()]);
    }
}
