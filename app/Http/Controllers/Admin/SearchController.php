<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $query = mb_substr(trim((string) $request->query('q')), 0, 100);
        if (mb_strlen($query) < 2) {
            return response()->json(['groups' => []]);
        }

        $term = '%'.addcslashes($query, '%_\\').'%';
        $match = fn (string ...$columns): \Closure => fn (Builder $builder) => $builder->where(function (Builder $builder) use ($columns, $term): void {
            foreach ($columns as $column) {
                $builder->orWhereLike($column, $term);
            }
        });

        $groups = [
            'Pengguna' => User::query()->tap($match('name', 'email'))->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn (User $user): array => [
                    'key' => 'search-user-'.$user->id,
                    'label' => $user->name,
                    'detail' => $user->role.' · '.$user->email.($user->is_active ? '' : ' · Nonaktif'),
                    'url' => $user->role === 'Admin'
                        ? route('admin.users.index', ['q' => $user->email])
                        : route('admin.users.edit', $user),
                ]),
            'Ruangan' => Room::query()->tap($match('name', 'code'))->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn (Room $room): array => [
                    'key' => 'search-room-'.$room->id,
                    'label' => $room->name,
                    'detail' => $room->code.' · lihat reservasi',
                    'url' => route('admin.reservations.index', ['ruang' => $room->id]),
                ]),
            'Reservasi' => Reservation::query()->tap($match('reference'))->with(['room:id,name', 'owner:id,name'])->latest('starts_at')->limit(self::LIMIT)->get()
                ->map(fn (Reservation $reservation): array => [
                    'key' => 'search-reservation-'.$reservation->id,
                    'label' => $reservation->reference,
                    'detail' => $reservation->room->name.' · '.$reservation->owner->name.' · '.LocalTime::shortDate($reservation->starts_at),
                    'url' => route('admin.reservations.show', $reservation),
                ]),
            'Perangkat' => Device::query()->tap($match('device_id', 'name'))->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn (Device $device): array => [
                    'key' => 'search-device-'.$device->id,
                    'label' => $device->device_id,
                    'detail' => $device->name.' · '.$device->connectivityLabel(),
                    'url' => route('admin.devices.show', $device),
                ]),
        ];

        return response()->json([
            'groups' => collect($groups)
                ->filter(fn ($items): bool => $items->isNotEmpty())
                ->map(fn ($items, string $title): array => ['title' => $title, 'items' => $items->values()])
                ->values(),
        ]);
    }
}
