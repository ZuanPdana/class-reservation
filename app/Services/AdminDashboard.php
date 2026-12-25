<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\EmqxConfig;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomIncident;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Data for the Admin home page. Each section is null when its source fails,
 * so an unavailable source is never shown as a real zero.
 */
class AdminDashboard
{
    private const QUEUE_REPORT_LIMIT = 4;

    public function __construct(private BrokerHealth $health, private RoomSchedule $schedule) {}

    /**
     * @return array<string, mixed>
     */
    public function viewData(Request $request, bool $includeDoorRooms = true): array
    {
        $trendDays = $request->integer('tren') === 30 ? 30 : 7;

        return [
            ...$this->schedule->viewData($request),
            'metrics' => $this->metrics(),
            'doorRooms' => $includeDoorRooms ? Room::query()->with('activePairing.device')->orderBy('name')->get() : collect(),
            'queue' => $this->actionQueue(),
            'trendDays' => $trendDays,
            'trend' => $this->trend($trendDays),
            'activity' => rescue(fn () => ActivityLog::query()->with('actor:id,name')->latest()->latest('id')->limit(5)->get()),
            'refreshedAt' => LocalTime::time(now()),
        ];
    }

    /**
     * Today's figures always use the current Jakarta date, whatever day the schedule shows.
     * The reservation and report lists apply the same model scopes.
     *
     * @return array{today: int|null, ongoing: int|null, devices: array<string, mixed>|null, reports: int|null}
     */
    public function metrics(): array
    {
        [$dayStart, $dayEnd] = LocalTime::dayBounds(LocalTime::now());

        return [
            'today' => rescue(fn (): int => Reservation::query()->countable()->overlapping($dayStart, $dayEnd)->count()),
            'ongoing' => rescue(fn (): int => Reservation::query()->ongoing()->count()),
            'devices' => rescue(fn (): array => [
                'enabled' => Device::query()->enabled()->count(),
                'connected' => Device::query()->connected()->count(),
                'available' => $this->health->deviceDataAvailable(),
                'problem' => $this->health->problem(),
            ]),
            'reports' => rescue(fn (): int => Report::query()->addressedToAdmin()->unresolved()->count()),
        ];
    }

    /**
     * Actionable issues, most urgent first.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function actionQueue(): ?array
    {
        return rescue(function (): array {
            $problem = $this->health->problem();

            return [
                ...($problem ? [$this->brokerItem($problem)] : $this->offlineDeviceItems()),
                ...$this->reportItems(),
                ...$this->unpairedItems(),
                ...$this->incidentItems(),
            ];
        });
    }

    /**
     * Non-cancelled bookings by scheduled start date in WIB, including empty days.
     *
     * @return array<int, array{date: CarbonImmutable, count: int}>|null
     */
    public function trend(int $days): ?array
    {
        return rescue(function () use ($days): array {
            $today = LocalTime::now()->startOfDay();
            $from = $today->subDays($days - 1);
            [$rangeStart] = LocalTime::dayBounds($from);
            [, $rangeEnd] = LocalTime::dayBounds($today);

            $counts = Reservation::query()
                ->notCancelled()
                ->where('starts_at', '>=', $rangeStart)
                ->where('starts_at', '<', $rangeEnd)
                ->selectRaw($this->localDateExpression().' as day, count(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day');

            return array_map(function (int $offset) use ($from, $counts): array {
                $date = $from->addDays($offset);

                return ['date' => $date, 'count' => (int) ($counts[$date->toDateString()] ?? 0)];
            }, range(0, $days - 1));
        });
    }

