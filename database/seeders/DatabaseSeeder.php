<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin Utama',
            'email' => 'admin@example.test',
            'password' => Hash::make('password'),
            'role' => 'Admin',
        ]);

        $manager = User::factory()->create([
            'name' => 'Pengelola Satu',
            'email' => 'pengelola@example.test',
            'password' => Hash::make('password'),
            'role' => 'Pengelola',
        ]);

        $tenant = User::factory()->create([
            'name' => 'Penyewa Demo',
            'email' => 'penyewa@example.test',
            'password' => Hash::make('password'),
            'role' => 'Penyewa',
        ]);

        $category = Category::create([
            'name' => 'Ruang Kelas Semester 1',
            'slug' => 'ruang-kelas-semester-1',
            'description' => 'Kategori ruangan kelas demo.',
        ]);
        $category->managers()->attach($manager->id);

        $tenant->categories()->syncWithoutDetaching([
            $category->id => [
                'granted_by' => $manager->id,
                'granted_at' => now(),
            ],
        ]);

        $room = Room::create([
            'code' => 'KLS-101',
            'name' => 'Ruang Kelas 101',
            'category_id' => $category->id,
            'building' => 'Gedung Utama',
            'floor' => 'Lantai 1',
            'room_number' => '101',
            'location' => 'Sebelah Timur',
            'capacity' => 40,
            'status' => 'active',
            'access_mode' => 'enter',
            'booking_window_days' => 30,
            'minimum_notice_minutes' => 0,
            'cutoff_minutes' => 0,
            'max_duration_minutes' => 120,
            'daily_booking_limit' => 2,
            'door_grace_seconds' => 30,
        ]);
        $room->managers()->attach($manager->id);

        foreach (range(1, 5) as $day) {
            $room->operatingHours()->create([
                'day_of_week' => $day,
                'starts_at' => '08:00',
                'ends_at' => '16:00',
            ]);
        }
    }
}
