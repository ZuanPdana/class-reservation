<?php

namespace App\Services;

use App\Models\AccessCommand;
use App\Models\AccessGrant;
use App\Models\AccessLog;
use App\Models\ConsumedCodePeriod;
use App\Models\Device;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use OTPHP\TOTP;

/**
 * Authoritative access control, TOTP lifecycle and temporary grant management.
 * Never logs, caches publicly, or exposes TOTP secrets or raw keypad input.
 */
class AccessService
{
    public function __construct(private ActivityLogger $logger) {}

    public const TOTP_DIGITS = 6;

    public const FINISH_CODE = '000000';

    public const TOTP_PERIOD_SECONDS = 30;

    public const TEMP_GRANT_SECONDS = 120;

    public const MAX_FAILED_CODE_ATTEMPTS = 5;

    public const LOCKOUT_SECONDS = 60;

    /**
     * Builds the non-secret access status payload for the owner's view/API.
     * Returns the live 6-digit code only when every authorization rule passes right now.
     *
     * @return array<string, mixed>
     */
    public function evaluateGrantForOwner(AccessGrant $grant, User $viewer, ?CarbonInterface $moment = null): array
    {
        $now = ($moment ? CarbonImmutable::instance($moment) : CarbonImmutable::now('UTC'))->utc();
        $grant->loadMissing(['room.category', 'room.activePairing.device', 'reservation']);

        $room = $grant->room;
        $reservation = $grant->reservation;
        $device = $room->activePairing?->device;
        $isOwner = (int) $grant->user_id === (int) $viewer->id;

        if (! $isOwner || ! $viewer->is_active) {
            return $this->deniedState('unauthorized', 'Akses Ditolak', 'Anda tidak memiliki izin untuk melihat akses ini.', $now);
        }

        if ($grant->status === 'cancelled' || $reservation?->status === 'cancelled') {
            return $this->deniedState('cancelled', 'Dibatalkan', 'Reservasi atau akses ini telah dibatalkan. Kode sudah tidak berlaku.', $now);
        }

        if ($grant->status === 'revoked' || ! $viewer->hasActiveCategoryAccess($room->category_id)) {
            return $this->deniedState('revoked', 'Akses Dicabut', 'Hak akses kategori ruang Anda telah dicabut. Hubungi pengelola untuk informasi lebih lanjut.', $now);
        }

        if ($room->status !== 'active') {
            return $this->deniedState('room_unavailable', 'Ruang Tidak Aktif', 'Ruangan sedang tidak aktif atau dalam pemeliharaan.', $now);
        }

        if ($grant->status !== 'active' || $grant->ends_at->lte($now)) {
            return $this->deniedState('expired', 'Kedaluwarsa', 'Masa berlaku akses telah berakhir.', $now);
        }

        if ($grant->starts_at->gt($now)) {
            return [
                'state' => 'not_yet_active',
                'label' => 'Belum Berlaku',
                'message' => 'Akses mulai berlaku pada '.LocalTime::dateTime($grant->starts_at).'.',
                'can_show_code' => false,
                'code' => null,
                'mode' => $reservation?->access_mode ?? $room->access_mode,
                'starts_at' => $grant->starts_at->toIso8601String(),
                'ends_at' => $grant->ends_at->toIso8601String(),
                'server_time' => $now->toIso8601String(),
                'seconds_remaining' => 0,
                'period' => null,
                'device_connected' => (bool) $device?->isConnected(),
                'device_label' => $device ? $device->connectivityLabel() : 'Belum Ada Perangkat',
                'show_code_option' => false,
            ];
        }

        $isDeviceOffline = $device !== null && ! $device->isConnected();
        if ($isDeviceOffline) {
            return [
                'state' => 'disconnected',
                'label' => 'Perangkat Terputus',
                'message' => 'Perangkat pintu sedang terputus. Kode disembunyikan sampai perangkat kembali terhubung.',
                'can_show_code' => false,
                'code' => null,
                'mode' => $reservation?->access_mode ?? $room->access_mode,
                'starts_at' => $grant->starts_at->toIso8601String(),
                'ends_at' => $grant->ends_at->toIso8601String(),
                'server_time' => $now->toIso8601String(),
                'seconds_remaining' => 0,
                'period' => null,
                'device_connected' => false,
                'device_label' => $device->connectivityLabel(),
                'show_code_option' => false,
            ];
        }

        $period = intdiv($now->getTimestamp(), self::TOTP_PERIOD_SECONDS);
        $secondsRemaining = self::TOTP_PERIOD_SECONDS - ($now->getTimestamp() % self::TOTP_PERIOD_SECONDS);
        $grantEndsIn = max(0, (int) $now->diffInSeconds($grant->ends_at, false));
        $mode = $grant->type === 'temporary' ? 'code' : ($reservation?->access_mode ?? $room->access_mode);
        $verified = $mode === 'code' && $device && $reservation && $this->hasVerifiedCode($grant, $device, $now);
        $isConsumed = $verified || $grant->consumedPeriods()->where('period', $period)->exists();

        $code = $isConsumed ? null : str_pad($this->makeTotp($grant->totp_secret_encrypted)->at($now->getTimestamp()), self::TOTP_DIGITS, '0', STR_PAD_LEFT);
        if ($isConsumed || $code === self::FINISH_CODE) {
            return [
                'state' => $verified ? 'active_enter' : 'code_used',
                'label' => $verified ? 'Kode Terverifikasi' : ($isConsumed ? 'Kode Terpakai' : 'Menunggu Kode Baru'),
                'message' => $verified
                    ? 'Tekan * tanpa kode untuk membuka pintu lagi sampai reservasi berakhir. Siapa pun di keypad dapat menggunakan tombol ini.'
                    : 'Tunggu kode berikutnya dalam '.$secondsRemaining.' detik.',
                'can_show_code' => false,
                'code' => null,
                'mode' => $mode,
                'starts_at' => $grant->starts_at->toIso8601String(),
                'ends_at' => $grant->ends_at->toIso8601String(),
                'server_time' => $now->toIso8601String(),
                'seconds_remaining' => $secondsRemaining,
                'grant_seconds_remaining' => $grantEndsIn,
                'period' => $period,
                'device_connected' => $device?->isConnected() ?? false,
                'device_label' => $device ? $device->connectivityLabel() : 'Belum Ada Perangkat',
                'show_code_option' => ! $verified,
            ];
        }

        return [
            'state' => $mode === 'enter' ? 'active_enter' : 'active_code',
            'label' => $mode === 'enter' ? 'Aktif (Mode Enter)' : 'Aktif (Mode Kode)',
            'message' => $mode === 'enter'
                ? 'Tekan Enter pada keypad untuk membuka kunci.'
                : ($reservation ? 'Masukkan kode sekali, lalu tekan Enter. Setelah itu, cukup tekan * sampai reservasi berakhir.' : 'Masukkan kode pada keypad, lalu tekan Enter.'),
            'can_show_code' => true,
            'code' => $code,
            'mode' => $mode,
            'starts_at' => $grant->starts_at->toIso8601String(),
            'ends_at' => $grant->ends_at->toIso8601String(),
            'server_time' => $now->toIso8601String(),
            'seconds_remaining' => $secondsRemaining,
            'grant_seconds_remaining' => $grantEndsIn,
            'period' => $period,
            'device_connected' => $device?->isConnected() ?? false,
            'device_label' => $device ? $device->connectivityLabel() : 'Belum Ada Perangkat',
            'show_code_option' => true,
        ];
    }