    private function localDateExpression(): string
    {
        // Asia/Jakarta stays at UTC+7 all year.
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "date(starts_at, '+7 hours')",
            'pgsql' => "(starts_at + interval '7 hours')::date",
            default => 'date(date_add(starts_at, interval 7 hour))',
        };
    }

    /**
     * @param  array{code: string, title: string, message: string}  $problem
     * @return array<string, mixed>
     */
    private function brokerItem(array $problem): array
    {
        $devices = Device::query()->enabled()->count();
        $since = match ($problem['code']) {
            'failed' => EmqxConfig::query()->latest('id')->first()?->last_tested_at,
            'subscriber' => $this->health->subscriberLastSeen(),
            default => null,
        };

        return [
            'tone' => 'danger',
            'icon' => 'wifi-off',
            'title' => $problem['title'],
            'detail' => $problem['message'].($devices ? " Pembacaan {$devices} perangkat mungkin usang." : ''),
            'time' => $since,
            'url' => route('admin.emqx.show'),
            'action' => 'Buka pengaturan EMQX',
        ];
    }

    /**
     * Disconnected devices in rooms with a booking now or within the next 24 hours.
     *
     * @return array<int, array<string, mixed>>
     */
    private function offlineDeviceItems(): array
    {
        $upcoming = fn ($query) => $query->countable()->overlapping(now(), now()->addDay())->orderBy('starts_at');

        return Device::query()
            ->disconnected()
            ->whereHas('activePairing.room.reservations', $upcoming)
            ->with(['activePairing.room.reservations' => $upcoming])
            ->get()
            ->map(function (Device $device): array {
                $room = $device->activePairing->room;
                $next = $room->reservations->first();

                return [
                    'tone' => 'danger',
                    'icon' => 'wifi-off',
                    'title' => 'Perangkat terputus di '.$room->name,
                    'detail' => $device->name.' · reservasi '.LocalTime::range($next->starts_at, $next->ends_at),
                    'time' => $device->last_heartbeat_at,
                    'url' => route('admin.devices.show', $device),
                    'action' => 'Periksa perangkat',
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function reportItems(): array
    {
        $query = Report::query()->addressedToAdmin()->unresolved();
        $total = (clone $query)->count();

        $items = $query->with('submitter:id,name')->oldest()->limit(self::QUEUE_REPORT_LIMIT)->get()
            ->map(fn (Report $report): array => [
                'tone' => 'warning',
                'icon' => 'inbox',
                'title' => $report->subject,
                'detail' => $report->number().' · '.$report->status.' · '.$report->submitter->name,
                'time' => $report->created_at,
                'url' => route('admin.reports.show', $report),
                'action' => 'Tanggapi laporan',
            ])
            ->all();

        if ($total > self::QUEUE_REPORT_LIMIT) {
            $items[] = [
                'tone' => 'warning',
                'icon' => 'inbox',
                'title' => ($total - self::QUEUE_REPORT_LIMIT).' laporan lain belum selesai',
                'detail' => 'Lihat seluruh laporan terbuka.',
                'time' => null,
                'url' => route('admin.reports.index', ['status' => 'terbuka']),
                'action' => 'Buka kotak masuk',
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function unpairedItems(): array
    {
        $query = Device::query()->unpaired();
        $count = (clone $query)->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'tone' => 'neutral',
            'icon' => 'chip',
            'title' => $count.' perangkat belum dipasangkan',
            'detail' => 'Pasangkan perangkat ke ruangan agar dapat digunakan.',
            'time' => $query->oldest()->value('created_at'),
            'url' => route('admin.devices.index', ['status' => 'belum-dipasangkan']),
            'action' => 'Lihat perangkat',
        ]];
    }

    /**
     * Door incidents belong to the responsible Pengelola; Admin only sees who is handling them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function incidentItems(): array
    {
        return RoomIncident::query()
            ->where('status', 'open')
            ->with(['room.managers' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('opened_at')
            ->get()
            ->groupBy('room_id')
            ->map(function ($incidents): array {
                $room = $incidents->first()->room;
                $managers = $room->managers->pluck('name')->join(', ');

                return [
                    'tone' => 'warning',
                    'icon' => 'door',
                    'title' => 'Insiden pintu terbuka di '.$room->name,
                    'detail' => $managers !== ''
                        ? 'Ditangani Pengelola: '.$managers.'.'
                        : 'Belum ada Pengelola aktif untuk ruangan ini.',
                    'time' => $incidents->first()->opened_at,
                    'url' => $managers !== '' ? route('admin.schedule.index') : route('admin.scopes.index'),
                    'action' => $managers !== '' ? 'Lihat jadwal ruang' : 'Atur cakupan pengelola',
                ];
            })
            ->values()
            ->all();
    }
}
