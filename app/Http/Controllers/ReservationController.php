<?php

namespace App\Http\Controllers;

use App\Exceptions\SlotConflictException;
use App\Models\AccessGrant;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\AccessService;
use App\Services\ActivityLogger;
use App\Services\LocalTime;
use App\Services\RoomReservationService;
use App\Services\RoomSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public const STATUS_TABS = [
        'semua' => 'Semua',
        'akan-datang' => 'Akan Datang',
        'berlangsung' => 'Sedang Berlangsung',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];

    private const CONFLICT_MESSAGE = 'Jadwal ini baru saja dipesan. Silakan pilih waktu lain.';

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->string('status')->toString(), self::STATUS_TABS)
            ? $request->string('status')->toString()
            : 'semua';

        $now = now('UTC');
        $query = $request->user()->reservations()->with(['room.category:id,name', 'initiator:id,name']);

        match ($tab) {
            'akan-datang' => $query->where('status', 'confirmed')->where('starts_at', '>', $now)->orderBy('starts_at'),
            'berlangsung' => $query->ongoing($now)->orderBy('starts_at'),
            'selesai' => $query->where(fn ($q) => $q->where('status', 'completed')
                ->orWhere(fn ($inner) => $inner->where('status', 'confirmed')->where('ends_at', '<=', $now)))
                ->orderByDesc('starts_at'),
            'dibatalkan' => $query->where('status', 'cancelled')->orderByDesc('starts_at'),
            default => $query->orderByDesc('starts_at'),
        };

        return view('reservations.index', [
            'reservations' => $query->paginate(15)->withQueryString(),
            'tab' => $tab,
            'tabs' => self::STATUS_TABS,
        ]);
    }

    public function create(Request $request, Room $room, RoomSchedule $schedule, RoomReservationService $reservationService): View
    {
        $user = $request->user();
        abort_unless($user->hasActiveCategoryAccess($room->category_id) && $room->status === 'active', 403, 'Anda tidak memiliki akses ke ruangan ini.');

        $date = LocalTime::parseDate($request->query('tanggal', old('tanggal')));
        $duration = min(max((int) ($request->query('durasi', old('durasi', 60))), 15), $room->max_duration_minutes);
        $start = $request->string('mulai', old('mulai', '09:00'))->toString();

        $dailyCount = $reservationService->dailyCount($user, $room, $date);
        $remainingQuota = $room->daily_booking_limit ? max(0, $room->daily_booking_limit - $dailyCount) : null;
        $startTimes = $schedule->startTimes($room, $date, $duration);

        return view('reservations.create', [
            'room' => $room->load(['category:id,name', 'activePairing.device', 'operatingHours' => fn ($q) => $q->orderBy('day_of_week')->orderBy('starts_at')]),
            'date' => $date,
            'duration' => $duration,
            'start' => $start,
            'startTimes' => $startTimes,
            'remainingQuota' => $remainingQuota,
        ]);
    }

    public function store(
        Request $request,
        Room $room,
        RoomReservationService $reservationService,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user->hasActiveCategoryAccess($room->category_id) && $room->status === 'active', 403, 'Anda tidak memiliki akses ke ruangan ini.');

        $validated = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'mulai' => ['required', 'date_format:H:i'],
            'durasi' => ['required', 'integer', 'min:15', 'max:1440'],
        ], [
            'tanggal.required' => 'Tanggal reservasi wajib dipilih.',
            'tanggal.date_format' => 'Gunakan format tanggal YYYY-MM-DD.',
            'mulai.required' => 'Waktu mulai wajib dipilih.',
            'mulai.date_format' => 'Gunakan format waktu 24 jam (HH:MM).',
            'durasi.required' => 'Durasi reservasi wajib diisi.',
            'durasi.integer' => 'Durasi harus berupa angka.',
        ]);

        $startsAt = LocalTime::fromInput($validated['tanggal'], $validated['mulai']);
        $endsAt = $startsAt->addMinutes((int) $validated['durasi']);

        try {
            $reservation = $reservationService->createReservation(
                $user,
                $user->role === 'Admin' ? $user : null,
                $room,
                $startsAt,
                $endsAt,
            );
        } catch (SlotConflictException) {
            return back()
                ->withInput()
                ->withErrors(['waktu' => self::CONFLICT_MESSAGE]);
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }

        return redirect()->route('reservations.show', $reservation)
            ->with('sukses', 'Reservasi '.$reservation->reference.' dikonfirmasi.');
    }

    public function show(Request $request, Reservation $reservation, AccessService $accessService): View|RedirectResponse
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('admin.reservations.show', $reservation);
        }

        $user = $request->user();
        if ($user->isManager() && $user->managedRooms()->whereKey($reservation->room_id)->exists()) {
            return redirect()->route('manager.reservations.show', $reservation);
        }

        abort_unless((int) $reservation->owner_id === (int) $user->id, 404);

        $grant = AccessGrant::query()->where('reservation_id', $reservation->id)->first();
        // Never embed the live TOTP code in the HTML payload; fetch via owner-only no-store endpoint.
        $evaluation = $grant ? $accessService->evaluateGrantForOwner($grant, $user) : null;
        if ($evaluation !== null) {
            $evaluation['code'] = null;
        }

        return view('reservations.show', [
            'reservation' => $reservation->load(['room.category', 'room.activePairing.device', 'initiator:id,name']),
            'grant' => $grant,
            'accessStatus' => $evaluation,
        ]);
    }

    public function finish(
        Request $request,
        Reservation $reservation,
        AccessService $accessService,
    ): RedirectResponse {
        return DB::transaction(function () use ($request, $reservation, $accessService): RedirectResponse {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $owner = $request->user();
            abort_unless((int) $reservation->owner_id === (int) $owner->id, 403);

            $now = now('UTC');
            if ($reservation->status !== 'confirmed' || $reservation->starts_at->gt($now) || $reservation->ends_at->lte($now)) {
                return back()->with('peringatan', 'Hanya reservasi yang sedang berlangsung yang dapat diakhiri.');
            }

            $accessService->finishReservation($reservation, $now, $owner);

            return back()->with('sukses', 'Reservasi selesai. Akses pintu berakhir dan sisa waktu tersedia kembali.');
        });
    }

    public function cancel(
        Request $request,
        Reservation $reservation,
        AccessService $accessService,
        ActivityLogger $logger,
    ): RedirectResponse {
        abort_unless((int) $reservation->owner_id === (int) $request->user()->id, 403);
        $request->validate([
            'alasan' => ['nullable', 'string', 'max:500'],
        ], [
            'alasan.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        $reason = trim((string) $request->input('alasan', '')) ?: 'Dibatalkan oleh Penyewa';

        return DB::transaction(function () use ($request, $reservation, $reason, $accessService, $logger): RedirectResponse {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            abort_unless((int) $reservation->owner_id === (int) $request->user()->id, 403);

            if ($reservation->status !== 'confirmed' || $reservation->starts_at->lte(now('UTC'))) {
                return back()->with('peringatan', 'Hanya reservasi terkonfirmasi yang belum mulai yang dapat dibatalkan.');
            }

            $reservation->update([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_by' => $request->user()->id,
                'cancelled_at' => now('UTC'),
            ]);
            $accessService->invalidateReservationAccess($reservation, $reason, 'cancelled', $request->user());
            $logger->record($request->user(), 'reservation.cancelled_by_owner', $reservation->reference.' · '.$reservation->room->name, $reservation, description: $reason);

            return back()->with('sukses', 'Reservasi berhasil dibatalkan. Slot telah dilepas.');
        });
    }
}
