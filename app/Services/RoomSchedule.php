<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Splits each room's local day into the segments shown on the timeline and agenda.
 * All positions are minutes after local midnight, using half-open intervals.
 */
class RoomSchedule
{
    private const MIN_SLOT_MINUTES = 15;

    private const START_STEP_MINUTES = 30;

    /**
     * @param  array<int, int>|null  $allowedRoomIds
     * @param  array<int, int>|null  $allowedCategoryIds
     * @return array{schedule: array<string, mixed>|null, filters: array{date: CarbonImmutable, category: int|null, location: string|null, capacity?: int|null}, categories: Collection<int, Category>, locations: Collection<int, string>}
     */
    public function viewData(
        Request $request,
        ?User $viewer = null,
        string $mode = 'admin',
        ?array $allowedRoomIds = null,
        ?array $allowedCategoryIds = null,
    ): array {
        $filters = [
            'date' => LocalTime::parseDate($request->query('tanggal')),
            'category' => $request->integer('kategori') ?: null,
            'location' => $request->string('lokasi')->toString() ?: null,
            'capacity' => $request->integer('kapasitas') ?: null,
        ];

        $categoriesQuery = Category::query()->orderBy('name');
        $roomsMetaQuery = Room::query()->orderBy('building');

        if ($allowedCategoryIds !== null) {
            $categoriesQuery->whereIn('id', $allowedCategoryIds);
        }
        if ($allowedRoomIds !== null) {
            $roomsMetaQuery->whereIn('id', $allowedRoomIds);
            if ($allowedCategoryIds === null) {
                $categoriesQuery->whereIn('id', Room::query()->whereIn('id', $allowedRoomIds)->select('category_id'));
            }
        }
        if ($mode === 'tenant') {
            $categoriesQuery->where('is_active', true);
            $roomsMetaQuery->where('status', 'active');
        }

        return [
            'schedule' => rescue(fn (): array => $this->forDate(
                $filters['date'],
                $filters['category'],
                $filters['location'],
                $filters['capacity'],
                $viewer,
                $mode,
                $allowedRoomIds,
                $allowedCategoryIds,
            )),
            'filters' => $filters,
            'categories' => $categoriesQuery->get(['id', 'name']),
            'locations' => $roomsMetaQuery->get(['building', 'location'])
                ->map(fn (Room $room): ?string => $room->building ?: $room->location)
                ->filter()->unique()->values(),
            'scheduleMode' => $mode,
        ];
    }

    /**
     * @param  array<int, int>|null  $allowedRoomIds
     * @param  array<int, int>|null  $allowedCategoryIds
     * @return array{date: CarbonImmutable, rows: Collection<int, array<string, mixed>>, window: array{0: int, 1: int}, nowMinute: int|null}
     */
    public function forDate(
        CarbonImmutable $date,
        ?int $categoryId = null,
        ?string $location = null,
        ?int $capacity = null,
        ?User $viewer = null,
        string $mode = 'admin',
        ?array $allowedRoomIds = null,
        ?array $allowedCategoryIds = null,
    ): array {
        $date = $date->setTimezone(LocalTime::TIMEZONE)->startOfDay();
        $now = LocalTime::now();

        $rooms = $this->roomsQuery($date, $allowedRoomIds, $allowedCategoryIds, $mode)
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($location, fn ($query) => $query->where(function ($query) use ($location): void {
                $query->where('building', $location)
                    ->orWhere(fn ($query) => $query->whereNull('building')->where('location', $location));
            }))
            ->when($capacity, fn ($query) => $query->where('capacity', '>=', $capacity))
            ->orderBy('name')
            ->get();

        $rows = $rooms->map(fn (Room $room): array => $this->row($room, $date, $now, $viewer, $mode));

        return [
            'date' => $date,
            'rows' => $rows,
            'window' => $this->window($rows),
            'nowMinute' => $date->isSameDay($now) ? $now->hour * 60 + $now->minute : null,
        ];
    }

    /**
     * Start times (H:i) where a booking of the given length fits in free, bookable time.
     *
     * @return array<int, string>
     */
    public function startTimes(Room $room, CarbonImmutable $date, int $duration): array
    {
        $date = $date->setTimezone(LocalTime::TIMEZONE)->startOfDay();
        $room = $this->roomsQuery($date)->findOrFail($room->id);

        $intervals = [];
        foreach ($this->row($room, $date, LocalTime::now())['segments'] as $segment) {
            if ($segment['type'] !== 'available') {
                continue;
            }

            $last = array_key_last($intervals);
            if ($last !== null && $intervals[$last][1] === $segment['start'] && $intervals[$last][2] === $segment['opening']) {
                $intervals[$last][1] = $segment['end'];
            } else {
                $intervals[] = [$segment['start'], $segment['end'], $segment['opening']];
            }
        }

        $starts = [];
        foreach ($intervals as [$from, $to]) {
            for ($start = $from; $start + $duration <= $to; $start = intdiv($start, self::START_STEP_MINUTES) * self::START_STEP_MINUTES + self::START_STEP_MINUTES) {
                $starts[] = self::clock($start);
            }
        }

        return $starts;
    }

