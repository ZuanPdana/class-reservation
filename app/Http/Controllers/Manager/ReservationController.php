<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Notifications\ReservationCancelled;
use App\Services\AccessService;
use App\Services\ActivityLogger;
use App\Services\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function index(Request $request): View
    {
        $manager = $request->user();
        $roomIds = $manager->managedRooms()->pluck('rooms.id')->all();
        $categoryIds = $manager->managedCategories()->pluck('categories.id')->all();

        $waktu = in_array($request->string('waktu')->toString(), ['hari-ini', 'berlangsung'], true) ? $request->string('waktu')->toString() : null;
        $status = array_key_exists($request->string('status')->toString(), self::STATUS_FILTERS) ? $request->string('status')->toString() : null;
        $roomId = $request->integer('ruang') ?: null;
        $categoryId = $request->integer('kategori') ?: null;
        $search = $request->string('q')->trim()->toString();

        $query = Reservation::query()->whereIn('room_id', $roomIds);

        if ($waktu === 'hari-ini') {
            $query->countable()->overlapping(...LocalTime::dayBounds(LocalTime::now()));
        } elseif ($waktu === 'berlangsung') {
            $query->ongoing();
        }

        $query
            ->when($roomId, fn (Builder $q) => $q->where('room_id', $roomId))
            ->when($categoryId, fn (Builder $q) => $q->whereHas('room', fn (Builder $r) => $r->where('category_id', $categoryId)))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->whereLike('reference', $term)
                    ->orWhereHas('owner', fn (Builder $o) => $o->whereLike('name', $term)));
            });

        match ($status) {
            'aktif' => $query->notCancelled(),
            'akan-datang' => $query->where('status', 'confirmed')->where('starts_at', '>', now('UTC')),
            'berlangsung' => $query->ongoing(),
            'selesai' => $query->where(fn (Builder $q) => $q->where('status', 'completed')
                ->orWhere(fn (Builder $q) => $q->where('status', 'confirmed')->where('ends_at', '<=', now('UTC')))),
            'dibatalkan' => $query->where('status', 'cancelled'),
            default => null,
        };

        $reservations = $query
            ->with(['room:id,name,code,category_id', 'owner:id,name,email', 'initiator:id,name'])
            ->when($waktu !== null, fn (Builder $q) => $q->orderBy('starts_at'), fn (Builder $q) => $q->orderByDesc('starts_at'))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('manager.reservations.index', [
            'reservations' => $reservations,
            'rooms' => Room::query()->whereIn('id', $roomIds)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->whereIn('id', $categoryIds)->orderBy('name')->get(['id', 'name']),
            'statusFilters' => self::STATUS_FILTERS,
            'filters' => [
                'waktu' => $waktu,
                'status' => $status,
                'ruang' => $roomId,
                'kategori' => $categoryId,
                'q' => $search,
            ],
        ]);
    }

    public function show(Request $request, Reservation $reservation): View
    {
        $this->ensureManages($request, $reservation);

        return view('manager.reservations.show', [
            'reservation' => $this->loadDetails($reservation),
        ]);
    }

    public function panel(Request $request, Reservation $reservation): View
    {
        $this->ensureManages($request, $reservation);

        return view('manager.reservations.panel', [
            'reservation' => $this->loadDetails($reservation),
        ]);
    }

    public function cancel(
        Request $request,
        Reservation $reservation,
        AccessService $accessService,
        ActivityLogger $logger,
    ): RedirectResponse {
        $this->ensureManages($request, $reservation);

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'alasan.required' => 'Alasan pembatalan wajib diisi.',
            'alasan.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        if ($reservation->status === 'cancelled') {
            return back()->with('peringatan', 'Reservasi ini sudah dibatalkan sebelumnya.');
        }

        if ($reservation->ends_at->lte(now('UTC'))) {
            return back()->with('peringatan', 'Reservasi yang sudah selesai tidak dapat dibatalkan.');
        }

        $manager = $request->user();

        DB::transaction(function () use ($reservation, $validated, $manager, $accessService): void {
            $reservation->update([
                'status' => 'cancelled',
                'cancellation_reason' => $validated['alasan'],
                'cancelled_by' => $manager->id,
                'cancelled_at' => now('UTC'),
            ]);

            $accessService->invalidateReservationAccess($reservation, 'Dibatalkan oleh Pengelola: '.$validated['alasan'], 'cancelled', $manager);
        });

        $logger->record(
            $manager,
            'reservation.cancelled_by_manager',
            $reservation->reference.' · '.$reservation->room->name,
            $reservation,
            description: $validated['alasan'],
        );

        $reservation->load(['room', 'owner']);
        rescue(fn () => $reservation->owner->notify(new ReservationCancelled($reservation, $validated['alasan'], $manager->name)));

        return back()->with('sukses', 'Reservasi '.$reservation->reference.' dibatalkan. Akses dicabut dan pemilik diberi notifikasi.');
    }

    private function loadDetails(Reservation $reservation): Reservation
    {
        return $reservation->load(['room.category', 'room.activePairing.device', 'owner', 'initiator']);
    }

    private function ensureManages(Request $request, Reservation $reservation): void
    {
        abort_unless($request->user()->managedRooms()->whereKey($reservation->room_id)->exists(), 404);
    }
}
