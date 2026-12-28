<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Services\ActivityLogger;
use App\Services\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoomController extends Controller
{
    public const STATUSES = [
        'active' => 'Aktif',
        'maintenance' => 'Pemeliharaan',
        'inactive' => 'Diarsipkan',
    ];

    public const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        0 => 'Minggu',
    ];

    public function index(Request $request): View
    {
        $manager = $request->user();
        $search = $request->string('q')->trim()->toString();
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? $request->query('status') : null;
        $categoryId = $request->integer('kategori') ?: null;

        $managedCategoryIds = $manager->managedCategories()->pluck('categories.id');
        $roomIds = $manager->managedRooms()->pluck('rooms.id');

        $rooms = Room::query()
            ->whereIn('id', $roomIds)
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->whereLike('name', $term)
                    ->orWhereLike('code', $term)
                    ->orWhereLike('building', $term)
                    ->orWhereLike('location', $term));
            })
            ->with(['category:id,name', 'activePairing.device:id,name,device_id,status,is_active,last_heartbeat_at'])
            ->withCount(['reservations as upcoming_reservations_count' => fn (Builder $q) => $q->where('status', 'confirmed')->where('ends_at', '>', now('UTC'))])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('manager.rooms.index', [
            'rooms' => $rooms,
            'categories' => Category::query()->whereIn('id', $managedCategoryIds)->orderBy('name')->get(['id', 'name']),
            'search' => $search,
            'status' => $status,
            'categoryId' => $categoryId,
            'statuses' => self::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        $categories = $request->user()->managedCategories()->where('categories.is_active', true)->orderBy('name')->get(['categories.id', 'categories.name']);

        return view('manager.rooms.create', [
            'categories' => $categories,
            'statuses' => ['active' => 'Aktif', 'maintenance' => 'Pemeliharaan'],
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $manager = $request->user();
        $allowedCategoryIds = $manager->managedCategories()->where('categories.is_active', true)->pluck('categories.id')->all();

        $validated = $this->validateRoom($request, $allowedCategoryIds);

        $room = DB::transaction(function () use ($manager, $validated): Room {
            $room = Room::create($validated);
            // Always assign ownership to the authenticated creating manager, never from input.
            $room->managers()->syncWithoutDetaching([$manager->id]);

            foreach (range(1, 5) as $day) {
                $room->operatingHours()->create([
                    'day_of_week' => $day,
                    'starts_at' => '08:00',
                    'ends_at' => '16:00',
                ]);
            }

            return $room;
        });

        $logger->record($manager, 'room.created', $room->name.' ('.$room->code.')', $room);

        return redirect()->route('manager.rooms.edit', $room)->with('sukses', 'Ruang berhasil ditambahkan. Anda dapat mengatur jam operasional dan pengecualian jadwal di bawah.');
    }

    public function edit(Request $request, Room $room): View
    {
        $this->ensureManages($request, $room);
        $manager = $request->user();

        $allowedCategories = $manager->managedCategories()
            ->where(fn (Builder $q) => $q->where('categories.is_active', true)->orWhere('categories.id', $room->category_id))
            ->orderBy('name')
            ->get(['categories.id', 'categories.name']);

        $affectedReservations = Reservation::query()
            ->where('room_id', $room->id)
            ->where('status', 'confirmed')
            ->where('ends_at', '>', now('UTC'))
            ->with('owner:id,name')
            ->orderBy('starts_at')
            ->limit(10)
            ->get();

        return view('manager.rooms.edit', [
            'room' => $room->load(['category:id,name', 'activePairing.device']),
            'categories' => $allowedCategories,
            'statuses' => self::STATUSES,
            'affectedReservations' => $affectedReservations,
        ]);
    }

    public function update(Request $request, Room $room, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $room);
        $manager = $request->user();
        $allowedCategoryIds = $manager->managedCategories()
            ->where(fn (Builder $q) => $q->where('categories.is_active', true)->orWhere('categories.id', $room->category_id))
            ->pluck('categories.id')
            ->all();

        $validated = $this->validateRoom($request, $allowedCategoryIds, $room);
        $room->update($validated);

        $logger->record($manager, 'room.updated', $room->name.' ('.$room->code.')', $room);

        return back()->with('sukses', 'Pengaturan ruangan disimpan.');
    }

    public function destroy(Request $request, Room $room, ActivityLogger $logger): RedirectResponse
    {
        return DB::transaction(function () use ($request, $room, $logger): RedirectResponse {
            $room = Room::query()->lockForUpdate()->findOrFail($room->id);
            $this->ensureManages($request, $room);

            if ($room->activePairing()->exists()) {
                return back()->with('peringatan', 'Lepaskan perangkat dari ruangan sebelum menghapusnya.');
            }

            if ($room->reservations()->where('status', 'confirmed')->where('ends_at', '>', now('UTC'))->exists()) {
                return back()->with('peringatan', 'Selesaikan atau batalkan reservasi yang berlangsung atau mendatang sebelum menghapus ruangan.');
            }

            $hasHistory = false;
            foreach (['reservations', 'room_pairings', 'access_grants', 'access_commands', 'access_logs', 'room_incidents', 'reports'] as $table) {
                if (DB::table($table)->where('room_id', $room->id)->exists()) {
                    $hasHistory = true;
                    break;
                }
            }

            if ($hasHistory && $room->status !== 'inactive') {
                return back()->with('peringatan', 'Ruangan memiliki riwayat. Arsipkan ruangan di halaman Ubah sebelum menghapusnya.');
            }

            if ($hasHistory) {
                $room->delete();
            } else {
                $room->forceDelete();
            }
            $logger->record($request->user(), 'room.deleted', $room->name.' ('.$room->code.')', $room);

            return redirect()->route('manager.rooms.index')->with('sukses', 'Ruangan berhasil dihapus.');
        });
    }

    public function archive(Request $request, Room $room, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $room);

        $upcomingCount = Reservation::query()
            ->where('room_id', $room->id)
            ->where('status', 'confirmed')
            ->where('ends_at', '>', now('UTC'))
            ->count();

        if ($upcomingCount > 0 && ! $request->boolean('konfirmasi_arsip')) {
            return back()->with('peringatan', 'Terdapat '.$upcomingCount.' reservasi mendatang/berlangsung. Tinjau daftar reservasi terdampak dan konfirmasi pengarsipan.');
        }

        $room->update(['status' => 'inactive']);
        $logger->record($request->user(), 'room.archived', $room->name.' ('.$room->code.')', $room, description: $upcomingCount > 0 ? $upcomingCount.' reservasi terdampak tetap dipertahankan riwayatnya.' : null);

        return redirect()->route('manager.rooms.index')->with('sukses', 'Ruangan diarsipkan. Riwayat reservasi, laporan, dan log tetap tersimpan.');
    }

    public function schedule(Request $request, Room $room): View
    {
        $this->ensureManages($request, $room);

        $hours = $room->operatingHours()->orderBy('day_of_week')->orderBy('starts_at')->get()->groupBy('day_of_week');
        $exceptions = $room->scheduleExceptions()->orderByDesc('date')->paginate(10);

        $upcomingAffected = Reservation::query()
            ->where('room_id', $room->id)
            ->where('status', 'confirmed')
            ->where('ends_at', '>', now('UTC'))
            ->with('owner:id,name')
            ->orderBy('starts_at')
            ->get();

        return view('manager.rooms.schedule', [
            'room' => $room->load('category:id,name'),
            'days' => self::DAYS,
            'hours' => $hours,
            'exceptions' => $exceptions,
            'upcomingAffected' => $upcomingAffected,
            'previewDate' => $request->query('tanggal'),
        ]);
    }

    public function updateHours(Request $request, Room $room, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $room);

        $validated = $request->validate([
            'periods' => ['array'],
            'periods.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'periods.*.starts_at' => ['required', 'date_format:H:i'],
            'periods.*.ends_at' => ['required', 'date_format:H:i'],
        ], [
            'periods.*.starts_at.date_format' => 'Gunakan format waktu 24 jam (HH:MM).',
            'periods.*.ends_at.date_format' => 'Gunakan format waktu 24 jam (HH:MM).',
        ]);

        $periods = collect($validated['periods'] ?? [])->values();
        foreach ($periods as $index => $period) {
            if ($period['ends_at'] <= $period['starts_at']) {
                return back()->withErrors(['periods' => 'Waktu selesai harus lebih akhir dari waktu mulai pada setiap periode.'])->withInput();
            }
        }

        // Check for conflicting periods on the same day.
        foreach ($periods->groupBy('day_of_week') as $day => $dayPeriods) {
            $sorted = $dayPeriods->sortBy('starts_at')->values();
            for ($i = 1; $i < $sorted->count(); $i++) {
                if ($sorted[$i]['starts_at'] < $sorted[$i - 1]['ends_at']) {
                    return back()->withErrors(['periods' => 'Periode jam operasional pada hari '.(self::DAYS[$day] ?? $day).' saling bertabrakan.'])->withInput();
                }
            }
        }

        // Warn when upcoming reservations fall outside the new weekly schedule.
        $upcoming = Reservation::query()
            ->where('room_id', $room->id)
            ->where('status', 'confirmed')
            ->where('ends_at', '>', now('UTC'))
            ->get();

        $conflicts = $upcoming->filter(function (Reservation $reservation) use ($periods): bool {
            $localStart = LocalTime::toLocal($reservation->starts_at);
            $localEnd = LocalTime::toLocal($reservation->ends_at);
            $dayPeriods = $periods->where('day_of_week', $localStart->dayOfWeek);

            return ! $dayPeriods->contains(function (array $p) use ($localStart, $localEnd): bool {
                return $localStart->format('H:i') >= $p['starts_at'] && $localEnd->format('H:i') <= $p['ends_at'];
            });
        });

        if ($conflicts->isNotEmpty() && ! $request->boolean('konfirmasi_bentrok')) {
            return back()
                ->with('peringatan', 'Perubahan jam operasional berbenturan dengan '.$conflicts->count().' reservasi mendatang ('.$conflicts->pluck('reference')->join(', ').'). Tinjau dan batalkan reservasi terdampak atau centang konfirmasi.')
                ->withInput();
        }

        DB::transaction(function () use ($room, $periods): void {
            $room->operatingHours()->delete();
            foreach ($periods as $period) {
                $room->operatingHours()->create([
                    'day_of_week' => (int) $period['day_of_week'],
                    'starts_at' => $period['starts_at'],
                    'ends_at' => $period['ends_at'],
                ]);
            }
        });

        $logger->record($request->user(), 'room.schedule_updated', $room->name.' ('.$room->code.')', $room);

        return back()->with('sukses', 'Jam operasional mingguan diperbarui.');
    }

    public function storeException(Request $request, Room $room, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $room);

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'is_closed' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'required_without:is_closed', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_without:is_closed', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'date.required' => 'Tanggal pengecualian wajib dipilih.',
            'reason.required' => 'Alasan penutupan atau perubahan jadwal wajib diisi.',
        ]);

        $isClosed = (bool) ($validated['is_closed'] ?? false);
        if (! $isClosed && $validated['ends_at'] <= $validated['starts_at']) {
            return back()->withErrors(['ends_at' => 'Waktu selesai harus setelah waktu mulai.'])->withInput();
        }

        $date = LocalTime::parseDate($validated['date']);
        [$dayStart, $dayEnd] = LocalTime::dayBounds($date);

        $affected = Reservation::query()
            ->where('room_id', $room->id)
            ->where('status', 'confirmed')
            ->overlapping($dayStart, $dayEnd)
            ->get();

        if (! $isClosed && $affected->isNotEmpty()) {
            $affected = $affected->filter(function (Reservation $r) use ($validated): bool {
                $localStart = LocalTime::toLocal($r->starts_at)->format('H:i');
                $localEnd = LocalTime::toLocal($r->ends_at)->format('H:i');

                return $localStart < $validated['starts_at'] || $localEnd > $validated['ends_at'];
            });
        }

        if ($affected->isNotEmpty() && ! $request->boolean('konfirmasi_pengecualian')) {
            return back()
                ->with('peringatan', 'Tanggal '.$date->toDateString().' memiliki '.$affected->count().' reservasi terdampak ('.$affected->pluck('reference')->join(', ').'). Batalkan reservasi terlebih dahulu atau centang konfirmasi penyimpanan pengecualian.')
                ->withInput();
        }

        ScheduleException::updateOrCreate(
            ['room_id' => $room->id, 'date' => $date->toDateString()],
            [
                'is_closed' => $isClosed,
                'starts_at' => $isClosed ? null : $validated['starts_at'],
                'ends_at' => $isClosed ? null : $validated['ends_at'],
                'reason' => $validated['reason'],
            ],
        );

        $logger->record($request->user(), 'room.exception_saved', $room->name.' · '.$date->toDateString(), $room, description: ($isClosed ? 'Ditutup: ' : 'Jam khusus: ').$validated['reason']);

        return back()->with('sukses', 'Pengecualian jadwal tanggal '.$date->toDateString().' disimpan.');
    }

    public function deleteException(Request $request, Room $room, ScheduleException $exception, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $room);
        abort_unless((int) $exception->room_id === (int) $room->id, 404);

        $date = $exception->date->toDateString();
        $exception->delete();
        $logger->record($request->user(), 'room.exception_deleted', $room->name.' · '.$date, $room);

        return back()->with('sukses', 'Pengecualian jadwal dihapus.');
    }

    /**
     * @param  array<int, int>  $allowedCategoryIds
     * @return array<string, mixed>
     */
    private function validateRoom(Request $request, array $allowedCategoryIds, ?Room $room = null): array
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('rooms', 'code')->ignore($room?->id)],
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', Rule::in($allowedCategoryIds)],
            'building' => ['nullable', 'string', 'max:100'],
            'floor' => ['nullable', 'string', 'max:50'],
            'room_number' => ['nullable', 'string', 'max:50'],
            'location' => ['nullable', 'string', 'max:150'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in($room ? array_keys(self::STATUSES) : ['active', 'maintenance'])],
            'access_mode' => ['required', Rule::in(['enter', 'code'])],
            'booking_window_days' => ['required', 'integer', 'min:1', 'max:365'],
            'minimum_notice_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'cutoff_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'max_duration_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'daily_booking_limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'door_grace_seconds' => ['required', 'integer', 'min:5', 'max:600'],
        ], [
            'code.required' => 'Kode ruang wajib diisi.',
            'code.unique' => 'Kode ruang sudah digunakan.',
            'name.required' => 'Nama ruang wajib diisi.',
            'category_id.required' => 'Kategori ruang wajib dipilih.',
            'category_id.in' => 'Kategori tersebut berada di luar cakupan pengelolaan Anda.',
            'door_grace_seconds.min' => 'Masa tenggang pintu minimal 5 detik.',
        ]);

        $validated['code'] = Str::upper(trim($validated['code']));

        return $validated;
    }

    private function ensureManages(Request $request, Room $room): void
    {
        abort_unless($request->user()->managesRoom($room), 404);
    }
}
