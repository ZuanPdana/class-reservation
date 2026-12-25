<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\Room;
use App\Services\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogController extends Controller
{
    public const OUTCOMES = [
        'allowed' => 'Diizinkan',
        'granted' => 'Diterbitkan',
        'published' => 'Terkirim ke Broker',
        'executed' => 'Dieksekusi',
        'denied' => 'Ditolak',
        'rejected' => 'Ditolak Sistem',
        'failed' => 'Gagal',
        'invalidated' => 'Dibatalkan',
        'open' => 'Terbuka',
        'closed' => 'Tertutup',
        'resolved' => 'Selesai',
    ];

    public function index(Request $request): View
    {
        $manager = $request->user();
        $roomIds = $manager->managedRooms()->pluck('rooms.id')->all();

        $roomId = $request->integer('ruang') ?: null;
        $dateInput = $request->string('tanggal')->toString();
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateInput) === 1 ? $dateInput : null;
        $eventType = array_key_exists($request->string('jenis')->toString(), AccessLog::EVENT_TYPES) ? $request->string('jenis')->toString() : null;
        $outcome = array_key_exists($request->string('hasil')->toString(), self::OUTCOMES) ? $request->string('hasil')->toString() : null;

        $logs = AccessLog::query()
            ->whereIn('room_id', $roomIds)
            ->when($roomId && in_array($roomId, $roomIds, true), fn (Builder $q) => $q->where('room_id', $roomId))
            ->when($date, function (Builder $q) use ($date): void {
                [$start, $end] = LocalTime::dayBounds(LocalTime::parseDate($date));
                $q->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end);
            })
            ->when($eventType, fn (Builder $q) => $q->where('event_type', $eventType))
            ->when($outcome, fn (Builder $q) => $q->where('decision', $outcome))
            ->with(['room:id,name,code', 'actor:id,name', 'device:id,name,device_id', 'reservation:id,reference'])
            ->latest('occurred_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('manager.logs.index', [
            'logs' => $logs,
            'rooms' => Room::query()->whereIn('id', $roomIds)->orderBy('name')->get(['id', 'name', 'code']),
            'eventTypes' => AccessLog::EVENT_TYPES,
            'outcomes' => self::OUTCOMES,
            'filters' => [
                'ruang' => $roomId,
                'tanggal' => $date,
                'jenis' => $eventType,
                'hasil' => $outcome,
            ],
        ]);
    }
}
