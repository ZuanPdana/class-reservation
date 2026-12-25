<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\SlotConflictException;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\LocalTime;
use App\Services\RoomReservationService;
use App\Services\RoomSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public const STATUS_FILTERS = [
        'aktif' => 'Tidak dibatalkan',
        'akan-datang' => 'Dikonfirmasi (akan datang)',
        'berlangsung' => 'Berlangsung',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];

    private const CONFLICT_MESSAGE = 'Jadwal ini baru saja dipesan. Silakan pilih waktu lain.';

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $reservations = $this->filteredQuery($filters)
            ->with(['room:id,name,code', 'owner:id,name', 'initiator:id,name'])
            ->when(
                $filters['waktu'] !== null,
                fn (Builder $query) => $query->orderBy('starts_at'),
                fn (Builder $query) => $query->orderByDesc('starts_at'),
            )
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.reservations.index', [
            'reservations' => $reservations,
            'filters' => $filters,
            'rooms' => Room::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'tenants' => User::query()->where('role', 'Penyewa')->orderBy('name')->get(['id', 'name']),
            'creators' => User::query()->whereIn('id', Reservation::query()->whereNotNull('initiated_by')->select('initiated_by'))->orderBy('name')->get(['id', 'name']),
            'statusFilters' => self::STATUS_FILTERS,
        ]);
    }

    public function show(Request $request, Reservation $reservation): View
    {
        $back = $request->string('kembali')->toString();
        $indexPath = route('admin.reservations.index', absolute: false);

        return view('admin.reservations.show', [
            'reservation' => $this->loadDetails($reservation),
            'backUrl' => Str::startsWith($back, $indexPath) ? $back : $indexPath,
        ]);
    }

    public function panel(Reservation $reservation): View
    {
        return view('admin.reservations.panel', ['reservation' => $this->loadDetails($reservation)]);
    }

    /** Step 1: choose an active Penyewa. */
    public function create(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $room = $request->integer('ruang') ? Room::query()->find($request->integer('ruang')) : null;

        return view('admin.reservations.create-tenant', [
            'tenants' => User::query()
                ->where('role', 'Penyewa')
                ->where('is_active', true)
                ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                        ->orWhereLike('email', '%'.addcslashes($search, '%_\\').'%');
                }))
                ->with(['categories' => fn ($query) => $query->wherePivotNull('revoked_at')])
                ->orderBy('name')
                ->paginate(10)
                ->withQueryString(),
            'search' => $search,
            'room' => $room,
            'prefill' => $request->only(['ruang', 'tanggal', 'mulai', 'durasi']),
        ]);
    }

    /** Step 2: choose an eligible room, date and slot. */
    public function slot(Request $request, RoomSchedule $schedule, RoomReservationService $service): View|RedirectResponse
    {
        $tenant = $this->activeTenant($request->integer('penyewa'));
        if (! $tenant) {
            return redirect()->route('admin.reservations.create', $request->only(['ruang', 'tanggal', 'mulai', 'durasi']))
                ->with('peringatan', 'Pilih Penyewa yang aktif terlebih dahulu.');
        }

        $rooms = Room::query()
            ->where('status', 'active')
            ->whereIn('category_id', $tenant->categories()->wherePivotNull('revoked_at')->select('categories.id'))
            ->orderBy('name')
            ->get();
        $requestedRoomId = $request->integer('ruang') ?: null;
        $room = $rooms->firstWhere('id', $requestedRoomId) ?? ($requestedRoomId ? null : $rooms->first());
        $date = LocalTime::parseDate($request->query('tanggal', old('tanggal')));
        $duration = $request->integer('durasi') ?: 60;
        $start = $request->string('mulai')->toString() ?: null;

        $startTimes = [];
        $reason = null;

        if ($room) {
            $duration = min(max($duration, 15), $room->max_duration_minutes);
            $startTimes = $schedule->startTimes($room, $date, $duration);

            if ($room->daily_booking_limit && $service->dailyCount($tenant, $room, $date) >= $room->daily_booking_limit) {
                $startTimes = [];
                $reason = 'Kuota reservasi harian Penyewa untuk ruangan ini sudah terpenuhi.';
            } elseif ($startTimes === []) {
                $reason = $this->noSlotReason($schedule, $room, $date);
            }
        }

        return view('admin.reservations.create-slot', [
            'tenant' => $tenant,
            'rooms' => $rooms,
            'room' => $room,
            'ineligibleRoom' => $requestedRoomId && ! $room ? Room::query()->with('category')->find($requestedRoomId) : null,
            'date' => $date,
            'duration' => $duration,
            'start' => $start,
            'startTimes' => $startTimes,
            'reason' => $reason,
        ]);
    }

    /** Step 3: summary before committing. */
    public function confirm(Request $request, RoomSchedule $schedule, RoomReservationService $service): View|RedirectResponse
    {
        $booking = $this->bookingInput($request);
        if ($booking instanceof RedirectResponse) {
            return $booking;
        }

        try {
            $service->assertBookable($booking['tenant'], $booking['room'], $booking['startsAt'], $booking['endsAt']);
        } catch (SlotConflictException) {
            return $this->conflict($booking, $schedule);
        } catch (ValidationException $exception) {
            return $this->backToSlot($booking)->withErrors($exception->errors());
        }

        return view('admin.reservations.create-confirm', $booking);
    }

    public function store(
        Request $request,
        RoomSchedule $schedule,
        RoomReservationService $service,
        ActivityLogger $logger,
    ): RedirectResponse {
        $booking = $this->bookingInput($request);
        if ($booking instanceof RedirectResponse) {
            return $booking;
        }

        try {
            $reservation = $service->createReservation(
                $booking['tenant'],
                $request->user(),
                $booking['room'],
                $booking['startsAt'],
                $booking['endsAt'],
            );
        } catch (SlotConflictException) {
            return $this->conflict($booking, $schedule);
        } catch (ValidationException $exception) {
            return $this->backToSlot($booking)->withErrors($exception->errors());
        }

        $logger->record(
            $request->user(),
            'reservation.assisted',
            $reservation->reference.' · '.$booking['room']->name.' · '.$booking['tenant']->name,
            $reservation,
            description: LocalTime::date($reservation->starts_at).', '.LocalTime::range($reservation->starts_at, $reservation->ends_at),
        );

        return redirect()->route('admin.reservations.show', $reservation)
            ->with('sukses', 'Reservasi '.$reservation->reference.' berhasil dibuat untuk '.$booking['tenant']->name.'.');
    }

    /**
     * @return array{waktu: string|null, dari: string|null, sampai: string|null, mulai_tanggal: string|null, ruang: int|null, kategori: int|null, penyewa: int|null, pembuat: string|null, status: string|null}
     */
    private function filters(Request $request): array
    {
        $date = function (string $key) use ($request): ?string {
            $value = $request->string($key)->toString();

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
        };
        $time = $request->string('waktu')->toString();
        $status = $request->string('status')->toString();
        $creator = $request->string('pembuat')->toString();

        return [
            'waktu' => in_array($time, ['hari-ini', 'berlangsung'], true) ? $time : null,
            'dari' => $date('dari'),
            'sampai' => $date('sampai'),
            'mulai_tanggal' => $date('mulai_tanggal'),
            'ruang' => $request->integer('ruang') ?: null,
            'kategori' => $request->integer('kategori') ?: null,
            'penyewa' => $request->integer('penyewa') ?: null,
            'pembuat' => $creator === 'mandiri' || ctype_digit($creator) ? $creator : null,
            'status' => array_key_exists($status, self::STATUS_FILTERS) ? $status : null,
        ];
    }

    /**
     * The dashboard tiles and chart link here, so these use the same scopes as their counts.
     *
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(array $filters): Builder
    {
        $query = Reservation::query();

        if ($filters['waktu'] === 'hari-ini') {
            $query->countable()->overlapping(...LocalTime::dayBounds(LocalTime::now()));
        } elseif ($filters['waktu'] === 'berlangsung') {
            $query->ongoing();
        }

        if ($filters['mulai_tanggal']) {
            [$start, $end] = LocalTime::dayBounds(LocalTime::parseDate($filters['mulai_tanggal']));
            $query->notCancelled()->where('starts_at', '>=', $start)->where('starts_at', '<', $end);
        }

        if ($filters['dari']) {
            $query->where('ends_at', '>', LocalTime::dayBounds(LocalTime::parseDate($filters['dari']))[0]);
        }

        if ($filters['sampai']) {
            $query->where('starts_at', '<', LocalTime::dayBounds(LocalTime::parseDate($filters['sampai']))[1]);
        }

        $query
            ->when($filters['ruang'], fn (Builder $query, int $room) => $query->where('room_id', $room))
            ->when($filters['kategori'], fn (Builder $query, int $category) => $query->whereHas('room', fn (Builder $room) => $room->where('category_id', $category)))
            ->when($filters['penyewa'], fn (Builder $query, int $tenant) => $query->where('owner_id', $tenant))
            ->when($filters['pembuat'], fn (Builder $query, string $creator) => $creator === 'mandiri'
                ? $query->whereNull('initiated_by')
                : $query->where('initiated_by', (int) $creator));

        match ($filters['status']) {
            'aktif' => $query->notCancelled(),
            'akan-datang' => $query->where('status', 'confirmed')->where('starts_at', '>', now()),
            'berlangsung' => $query->ongoing(),
            'selesai' => $query->where(fn (Builder $query) => $query->where('status', 'completed')
                ->orWhere(fn (Builder $query) => $query->where('status', 'confirmed')->where('ends_at', '<=', now()))),
            'dibatalkan' => $query->where('status', 'cancelled'),
            default => null,
        };

        return $query;
    }

    private function loadDetails(Reservation $reservation): Reservation
    {
        return $reservation->load(['room.category', 'room.activePairing.device', 'owner', 'initiator']);
    }

    private function activeTenant(int $id): ?User
    {
        return User::query()->where('role', 'Penyewa')->where('is_active', true)->find($id);
    }

    /**
     * @return array{tenant: User, room: Room, date: CarbonImmutable, start: string, duration: int, startsAt: CarbonImmutable, endsAt: CarbonImmutable}|RedirectResponse
     */
    private function bookingInput(Request $request): array|RedirectResponse
    {
        $validator = validator($request->all(), [
            'penyewa' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'Penyewa')->where('is_active', true)],
            'ruang' => ['required', 'integer', Rule::exists('rooms', 'id')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'mulai' => ['required', 'date_format:H:i'],
            'durasi' => ['required', 'integer', 'min:15', 'max:1440'],
        ], [
            'penyewa.exists' => 'Pilih Penyewa yang aktif.',
            'mulai.required' => 'Pilih waktu mulai.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.reservations.slot', $request->only(['penyewa', 'ruang', 'tanggal', 'mulai', 'durasi']))
                ->withErrors($validator);
        }

        $input = $validator->validated();
        $startsAt = LocalTime::fromInput($input['tanggal'], $input['mulai']);

        return [
            'tenant' => User::query()->findOrFail($input['penyewa']),
            'room' => Room::query()->findOrFail($input['ruang']),
            'date' => LocalTime::parseDate($input['tanggal']),
            'start' => $input['mulai'],
            'duration' => (int) $input['durasi'],
            'startsAt' => $startsAt,
            'endsAt' => $startsAt->addMinutes((int) $input['durasi']),
        ];
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function backToSlot(array $booking): RedirectResponse
    {
        return redirect()->route('admin.reservations.slot', [
            'penyewa' => $booking['tenant']->id,
            'ruang' => $booking['room']->id,
            'tanggal' => $booking['date']->toDateString(),
            'durasi' => $booking['duration'],
            'mulai' => $booking['start'],
        ]);
    }

    /**
     * Keeps the chosen tenant, room, date and duration, and offers nearby free times.
     *
     * @param  array<string, mixed>  $booking
     */
    private function conflict(array $booking, RoomSchedule $schedule): RedirectResponse
    {
        return $this->backToSlot($booking)
            ->withErrors(['waktu' => self::CONFLICT_MESSAGE])
            ->with('alternatif', $schedule->nearbyStartTimes($booking['room'], $booking['date'], $booking['duration'], $booking['start']));
    }

    private function noSlotReason(RoomSchedule $schedule, Room $room, CarbonImmutable $date): string
    {
        $row = collect($schedule->forDate($date)['rows'])->first(fn (array $row): bool => $row['room']->id === $room->id);

        if ($row['closure'] !== null) {
            return $row['closure'].'.';
        }

        if ($row['opening'] === []) {
            return 'Ruangan tidak memiliki jam operasional pada hari ini.';
        }

        if (collect($row['segments'])->contains(fn (array $segment): bool => $segment['type'] === 'available')) {
            return 'Tidak ada celah yang cukup panjang untuk durasi ini.';
        }

        $blocked = collect($row['segments'])->first(fn (array $segment): bool => $segment['type'] === 'unavailable');

        return $blocked['reason'] ?? 'Semua slot pada tanggal ini sudah terisi atau lewat.';
    }
}
