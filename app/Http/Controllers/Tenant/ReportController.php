<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Notifications\ManagerAlert;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReportController extends Controller
{
    public const ISSUE_TYPES = [
        'Fasilitas' => 'Fasilitas',
        'Akses & Kode' => 'Akses & Kode',
        'Perangkat' => 'Perangkat',
        'Jadwal' => 'Jadwal',
        'Lainnya' => 'Lainnya',
    ];

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $validStatus = in_array($status, Report::STATUSES, true) ? $status : null;

        $reports = Report::query()
            ->where('submitter_id', $request->user()->id)
            ->when($validStatus, fn ($q) => $q->where('status', $validStatus))
            ->with(['recipient:id,name,role', 'room:id,name', 'reservation:id,reference'])
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.reports.index', [
            'reports' => $reports,
            'status' => $validStatus,
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $categoryIds = $user->activeCategoryIds();

        $rooms = Room::query()
            ->where(function ($q) use ($categoryIds, $user): void {
                if ($categoryIds !== []) {
                    $q->whereIn('category_id', $categoryIds);
                }
                $q->orWhereIn('id', $user->reservations()->select('room_id'));
            })
            ->with(['category:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'category_id']);

        $reservations = $user->reservations()
            ->with('room:id,name')
            ->latest('starts_at')
            ->limit(25)
            ->get(['id', 'reference', 'room_id', 'starts_at', 'ends_at', 'status']);

        return view('tenant.reports.create', [
            'rooms' => $rooms,
            'reservations' => $reservations,
            'issueTypes' => self::ISSUE_TYPES,
            'prefillRoomId' => $request->integer('ruang') ?: null,
            'prefillReservationId' => $request->integer('reservasi') ?: null,
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'tujuan' => ['required', Rule::in(['admin', 'pengelola'])],
            'type' => ['required', Rule::in(array_keys(self::ISSUE_TYPES))],
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'reservation_id' => ['nullable', 'integer', 'exists:reservations,id'],
        ], [
            'tujuan.required' => 'Pilih penerima laporan.',
            'type.required' => 'Pilih jenis kendala.',
            'subject.required' => 'Subjek laporan wajib diisi.',
            'description.required' => 'Deskripsi kendala wajib diisi.',
        ]);

        $reservation = null;
        if (! empty($validated['reservation_id'])) {
            $reservation = Reservation::query()->whereKey($validated['reservation_id'])->firstOrFail();
            abort_unless((int) $reservation->owner_id === (int) $user->id, 403, 'Reservasi bukan milik Anda.');
        }

        $room = null;
        if (! empty($validated['room_id'])) {
            $room = Room::query()->whereKey($validated['room_id'])->firstOrFail();
            $authorized = $user->hasActiveCategoryAccess($room->category_id)
                || $user->reservations()->where('room_id', $room->id)->exists();
            abort_unless($authorized, 403, 'Anda tidak memiliki akses ke ruangan ini.');
        } elseif ($reservation) {
            $room = Room::query()->find($reservation->room_id);
        }

        // Resolve the recipient strictly on the server; never trust a recipient_id from input.
        $recipientId = null;
        if ($validated['tujuan'] === 'pengelola') {
            if (! $room) {
                throw ValidationException::withMessages([
                    'room_id' => 'Pilih ruangan agar laporan dapat diteruskan kepada Pengelola yang bertanggung jawab.',
                ]);
            }

            $manager = $room->managers()->where('users.is_active', true)->orderBy('users.id')->first();
            if (! $manager) {
                throw ValidationException::withMessages([
                    'tujuan' => 'Ruangan ini belum memiliki Pengelola aktif. Silakan kirim laporan kepada Admin.',
                ]);
            }
            $recipientId = $manager->id;
        } else {
            $recipientId = User::query()->where('role', 'Admin')->where('is_active', true)->orderBy('id')->value('id');
        }

        $report = Report::create([
            'submitter_id' => $user->id,
            'recipient_id' => $recipientId,
            'room_id' => $room?->id,
            'reservation_id' => $reservation?->id,
            'type' => $validated['type'],
            'subject' => $validated['subject'],
            'description' => $validated['description'],
            'status' => 'Baru',
        ]);

        if ($validated['tujuan'] === 'pengelola' && $recipientId) {
            $manager = User::query()->find($recipientId);
            rescue(fn () => $manager?->notify(new ManagerAlert(
                'Laporan baru '.$report->number(),
                $report->subject.' · dari '.$user->name,
                route('manager.reports.show', $report, false),
            )));
        }

        $logger->record($user, 'report.created', $report->number().' · '.$report->subject, $report);

        return redirect()->route('tenant.reports.show', $report)->with('sukses', 'Laporan '.$report->number().' berhasil dikirim.');
    }

    public function show(Request $request, Report $report): View
    {
        abort_unless((int) $report->submitter_id === (int) $request->user()->id, 404);

        return view('tenant.reports.show', [
            'report' => $report->load([
                'recipient:id,name,role',
                'room:id,name,code',
                'reservation:id,reference',
                'messages' => fn ($q) => $q->with('author:id,name,role')->oldest()->oldest('id'),
            ]),
        ]);
    }

    public function reply(Request $request, Report $report): RedirectResponse
    {
        abort_unless((int) $report->submitter_id === (int) $request->user()->id, 404);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'body.required' => 'Isi balasan wajib diisi.',
        ]);

        DB::transaction(function () use ($request, $report, $validated): void {
            $report->messages()->create([
                'user_id' => $request->user()->id,
                'body' => $validated['body'],
            ]);
            if ($report->status === 'Selesai') {
                $report->update(['status' => 'Diproses']);
            }
        });

        if ($report->recipient_id) {
            $recipient = User::query()->find($report->recipient_id);
            if ($recipient?->role === 'Pengelola') {
                rescue(fn () => $recipient->notify(new ManagerAlert(
                    'Balasan baru pada '.$report->number(),
                    $request->user()->name.': '.mb_strimwidth($validated['body'], 0, 120, '…'),
                    route('manager.reports.show', $report, false),
                )));
            }
        }

        return back()->with('sukses', 'Balasan berhasil dikirim.');
    }
}