    /**
     * The start times closest to the requested one, in chronological order.
     *
     * @return array<int, string>
     */
    public function nearbyStartTimes(Room $room, CarbonImmutable $date, int $duration, string $requested, int $limit = 4): array
    {
        $target = self::minutes($requested);

        return collect($this->startTimes($room, $date, $duration))
            ->sortBy(fn (string $start): int => abs(self::minutes($start) - $target))
            ->take($limit)
            ->sort()
            ->values()
            ->all();
    }

    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    /**
     * @param  array<int, int>|null  $allowedRoomIds
     * @param  array<int, int>|null  $allowedCategoryIds
     */
    private function roomsQuery(
        CarbonImmutable $date,
        ?array $allowedRoomIds = null,
        ?array $allowedCategoryIds = null,
        string $mode = 'admin',
    ): Builder {
        [$dayStart, $dayEnd] = LocalTime::dayBounds($date);

        return Room::query()
            ->when($allowedRoomIds !== null, fn (Builder $query) => $query->whereIn('id', $allowedRoomIds))
            ->when($allowedCategoryIds !== null, fn (Builder $query) => $query->whereIn('category_id', $allowedCategoryIds))
            ->when($mode === 'tenant', fn (Builder $query) => $query->where('status', 'active'))
            ->with([
                'category:id,name',
                'operatingHours' => fn ($query) => $query->where('day_of_week', $date->dayOfWeek)->orderBy('starts_at'),
                'scheduleExceptions' => fn ($query) => $query->whereDate('date', $date->toDateString()),
                'reservations' => fn ($query) => $query->notCancelled()->overlapping($dayStart, $dayEnd)
                    ->when($mode !== 'tenant', fn ($q) => $q->with('owner:id,name'))
                    ->orderBy('starts_at'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Room $room, CarbonImmutable $date, CarbonImmutable $now, ?User $viewer = null, string $mode = 'admin'): array
    {
        /** @var ScheduleException|null $exception */
        $exception = $room->scheduleExceptions->first();
        $closure = match (true) {
            (bool) $exception?->is_closed => 'Ditutup: '.$exception->reason,
            $room->status === 'maintenance' => 'Ruangan dalam pemeliharaan',
            $room->status !== 'active' => 'Ruangan tidak aktif',
            default => null,
        };
        $opening = $this->openingIntervals($room, $exception?->is_closed ? null : $exception);

        $bookings = $room->reservations
            ->map(fn (Reservation $reservation): array => $this->bookingSegment($reservation, $room, $date, $now, $viewer, $mode))
            ->values()
            ->all();
        $busy = array_map(fn (array $booking): array => [$booking['start'], $booking['end']], $bookings);

        $segments = $bookings;

        foreach ($this->subtract([[0, 1440]], [...$opening, ...$busy]) as [$from, $to]) {
            $segments[] = $this->segment('outside', $from, $to, 'Di Luar Jam Operasional', 'Di luar jam operasional ruangan');
        }

        foreach ($opening as $index => $interval) {
            foreach ($this->subtract([$interval], $busy) as [$from, $to]) {
                if ($closure !== null) {
                    $segments[] = $this->segment('maintenance', $from, $to, 'Pemeliharaan', $closure);

                    continue;
                }

                array_push($segments, ...$this->freeSegments($room, $date, $now, $from, $to, $index, $mode));
            }
        }

        usort($segments, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        return [
            'room' => $room,
            'opening' => $opening,
            'closure' => $closure,
            'segments' => $segments,
        ];
    }

    /**
     * @return array<int, array{0: int, 1: int}>
     */
    private function openingIntervals(Room $room, ?ScheduleException $exception): array
    {
        if ($exception?->starts_at && $exception->ends_at) {
            return [[self::minutes($exception->starts_at), self::minutes($exception->ends_at)]];
        }

        return $room->operatingHours
            ->map(fn ($hour): array => [self::minutes($hour->starts_at), self::minutes($hour->ends_at)])
            ->values()
            ->all();
    }

    /**
     * Hour-aligned free slots, marked unavailable where booking rules forbid them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function freeSegments(
        Room $room,
        CarbonImmutable $date,
        CarbonImmutable $now,
        int $from,
        int $to,
        int $opening,
        string $mode = 'admin',
    ): array {
        $notice = max($room->minimum_notice_minutes, $room->cutoff_minutes);
        $earliest = (int) ceil($date->diffInSeconds($now->addMinutes($notice), false) / 900) * 15;
        $latest = (int) floor($date->diffInMinutes($now->addDays($room->booking_window_days), false));
        $nowMinute = (int) floor($date->diffInMinutes($now, false));

        $create = fn (int $start, int $end): string => match ($mode) {
            'manager' => route('manager.rooms.schedule', [
                'room' => $room->id,
                'tanggal' => $date->toDateString(),
            ], false),
            'tenant' => route('reservations.create', [
                'room' => $room->id,
                'tanggal' => $date->toDateString(),
                'mulai' => self::clock($start),
                'durasi' => min(60, $end - $start, $room->max_duration_minutes),
            ], false),
            default => route('admin.reservations.create', [
                'ruang' => $room->id,
                'tanggal' => $date->toDateString(),
                'mulai' => self::clock($start),
                'durasi' => min(60, $end - $start, $room->max_duration_minutes),
            ], false),
        };

        $segments = [];
        $add = function (array $segment) use (&$segments): void {
            $last = array_key_last($segments);

            // Merge consecutive blocked slots that share a reason.
            if ($last !== null && $segment['type'] !== 'available'
                && $segments[$last]['type'] === $segment['type']
                && $segments[$last]['reason'] === $segment['reason']
                && $segments[$last]['end'] === $segment['start']) {
                $segments[$last]['end'] = $segment['end'];

                return;
            }

            $segments[] = $segment;
        };

        for ($cursor = $from; $cursor < $to; $cursor = $next) {
            $next = min($to, intdiv($cursor, 60) * 60 + 60);
            $start = $cursor;

            if ($start < $earliest) {
                $blockedUntil = min($next, $earliest);
                $add($blockedUntil <= $nowMinute
                    ? $this->segment('past', $start, $blockedUntil, 'Sudah Lewat', 'Waktu sudah lewat')
                    : $this->segment('unavailable', $start, $blockedUntil, 'Tidak Tersedia', 'Terlalu dekat dengan waktu mulai (perlu pemesanan lebih awal)'));
                $start = $blockedUntil;
            }

            if ($start >= $next) {
                continue;
            }

            if ($start > $latest) {
                $add($this->segment('unavailable', $start, $next, 'Tidak Tersedia', 'Di luar jendela pemesanan '.$room->booking_window_days.' hari'));
            } elseif ($next - $start < self::MIN_SLOT_MINUTES) {
                $add($this->segment('unavailable', $start, $next, 'Tidak Tersedia', 'Sisa waktu kurang dari '.self::MIN_SLOT_MINUTES.' menit'));
            } else {
                $add($this->segment('available', $start, $next, 'Tersedia', null, [
                    'url' => $create($start, $next),
                    'opening' => $opening,
                ]));
            }
        }

        return $segments;
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingSegment(
        Reservation $reservation,
        Room $room,
        CarbonImmutable $date,
        CarbonImmutable $now,
        ?User $viewer = null,
        string $mode = 'admin',
    ): array {
        $reservation->setRelation('room', $room);
        $ongoing = $reservation->status === 'confirmed'
            && $reservation->starts_at->lte($now)
            && $reservation->ends_at->gt($now);

        $start = (int) max(0, $date->diffInMinutes($reservation->starts_at, false));
        $end = (int) min(1440, $date->diffInMinutes($reservation->ends_at, false));

        // Privacy rule: in tenant mode, never expose another user's name, reference or reservation details.
        if ($mode === 'tenant' && (! $viewer || (int) $reservation->owner_id !== (int) $viewer->id)) {
            return $this->segment('unavailable', $start, $end, 'Dipesan', 'Slot sudah dipesan');
        }

        return $this->segment(
            $ongoing ? 'ongoing' : 'booked',
            $start,
            $end,
            $ongoing ? 'Berlangsung' : 'Dipesan',
            null,
            ['reservation' => $reservation],
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function segment(string $type, int $start, int $end, string $label, ?string $reason, array $extra = []): array
    {
        return ['type' => $type, 'start' => $start, 'end' => $end, 'label' => $label, 'reason' => $reason, ...$extra];
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $intervals
     * @param  array<int, array{0: int, 1: int}>  $holes
     * @return array<int, array{0: int, 1: int}>
     */
    private function subtract(array $intervals, array $holes): array
    {
        usort($holes, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $result = [];

        foreach ($intervals as [$from, $to]) {
            $cursor = $from;

            foreach ($holes as [$holeFrom, $holeTo]) {
                if ($holeTo <= $cursor || $holeFrom >= $to) {
                    continue;
                }

                if ($holeFrom > $cursor) {
                    $result[] = [$cursor, $holeFrom];
                }

                $cursor = max($cursor, $holeTo);
            }

            if ($cursor < $to) {
                $result[] = [$cursor, $to];
            }
        }

        return $result;
    }

    /**
     * Whole hours covering every operating interval and booking, at least four hours wide.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{0: int, 1: int}
     */
    private function window(Collection $rows): array
    {
        $points = $rows->flatMap(fn (array $row): array => [
            ...$row['opening'],
            ...collect($row['segments'])
                ->whereIn('type', ['booked', 'ongoing'])
                ->map(fn (array $segment): array => [$segment['start'], $segment['end']])
                ->values()
                ->all(),
        ]);

        $start = $points->isEmpty() ? 7 * 60 : intdiv($points->min(fn (array $point): int => $point[0]), 60) * 60;
        $end = $points->isEmpty() ? 18 * 60 : (int) ceil($points->max(fn (array $point): int => $point[1]) / 60) * 60;
        $end = min(1440, max($end, $start + 240));

        return [min($start, $end - 240), $end];
    }
}