    /**
     * Issues (or returns existing active) temporary code grant for an eligible user when a room is open and free.
     * Expires after TEMP_GRANT_SECONDS (default 2 minutes), capped at closing time or next booking.
     */
    public function requestTemporaryGrant(User $user, Room $room, ?CarbonInterface $moment = null): AccessGrant
    {
        $now = ($moment ? CarbonImmutable::instance($moment) : CarbonImmutable::now('UTC'))->utc();

        return DB::transaction(function () use ($user, $room, $now): AccessGrant {
            DB::table('rooms')->where('id', $room->id)->update(['updated_at' => DB::raw('updated_at')]);
            $lockedRoom = Room::query()->with(['category', 'operatingHours', 'scheduleExceptions'])->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if (! $user->is_active) {
                throw ValidationException::withMessages(['akses' => 'Akun Anda tidak aktif.']);
            }

            if (! $user->hasActiveCategoryAccess($lockedRoom->category_id)) {
                throw ValidationException::withMessages(['akses' => 'Anda tidak memiliki hak akses kategori untuk ruangan ini.']);
            }

            if ($lockedRoom->status !== 'active') {
                throw ValidationException::withMessages(['akses' => 'Ruangan sedang tidak aktif atau dalam pemeliharaan.']);
            }

            // Reject if there is an active booking in this room right now.
            $ongoing = Reservation::query()->where('room_id', $lockedRoom->id)->ongoing($now)->exists();
            if ($ongoing) {
                throw ValidationException::withMessages(['akses' => 'Ruangan sedang digunakan oleh reservasi aktif.']);
            }

            $closingAt = $this->currentOpeningEndUtc($lockedRoom, $now);
            if ($closingAt === null || $closingAt->lte($now)) {
                throw ValidationException::withMessages(['akses' => 'Ruangan sedang di luar jam operasional atau ditutup.']);
            }

            // Cap expiry at closing time or the start of the next reservation.
            $nextBookingStart = Reservation::query()
                ->where('room_id', $lockedRoom->id)
                ->where('status', 'confirmed')
                ->where('starts_at', '>', $now)
                ->orderBy('starts_at')
                ->value('starts_at');

            $endsAt = $now->addSeconds(self::TEMP_GRANT_SECONDS)->min($closingAt);
            if ($nextBookingStart !== null) {
                $nextStartUtc = CarbonImmutable::parse($nextBookingStart, 'UTC');
                $endsAt = $endsAt->min($nextStartUtc);
            }

            if ($endsAt->lte($now)) {
                throw ValidationException::withMessages(['akses' => 'Slot berikutnya segera dimulai. Kode sementara tidak dapat diterbitkan.']);
            }

            // Expire any stale temporary grants for this room first.
            AccessGrant::query()
                ->where('room_id', $lockedRoom->id)
                ->where('type', 'temporary')
                ->where('status', 'active')
                ->where('ends_at', '<=', $now)
                ->update(['status' => 'expired']);

            // Allow one current temporary grant per room.
            $existing = AccessGrant::query()
                ->where('room_id', $lockedRoom->id)
                ->where('type', 'temporary')
                ->where('status', 'active')
                ->where('ends_at', '>', $now)
                ->first();

            if ($existing) {
                if ((int) $existing->user_id === (int) $user->id) {
                    return $existing;
                }

                throw ValidationException::withMessages(['akses' => 'Kode sementara untuk ruangan ini sedang aktif oleh pengguna lain.']);
            }

            $grant = AccessGrant::create([
                'room_id' => $lockedRoom->id,
                'reservation_id' => null,
                'user_id' => $user->id,
                'type' => 'temporary',
                'starts_at' => $now,
                'ends_at' => $endsAt,
                'totp_secret_encrypted' => TOTP::generate()->getSecret(),
                'status' => 'active',
            ]);

            AccessLog::create([
                'room_id' => $lockedRoom->id,
                'device_id' => $lockedRoom->activePairing?->device_id,
                'actor_id' => $user->id,
                'event_type' => 'temp_grant',
                'decision' => 'granted',
                'reason' => 'Kode sementara diterbitkan hingga '.LocalTime::time($endsAt).' WIB.',
                'occurred_at' => $now,
            ]);

            return $grant;
        });
    }

