<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\EmqxConfig;
use App\Models\Room;
use App\Services\ActivityLogger;
use App\Services\DeviceRegistry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin device registry. Routes are restricted to Admin by middleware. */
class DeviceController extends Controller
{
    public const STATUS_FILTERS = [
        'terhubung' => 'Terhubung',
        'terputus' => 'Terputus',
        'belum-dipasangkan' => 'Belum Dipasangkan',
        'nonaktif' => 'Nonaktif',
    ];

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $status = array_key_exists($status, self::STATUS_FILTERS) ? $status : null;
        $search = $request->string('q')->trim()->toString();

        return view('admin.devices', [
            'status' => $status,
            'search' => $search,
            'statusFilters' => self::STATUS_FILTERS,
            'counts' => [
                null => Device::query()->count(),
                ...collect(self::STATUS_FILTERS)->map(fn (string $label, string $key): int => $this->filtered($key)->count())->all(),
            ],
            'devices' => $this->devicePage($status, $search),
        ]);
    }

    public function status(Request $request): View
    {
        $status = $request->string('status')->toString();
        $status = array_key_exists($status, self::STATUS_FILTERS) ? $status : null;
        $search = $request->string('q')->trim()->toString();

        return view('admin.devices.rows', ['devices' => $this->devicePage($status, $search)]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'device_id' => ['required', 'regex:/^[A-Za-z0-9_-]{1,64}$/', 'unique:devices,device_id'],
        ], [
            'name.required' => 'Nama perangkat wajib diisi.',
            'device_id.required' => 'ID perangkat wajib diisi.',
            'device_id.regex' => 'ID perangkat hanya boleh berisi huruf, angka, garis bawah atau tanda hubung.',
            'device_id.unique' => 'ID perangkat sudah terdaftar atau tersimpan dalam riwayat. Gunakan ID lain.',
        ]);

        $device = Device::create([
            'name' => $validated['name'],
            'device_id' => $validated['device_id'],
            'mqtt_client_id' => 'device-'.$validated['device_id'],
            'mqtt_username' => 'device-'.$validated['device_id'],
            'status' => 'pending',
        ]);
        $logger->record($request->user(), 'device.registered', $device->name.' ('.$device->device_id.')', $device);

        return redirect()->route('admin.devices.show', $device)->with('sukses', 'Perangkat berhasil didaftarkan.');
    }

    public function show(Request $request, Device $device, DeviceRegistry $registry): View
    {
        $target = $request->integer('ruang') ? Room::query()->find($request->integer('ruang')) : null;

        return view('admin.devices.show', [
            'broker' => EmqxConfig::query()->latest('id')->first(['host', 'port']),
            'usbDevices' => Device::query()->where('is_active', true)->orderBy('device_id')->get(['id', 'device_id']),
            'device' => $device->load(['activePairing.room', 'pairings' => fn ($query) => $query->with('room')->latest('paired_at')->latest('id')]),
            'rooms' => Room::query()->where('status', '!=', 'inactive')->with('activePairing.device:id,name')->orderBy('name')->get(),
            'command' => $device->accessCommands()->latest('issued_at')->latest('id')->first(),
            'target' => $target,
            'impact' => $target ? $registry->impact($device, $target) : null,
        ]);
    }

    public function pair(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
        ], [
            'room_id.required' => 'Pilih ruangan tujuan.',
        ]);
        abort_if(! $device->is_active, 422, 'Aktifkan perangkat sebelum memasangkannya.');

        $room = Room::query()->findOrFail($validated['room_id']);
        $impact = $registry->impact($device, $room);

        if (($impact['previousRoom'] || $impact['replacedDevice']) && ! $request->boolean('konfirmasi')) {
            return redirect()->route('admin.devices.show', [$device, 'ruang' => $room->id])
                ->with('peringatan', 'Tinjau dampak pemindahan sebelum melanjutkan.');
        }

        $invalidated = $registry->pair($device, $room);
        $changes = array_filter([
            $impact['previousRoom'] ? 'dipindahkan dari '.$impact['previousRoom']->name : null,
            $impact['replacedDevice'] ? 'menggantikan '.$impact['replacedDevice']->name : null,
            $invalidated ? $invalidated.' perintah tertunda dibatalkan' : null,
        ]);
        $logger->record($request->user(), 'device.paired', $device->name.' → '.$room->name, $device, description: $changes ? ucfirst(implode(', ', $changes)).'.' : null);

        return redirect()->route('admin.devices.show', $device)->with('sukses', 'Perangkat dipasangkan ke '.$room->name.'.');
    }

    public function unpair(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): RedirectResponse
    {
        $room = $device->activePairing()->with('room')->first()?->room;
        if (! $room) {
            return back()->with('peringatan', 'Perangkat tidak sedang dipasangkan.');
        }

        $registry->unpair($device);
        $logger->record($request->user(), 'device.unpaired', $device->name.' ← '.$room->name, $device);

        return back()->with('sukses', 'Pasangan dengan '.$room->name.' dilepas.');
    }

    public function deactivate(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): RedirectResponse
    {
        if ($device->is_active) {
            $registry->deactivate($device);
            $logger->record($request->user(), 'device.deactivated', $device->name.' ('.$device->device_id.')', $device);
        }

        return back()->with('sukses', 'Perangkat dinonaktifkan.');
    }

    public function destroy(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): RedirectResponse
    {
        $registry->delete($device, $request->user(), $logger);

        return redirect()->route('admin.devices.index')->with('sukses', 'Perangkat dihapus dari website. Cabut akun '.$device->mqtt_username.' di EMQX secara terpisah.');
    }

    public function activate(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): RedirectResponse
    {
        if (! $device->is_active) {
            $registry->activate($device);
            $logger->record($request->user(), 'device.reactivated', $device->name.' ('.$device->device_id.')', $device);
        }

        return back()->with('sukses', 'Perangkat diaktifkan kembali.');
    }

    public function rotateCredential(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): StreamedResponse|RedirectResponse
    {
        if (! $device->is_active) {
            return back()->with('peringatan', 'Aktifkan perangkat sebelum merotasi kredensial.');
        }

        $password = $registry->rotateCredential($device);
        $logger->record($request->user(), 'device.credential_rotated', $device->name.' ('.$device->device_id.')', $device);
        $content = implode("\r\n", [
            '# Kredensial MQTT perangkat. Simpan dengan aman dan perbarui akun di EMQX.',
            'device_id='.$device->device_id,
            'mqtt_client_id='.$device->mqtt_client_id,
            'mqtt_username='.$device->mqtt_username,
            'mqtt_password='.$password,
        ])."\r\n";

        return response()->streamDownload(
            function () use ($content): void {
                echo $content;
            },
            'kredensial-'.$device->device_id.'.txt',
            ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }

    private function devicePage(?string $status, string $search): LengthAwarePaginator
    {
        return $this->filtered($status)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->whereLike('name', $term)->orWhereLike('device_id', $term));
            })
            ->with('activePairing.room:id,name')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();
    }

    private function filtered(?string $status): Builder
    {
        $query = Device::query();

        match ($status) {
            'terhubung' => $query->connected(),
            'terputus' => $query->disconnected(),
            'belum-dipasangkan' => $query->unpaired(),
            'nonaktif' => $query->where('is_active', false),
            default => null,
        };

        return $query;
    }
}
