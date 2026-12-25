<?php

namespace App\Services;

use App\Models\AccessCommand;
use App\Models\AccessGrant;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AccountLifecycle
{
    public function __construct(private ReservationSchedulePublisher $schedulePublisher) {}

    /**
     * Current and future bookings owned by the account.
     *
     * @return Collection<int, Reservation>
     */
    public function affectedReservations(User $user): Collection
    {
        return $user->reservations()
            ->with('room:id,name')
            ->where('status', 'confirmed')
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Rooms left without any other active Pengelola if this one stops managing them.
     *
     * @param  array<int, int>|null  $roomIds  Limit to these rooms; defaults to all the manager's rooms.
     * @return Collection<int, Room>
     */
    public function orphanedRooms(User $manager, ?array $roomIds = null): Collection
    {
        return Room::query()
            ->whereIn('id', $roomIds ?? $manager->managedRooms()->pluck('rooms.id')->all())
            ->whereDoesntHave('managers', fn ($query) => $query
                ->where('users.id', '!=', $manager->id)
                ->where('users.is_active', true))
            ->orderBy('name')
            ->get();
    }

    /**
     * Cancels future bookings and revokes remaining access. Bookings already in
     * progress keep their record, matching the cancellation policy, but lose access.
     *
     * @return array{cancelled: int, revoked: int}
     */
    public function deactivate(User $admin, User $user): array
    {
        return DB::transaction(function () use ($admin, $user): array {
            $user->forceFill(['is_active' => false, 'remember_token' => Str::random(60)])->save();

            $future = $user->reservations()
                ->where('status', 'confirmed')
                ->where('starts_at', '>', now())
                ->pluck('id');

            $roomIds = Reservation::query()->whereIn('id', $future)->distinct()->pluck('room_id')->all();
            Reservation::query()->whereIn('id', $future)->update([
                'status' => 'cancelled',
                'cancellation_reason' => 'Akun dinonaktifkan oleh Admin',
                'cancelled_by' => $admin->id,
                'cancelled_at' => now('UTC'),
            ]);
            AccessGrant::query()->whereIn('reservation_id', $future)->update(['status' => 'cancelled']);
            $this->schedulePublisher->afterCommit($roomIds);

            $grantIds = AccessGrant::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->where('ends_at', '>', now())
                ->pluck('id');
            AccessGrant::query()->whereIn('id', $grantIds)->update(['status' => 'revoked']);
            AccessCommand::query()
                ->whereIn('access_grant_id', $grantIds)
                ->whereIn('status', AccessCommand::PENDING_STATUSES)
                ->update(['status' => 'invalidated', 'reason' => 'Akun dinonaktifkan']);

            Password::deleteToken($user);
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            return ['cancelled' => $future->count(), 'revoked' => $grantIds->count()];
        });
    }
}