    /**
     * Authoritative decision for an incoming MQTT access/request message.
     * Enforces [start, end) boundaries, revocations, pairing, retry deduplication,
     * rate limiting and atomic single-use TOTP period consumption.
     *
     * @param  array<string, mixed>  $payload
     * @return array{request_id: string, decision: string, reason: string, command?: array<string, mixed>}
     */
    public function evaluateKeypadRequest(Device $device, array $payload, ?CarbonInterface $moment = null): array
    {
        $now = ($moment ? CarbonImmutable::instance($moment) : CarbonImmutable::now('UTC'))->utc();
        $requestId = (string) ($payload['request_id'] ?? '');
        $type = (string) ($payload['type'] ?? '');
        if ($type === '*' || $type === 'star') {
            $type = 'enter';
        }

        if ($requestId === '' || ! in_array($type, ['enter', 'code'], true)) {
            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Permintaan tidak valid.'];
        }

        $pairing = $device->activePairing()->with('room.category')->first();
        if (! $device->is_active || ! $pairing || ! $pairing->room) {
            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Perangkat belum dipasangkan.'];
        }

        $room = $pairing->room;

        // Deduplicate device retries by (device_id, request_id).
        $existingLog = AccessLog::query()
            ->where('device_id', $device->id)
            ->where('request_id', $requestId)
            ->whereIn('event_type', ['enter_request', 'code_request', 'finish_request'])
            ->first();

        if ($existingLog) {
            return [
                'request_id' => $requestId,
                'decision' => $existingLog->decision === 'allowed' ? 'duplicate' : 'deny',
                'reason' => $existingLog->decision === 'allowed'
                    ? 'Permintaan sudah diproses sebelumnya.'
                    : ($existingLog->reason ?? 'Permintaan ditolak.'),
            ];
        }

        if ($room->status !== 'active') {
            $this->logAccess($room, null, $device, null, $type.'_request', 'denied', 'Ruangan tidak aktif.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Ruangan tidak aktif.'];
        }

        $rateKey = 'keypad-fail:'.$device->id;
        if ($type === 'code' && RateLimiter::tooManyAttempts($rateKey, self::MAX_FAILED_CODE_ATTEMPTS)) {
            $this->logAccess($room, null, $device, null, 'code_request', 'denied', 'Terlalu banyak percobaan gagal.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Terlalu banyak percobaan gagal. Coba lagi nanti.'];
        }

        $digits = isset($payload['digits']) && is_string($payload['digits']) ? trim($payload['digits']) : '';

        if ($type === 'enter' || $digits === self::FINISH_CODE) {
            return DB::transaction(fn (): array => $this->evaluateReservationAction($room, $device, $requestId, $now, $type === 'code'));
        }

        return $this->evaluateCode($room, $device, $requestId, $digits, $rateKey, $now);
    }

