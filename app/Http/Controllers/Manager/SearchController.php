<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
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

        $manager = $request->user();
        $roomIds = $manager->managedRooms()->pluck('rooms.id')->all();
        $term = '%'.addcslashes($query, '%_\\').'%';
        $match = fn (string ...$columns): \Closure => fn (Builder $builder) => $builder->where(function (Builder $builder) use ($columns, $term): void {
            foreach ($columns as $column) {
                $builder->orWhereLike($column, $term);
            }
        });

        $groups = [
            'Ruangan' => $roomIds === [] ? collect() : Room::query()->whereIn('id', $roomIds)->tap($match('name', 'code'))->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn (Room $room): array => [
                    'key' => 'search-room-'.$room->id,
                    'label' => $room->name,
                    'detail' => $room->code.' · '.($room->building ?: $room->location ?: 'Tanpa lokasi'),
                    'url' => route('manager.rooms.edit', $room),
                ]),
            'Reservasi' => $roomIds === [] ? collect() : Reservation::query()->whereIn('room_id', $roomIds)->tap($match('reference'))->with(['room:id,name', 'owner:id,name'])->latest('starts_at')->limit(self::LIMIT)->get()
                ->map(fn (Reservation $reservation): array => [
                    'key' => 'search-reservation-'.$reservation->id,
                    'label' => $reservation->reference,
                    'detail' => $reservation->room->name.' · '.$reservation->owner->name.' · '.LocalTime::shortDate($reservation->starts_at),
                    'url' => route('manager.reservations.show', $reservation),
                ]),
            'Penyewa' => User::query()->where('role', 'Penyewa')->where('is_active', true)->tap($match('name', 'email'))->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn (User $user): array => [
                    'key' => 'search-tenant-'.$user->id,
                    'label' => $user->name,
                    'detail' => $user->email.' · atur hak akses',
                    'url' => route('manager.grants.edit', $user),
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
