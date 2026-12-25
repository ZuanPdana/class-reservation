<?php

namespace Database\Seeders;

use App\Models\AccessGrant;
use App\Models\Category;
use App\Models\Device;
use App\Models\EmqxConfig;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomIncident;
use App\Models\RoomPairing;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BrokerHealth;
use App\Services\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use OTPHP\TOTP;

/**
 * Local demo data for the Admin dashboard. Run after the default seeder:
 * php artisan db:seed --class=DemoDashboardSeeder
 */
class DemoDashboardSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('Data demo hanya untuk lingkungan lokal atau pengujian.');

            return;
        }

        $admin = User::query()->where('role', 'Admin')->firstOrFail();
        $manager = User::query()->where('role', 'Pengelola')->firstOrFail();
        $tenant = User::query()->where('role', 'Penyewa')->firstOrFail();
        $tenants = collect([$tenant, $this->tenant('Rina Lestari', 'rina@example.test'), $this->tenant('Bagas Pratama', 'bagas@example.test')]);

        $classroom = Category::query()->firstOrFail();
        $lab = Category::query()->firstOrCreate(['slug' => 'laboratorium'], ['name' => 'Laboratorium']);
        $meeting = Category::query()->firstOrCreate(['slug' => 'ruang-rapat'], ['name' => 'Ruang Rapat']);
        foreach ($tenants as $member) {
            $member->categories()->syncWithoutDetaching([
                $classroom->id => ['granted_by' => $manager->id, 'granted_at' => now()],
                $lab->id => ['granted_by' => $manager->id, 'granted_at' => now()],
            ]);
        }

        $rooms = collect([
            Room::query()->where('code', 'KLS-101')->firstOrFail(),
            $this->room('KLS-102', 'Ruang Kelas 102', $classroom, 'Gedung Utama'),
            $this->room('LAB-201', 'Laboratorium Komputer', $lab, 'Gedung Teknik'),
            $this->room('RPT-301', 'Ruang Rapat Senat', $meeting, 'Gedung Rektorat', 'maintenance'),
        ]);
        // Only rooms without any hours get demo hours, so existing schedules stay as they are.
        foreach ($rooms as $room) {
            if ($room->operatingHours()->exists()) {
                continue;
            }

            foreach (range(0, 6) as $day) {
                $room->operatingHours()->create(['day_of_week' => $day, 'starts_at' => '06:00', 'ends_at' => '18:00']);
            }
        }
        $manager->managedRooms()->syncWithoutDetaching([$rooms[0]->id, $rooms[1]->id]);

        $now = LocalTime::now();
        $current = $now->setTime($now->hour, intdiv($now->minute, 15) * 15);
        $today = $now->startOfDay();
        $this->book($rooms[0], $tenants[0], $current->subMinutes(30), 60);
        $this->book($rooms[0], $tenants[1], $current->addMinutes(30), 90, $admin);
        $this->book($rooms[1], $tenants[2], $today->setTime(9, 0), 60);
        $this->book($rooms[1], $tenants[0], $today->setTime(10, 0), 120);
        $this->book($rooms[2], $tenants[1], $today->setTime(13, 0), 90);
        foreach ([1 => 2, 2 => 3, 3 => 1, 5 => 4, 6 => 2, 9 => 1, 12 => 3, 18 => 2, 24 => 5] as $daysAgo => $count) {
            for ($i = 0; $i < $count; $i++) {
                $this->book($rooms[$i % 3], $tenants[$i % 3], $today->subDays($daysAgo)->setTime(8 + $i * 2, 0), 60);
            }
        }

        $online = $this->device('ESP-A101', 'Kunci Kelas 101', ['status' => 'online', 'last_heartbeat_at' => now('UTC'), 'last_sensor_at' => now('UTC')->subMinute(), 'door_state' => 'closed']);
        $offline = $this->device('ESP-B201', 'Kunci Lab Komputer', ['status' => 'offline', 'last_heartbeat_at' => now('UTC')->subMinutes(25)]);
        $this->device('ESP-C102', 'Kunci Kelas 102 (cadangan)', ['status' => 'pending']);
        $this->device('ESP-D900', 'Perangkat lama', ['status' => 'offline', 'is_active' => false]);
        foreach ([[$online, $rooms[0]], [$offline, $rooms[2]]] as [$device, $room]) {
            RoomPairing::query()->firstOrCreate(['device_id' => $device->id, 'unpaired_at' => null], ['room_id' => $room->id, 'paired_at' => now('UTC')->subWeek()]);
        }

        if (Report::query()->doesntExist()) {
            Report::create(['submitter_id' => $tenants[1]->id, 'recipient_id' => $admin->id, 'room_id' => $rooms[2]->id, 'subject' => 'Proyektor laboratorium tidak menyala', 'type' => 'Fasilitas', 'description' => 'Proyektor di laboratorium tidak menampilkan gambar.']);
            Report::create(['submitter_id' => $manager->id, 'recipient_id' => $admin->id, 'subject' => 'Permintaan perangkat tambahan', 'type' => 'Perangkat', 'description' => 'Mohon satu perangkat untuk Ruang Rapat Senat.', 'status' => 'Diproses']);
            Report::create(['submitter_id' => $tenants[2]->id, 'recipient_id' => $manager->id, 'room_id' => $rooms[0]->id, 'subject' => 'Kursi rusak (untuk Pengelola)', 'type' => 'Fasilitas', 'description' => 'Dua kursi patah.']);
        }

        RoomIncident::query()->firstOrCreate(['room_id' => $rooms[0]->id, 'status' => 'open'], ['type' => 'door_left_open', 'opened_at' => now('UTC')->subMinutes(12)]);

        if (config('emqx.transport') === 'fake' && EmqxConfig::query()->doesntExist()) {
            EmqxConfig::create(['host' => 'broker.simulasi.local', 'port' => 8883, 'scheme' => 'tls', 'status' => 'Siap', 'last_tested_at' => now('UTC')]);
            app(BrokerHealth::class)->recordSubscriberHeartbeat();
        }

        $logger = app(ActivityLogger::class);
        $logger->record($admin, 'device.paired', 'Kunci Kelas 101 → Ruang Kelas 101', $online);
        $logger->record($admin, 'account.created', 'Rina Lestari (Penyewa)', $tenants[1]);
    }

    private function tenant(string $name, string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password', 'role' => 'Penyewa']);
    }

    private function room(string $code, string $name, Category $category, string $building, string $status = 'active'): Room
    {
        return Room::query()->firstOrCreate(['code' => $code], [
            'name' => $name,
            'category_id' => $category->id,
            'building' => $building,
            'status' => $status,
        ]);
    }

    private function book(Room $room, User $owner, CarbonImmutable $start, int $minutes, ?User $creator = null): void
    {
        $startsAt = $start->utc();
        $endsAt = $startsAt->addMinutes($minutes);
        $taken = Reservation::query()->where('room_id', $room->id)->notCancelled()->overlapping($startsAt, $endsAt)->exists();

        if ($taken) {
            return;
        }

        $reservation = Reservation::create([
            'reference' => 'RSV-'.strtoupper(bin2hex(random_bytes(4))),
            'room_id' => $room->id,
            'owner_id' => $owner->id,
            'initiated_by' => $creator?->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => 'confirmed',
            'access_mode' => 'enter',
        ]);
        AccessGrant::create([
            'room_id' => $room->id,
            'reservation_id' => $reservation->id,
            'user_id' => $owner->id,
            'type' => 'reservation',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'totp_secret_encrypted' => TOTP::generate()->getSecret(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function device(string $id, string $name, array $attributes): Device
    {
        return Device::query()->updateOrCreate(['device_id' => $id], [
            'name' => $name,
            'mqtt_client_id' => 'device-'.$id,
            'mqtt_username' => 'device-'.$id,
            ...$attributes,
        ]);
    }
}
