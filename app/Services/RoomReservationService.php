<?php

namespace App\Services;

use App\Exceptions\SlotConflictException;
use App\Models\AccessGrant;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Notifications\ReservationConfirmed;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OTPHP\TOTP;

class RoomReservationService
{
    public function createReservation(
        User $owner,
        ?User $initiator,
        Room $room,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): Reservation {
        $startsAt = $startsAt->utc();
        $endsAt = $endsAt->utc();

        try {
            $reservation = Cache::lock('room-reservation-'.$room->id, 10)->block(
                5,
                fn (): Reservation => DB::transaction(
                    fn (): Reservation => $this->createLocked($owner, $initiator, $room, $startsAt, $endsAt),
                ),
            );
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'waktu' => 'Ruangan sedang diproses. Silakan coba lagi.',
            ]);
        }

        // A delivery failure must not undo or hide a committed booking.
        rescue(fn () => $owner->notify(new ReservationConfirmed($reservation->load('room'))));

        return $reservation;
    }

    private function createLocked(
        User $owner,
        ?User $initiator,
        Room $room,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): Reservation {
        // Writing before reading takes SQLite's write lock (and a row lock elsewhere),
        // so concurrent bookings for this room are serialized.
        DB::table('rooms')->where('id', $room->id)->update(['updated_at' => DB::raw('updated_at')]);
        $lockedRoom = Room::whereKey($room->id)->lockForUpdate()->firstOrFail();

        $this->assertBookable($owner->fresh(), $lockedRoom, $startsAt, $endsAt);

        $reservation = Reservation::create([
            'reference' => 'RSV-'.strtoupper(bin2hex(random_bytes(4))),
            'room_id' => $lockedRoom->id,
            'owner_id' => $owner->id,
            'initiated_by' => $initiator?->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => 'confirmed',
            'access_mode' => $lockedRoom->access_mode,
        ]);

        $totp = TOTP::generate();
        AccessGrant::create([
            'room_id' => $lockedRoom->id,
            'reservation_id' => $reservation->id,
            'user_id' => $owner->id,
            'type' => 'reservation',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'totp_secret_encrypted' => $totp->getSecret(),
        ]);

        return $reservation;
    }

    /**
     * Runs every booking rule without creating anything.
     *
     * @throws ValidationException
     */
    public function assertBookable(
        User $owner,
        Room $room,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): void {
        $startsAt = $startsAt->utc();
        $endsAt = $endsAt->utc();

        $this->validateEligibility($owner, $room, $startsAt, $endsAt);

        $conflict = Reservation::query()
            ->where('room_id', $room->id)
            ->notCancelled()
            ->overlapping($startsAt, $endsAt)
            ->exists();

        if ($conflict) {
            throw SlotConflictException::withMessages([
                'waktu' => 'Slot ini sudah dipesan atau bertabrakan dengan reservasi lain.',
            ]);
        }
    }

    public function ownerMayBook(User $owner, Room $room): bool
    {
        return $owner->categories()
            ->wherePivotNull('revoked_at')
            ->where('categories.id', $room->category_id)
            ->where('categories.is_active', true)
            ->exists();
    }

    public function dailyCount(User $owner, Room $room, CarbonImmutable $startsAt): int
    {
        [$dayStart, $dayEnd] = LocalTime::dayBounds($startsAt);

        return Reservation::query()
            ->where('room_id', $room->id)
            ->where('owner_id', $owner->id)
            ->notCancelled()
            ->where('starts_at', '>=', $dayStart)
            ->where('starts_at', '<', $dayEnd)
            ->count();
    }

    private function validateEligibility(
        User $owner,
        Room $room,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): void {
        if (! $owner->is_active) {
            throw ValidationException::withMessages([
                'akun' => 'Akun Penyewa tidak aktif.',
            ]);
        }

        if (! $this->ownerMayBook($owner, $room)) {
            throw ValidationException::withMessages([
                'kategori' => 'Anda belum memiliki izin untuk kategori ruangan ini.',
            ]);
        }

        if ($room->status !== 'active') {
            throw ValidationException::withMessages([
                'ruangan' => 'Ruangan tidak tersedia untuk reservasi.',
            ]);
        }

        $localStart = $startsAt->setTimezone('Asia/Jakarta');
        $localEnd = $endsAt->setTimezone('Asia/Jakarta');
        $exception = $room->scheduleExceptions()
            ->whereDate('date', $localStart->toDateString())
            ->first();

        if ($exception?->is_closed) {
            throw ValidationException::withMessages([
                'jadwal' => 'Ruangan ditutup pada tanggal tersebut.',
            ]);
        }

        if ($exception && $exception->starts_at && $exception->ends_at) {
            $opensAt = $localStart->setTimeFromTimeString((string) $exception->starts_at);
            $closesAt = $localStart->setTimeFromTimeString((string) $exception->ends_at);
        } else {
            $hours = $room->operatingHours()
                ->where('day_of_week', $localStart->dayOfWeek)
                ->get();

            $withinHours = $hours->contains(function ($hour) use ($localStart, $localEnd): bool {
                $opensAt = $localStart->setTimeFromTimeString((string) $hour->starts_at);
                $closesAt = $localStart->setTimeFromTimeString((string) $hour->ends_at);

                return $localStart->gte($opensAt) && $localEnd->lte($closesAt);
            });

            if (! $withinHours) {
                throw ValidationException::withMessages([
                    'jadwal' => 'Waktu reservasi berada di luar jam operasional ruangan.',
                ]);
            }

            $opensAt = null;
            $closesAt = null;
        }

        if (isset($opensAt, $closesAt)
            && ($localStart->lt($opensAt) || $localEnd->gt($closesAt))) {
            throw ValidationException::withMessages([
                'jadwal' => 'Waktu reservasi berada di luar jam operasional khusus ruangan.',
            ]);
        }

        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages([
                'waktu' => 'Waktu selesai harus setelah waktu mulai.',
            ]);
        }

        $duration = (int) $startsAt->diffInMinutes($endsAt);
        if ($duration > $room->max_duration_minutes) {
            throw ValidationException::withMessages([
                'durasi' => 'Durasi reservasi melebihi batas maksimum ruangan.',
            ]);
        }

        $now = CarbonImmutable::now('UTC');
        if ($startsAt->lt($now->addMinutes($room->minimum_notice_minutes))) {
            throw ValidationException::withMessages([
                'waktu' => 'Reservasi belum memenuhi waktu pemberitahuan minimum.',
            ]);
        }

        if ($startsAt->gt($now->addDays($room->booking_window_days))) {
            throw ValidationException::withMessages([
                'waktu' => 'Reservasi melebihi jendela pemesanan ruangan.',
            ]);
        }

        if ($room->cutoff_minutes > 0 && $startsAt->lt($now->addMinutes($room->cutoff_minutes))) {
            throw ValidationException::withMessages([
                'waktu' => 'Waktu reservasi melewati batas pemesanan harian.',
            ]);
        }

        if ($room->daily_booking_limit && $this->dailyCount($owner, $room, $startsAt) >= $room->daily_booking_limit) {
            throw ValidationException::withMessages([
                'kuota' => 'Kuota reservasi harian untuk ruangan ini sudah terpenuhi.',
            ]);
        }
    }
}