    /**
     * @return array{request_id: string, decision: string, reason: string}
     */
    private function evaluateReservationAction(Room $room, Device $device, string $requestId, CarbonImmutable $now, bool $finish): array
    {
        $event = $finish ? 'finish_request' : 'enter_request';
        $reservation = Reservation::query()
            ->where('room_id', $room->id)
            ->with('owner')
            ->ongoing($now)
            ->lockForUpdate()
            ->first();

        if (! $reservation) {
            $this->logAccess($room, null, $device, null, $event, 'denied', 'Tidak ada jadwal aktif.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Tidak ada reservasi aktif saat ini.'];
        }

        $grant = AccessGrant::query()
            ->where('reservation_id', $reservation->id)
            ->where('room_id', $room->id)
            ->where('user_id', $reservation->owner_id)
            ->where('type', 'reservation')
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->first();

        $owner = $reservation->owner;
        if (! $grant || ! $owner || ! $owner->is_active || ! $owner->hasActiveCategoryAccess($room->category_id)) {
            $this->logAccess($room, $reservation, $device, null, $event, 'denied', 'Hak akses tidak lagi valid.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Hak akses tidak valid.'];
        }

        if ($reservation->access_mode !== 'enter' && ! ($reservation->access_mode === 'code' && $this->hasVerifiedCode($grant, $device, $now))) {
            $this->logAccess($room, $reservation, $device, null, $event, 'denied', 'Jadwal aktif memerlukan kode akses.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Gunakan kode akses pada keypad.'];
        }

        if ($finish) {
            $this->finishReservation($reservation, $now, null);
            $this->logAccess($room, $reservation, $device, null, $event, 'allowed', 'Reservasi diakhiri melalui keypad.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'finished', 'reason' => 'Reservasi selesai. Akses pintu berakhir.'];
        }

        // An Enter event alone does not establish the identity of the person at the keypad.
        $this->logAccess($room, $reservation, $device, null, 'enter_request', 'allowed', 'Akses Enter diterima pada slot aktif.', $requestId, $now);

        return ['request_id' => $requestId, 'decision' => 'allow', 'reason' => 'Akses diterima.'];
    }

    /** Called inside a transaction with the ongoing reservation locked. */
    public function finishReservation(Reservation $reservation, CarbonInterface $now, ?User $owner): void
    {
        $reservation->update(['status' => 'completed', 'ends_at' => $now]);
        $reason = $owner ? 'Reservasi diakhiri oleh penyewa.' : 'Reservasi diakhiri melalui keypad.';
        $this->invalidateReservationAccess($reservation, $reason, 'expired', $owner);
        $this->logger->record($owner, $owner ? 'reservation.finished_by_owner' : 'reservation.finished_by_keypad', $reservation->reference.' · '.$reservation->room->name, $reservation);
    }

    private function hasVerifiedCode(AccessGrant $grant, Device $device, CarbonImmutable $now): bool
    {
        return $grant->type === 'reservation' && $grant->consumedPeriods()
            ->where('device_id', $device->device_id)
            ->whereBetween('consumed_at', [$grant->starts_at, $now])
            ->exists();
    }

    /**
     * @return array{request_id: string, decision: string, reason: string}
     */
    private function evaluateCode(
        Room $room,
        Device $device,
        string $requestId,
        string $digits,
        string $rateKey,
        CarbonImmutable $now,
    ): array {
        if (preg_match('/^\d{'.self::TOTP_DIGITS.'}$/', $digits) !== 1) {
            RateLimiter::hit($rateKey, self::LOCKOUT_SECONDS);
            $this->logAccess($room, null, $device, null, 'code_request', 'denied', 'Format kode tidak valid.', $requestId, $now);

            return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Kode tidak valid.'];
        }

        $period = intdiv($now->getTimestamp(), self::TOTP_PERIOD_SECONDS);
        $grants = AccessGrant::query()
            ->where('room_id', $room->id)
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->with(['user', 'reservation'])
            ->get();

        foreach ($grants as $grant) {
            $user = $grant->user;
            if (! $user || ! $user->is_active || ! $user->hasActiveCategoryAccess($room->category_id)) {
                continue;
            }
            if ($grant->reservation && $grant->reservation->status !== 'confirmed') {
                continue;
            }

            $expected = str_pad($this->makeTotp($grant->totp_secret_encrypted)->at($now->getTimestamp()), self::TOTP_DIGITS, '0', STR_PAD_LEFT);
            if (! hash_equals($expected, $digits)) {
                continue;
            }

            try {
                DB::transaction(function () use ($grant, $device, $requestId, $period, $now, $room, $user): void {
                    ConsumedCodePeriod::create([
                        'access_grant_id' => $grant->id,
                        'device_id' => $device->device_id,
                        'request_id' => $requestId,
                        'period' => $period,
                        'consumed_at' => $now,
                    ]);

                    $this->logAccess(
                        $room,
                        $grant->reservation,
                        $device,
                        $user,
                        'code_request',
                        'allowed',
                        $grant->type === 'temporary' ? 'Kode sementara terverifikasi.' : 'Kode akses reservasi terverifikasi.',
                        $requestId,
                        $now,
                    );
                });
            } catch (QueryException) {
                $this->logAccess($room, $grant->reservation, $device, null, 'code_request', 'denied', 'Kode terpakai pada periode ini.', $requestId, $now);

                return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Kode Terpakai. Tunggu kode berikutnya.'];
            }

            RateLimiter::clear($rateKey);

            return ['request_id' => $requestId, 'decision' => 'allow', 'reason' => 'Kode valid. Silakan masuk.'];
        }

        RateLimiter::hit($rateKey, self::LOCKOUT_SECONDS);
        $this->logAccess($room, null, $device, null, 'code_request', 'denied', 'Kode tidak cocok atau sudah kedaluwarsa.', $requestId, $now);

        return ['request_id' => $requestId, 'decision' => 'deny', 'reason' => 'Kode tidak valid atau kedaluwarsa.'];
    }

    /**
     * Revokes active reservation grants and pending commands when a category grant is revoked.
     * Preserves booking history so managers can review affected upcoming/ongoing bookings.
     */
    public function revokeCategoryGrantsForUser(User $user, int $categoryId, string $reason, ?User $actor = null): int
    {
        $roomIds = Room::query()->where('category_id', $categoryId)->pluck('id')->all();
        if ($roomIds === []) {
            return 0;
        }

        $now = CarbonImmutable::now('UTC');
        $grantIds = AccessGrant::query()
            ->where('user_id', $user->id)
            ->whereIn('room_id', $roomIds)
            ->where('status', 'active')
            ->where('ends_at', '>', $now)
            ->pluck('id')
            ->all();

        if ($grantIds === []) {
            return 0;
        }

        AccessGrant::query()->whereKey($grantIds)->update(['status' => 'revoked']);
        AccessCommand::query()
            ->whereIn('access_grant_id', $grantIds)
            ->whereIn('status', AccessCommand::PENDING_STATUSES)
            ->update(['status' => 'invalidated', 'reason' => $reason]);

        foreach (array_unique($roomIds) as $roomId) {
            AccessLog::create([
                'room_id' => $roomId,
                'actor_id' => $actor?->id,
                'event_type' => 'access_revoked',
                'decision' => 'invalidated',
                'reason' => $reason,
                'occurred_at' => $now,
            ]);
        }

        return count($grantIds);
    }

    public function invalidateReservationAccess(Reservation $reservation, string $reason, string $status = 'cancelled', ?User $actor = null): void
    {
        $grantIds = AccessGrant::query()
            ->where('reservation_id', $reservation->id)
            ->where('status', 'active')
            ->pluck('id')
            ->all();

        if ($grantIds !== []) {
            AccessGrant::query()->whereKey($grantIds)->update(['status' => $status]);
            AccessCommand::query()
                ->whereIn('access_grant_id', $grantIds)
                ->whereIn('status', AccessCommand::PENDING_STATUSES)
                ->update(['status' => 'invalidated', 'reason' => $reason]);
        }

        AccessLog::create([
            'room_id' => $reservation->room_id,
            'reservation_id' => $reservation->id,
            'actor_id' => $actor?->id,
            'event_type' => 'access_revoked',
            'decision' => 'invalidated',
            'reason' => $reason,
            'occurred_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    public function currentOpeningEndUtc(Room $room, CarbonImmutable $nowUtc): ?CarbonImmutable
    {
        $localNow = $nowUtc->setTimezone(LocalTime::TIMEZONE);
        $exception = $room->scheduleExceptions->first(
            fn ($item): bool => $item->date->toDateString() === $localNow->toDateString(),
        );

        if ($exception?->is_closed) {
            return null;
        }

        if ($exception && $exception->starts_at && $exception->ends_at) {
            $opensAt = $localNow->setTimeFromTimeString((string) $exception->starts_at);
            $closesAt = $localNow->setTimeFromTimeString((string) $exception->ends_at);

            return $localNow->gte($opensAt) && $localNow->lt($closesAt) ? $closesAt->utc() : null;
        }

        $hours = $room->operatingHours->where('day_of_week', $localNow->dayOfWeek);
        foreach ($hours as $hour) {
            $opensAt = $localNow->setTimeFromTimeString((string) $hour->starts_at);
            $closesAt = $localNow->setTimeFromTimeString((string) $hour->ends_at);
            if ($localNow->gte($opensAt) && $localNow->lt($closesAt)) {
                return $closesAt->utc();
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function deniedState(string $state, string $label, string $message, CarbonImmutable $now): array
    {
        return [
            'state' => $state,
            'label' => $label,
            'message' => $message,
            'can_show_code' => false,
            'code' => null,
            'mode' => null,
            'server_time' => $now->toIso8601String(),
            'seconds_remaining' => 0,
            'grant_seconds_remaining' => 0,
            'period' => null,
            'device_connected' => false,
            'device_label' => null,
            'show_code_option' => false,
        ];
    }

    private function makeTotp(string $secret): TOTP
    {
        $totp = TOTP::createFromSecret($secret);
        $totp->setDigits(self::TOTP_DIGITS);
        $totp->setPeriod(self::TOTP_PERIOD_SECONDS);

        return $totp;
    }

    private function logAccess(
        Room $room,
        ?Reservation $reservation,
        ?Device $device,
        ?User $actor,
        string $eventType,
        string $decision,
        string $reason,
        ?string $requestId,
        CarbonImmutable $occurredAt,
    ): void {
        AccessLog::create([
            'room_id' => $room->id,
            'reservation_id' => $reservation?->id,
            'device_id' => $device?->id,
            'actor_id' => $actor?->id,
            'event_type' => $eventType,
            'decision' => $decision,
            'reason' => $reason,
            'request_id' => $requestId,
            'occurred_at' => $occurredAt,
        ]);
    }
}
