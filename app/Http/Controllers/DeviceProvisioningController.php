<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\ActivityLogger;
use App\Services\BrokerSettings;
use App\Services\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeviceProvisioningController extends Controller
{
    private const IMAGES = [
        'bootloader.bin' => 0,
        'partitions.bin' => 0x8000,
        'boot_app0.bin' => 0xE000,
        'firmware.bin' => 0x10000,
    ];

    private function checkTransport(Request $request, Device $device): void
    {
        abort_unless($device->is_active, 403);
        abort_unless($request->isSecure() || (app()->environment('local', 'testing')
            && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)), 403, 'Gunakan HTTPS.');
    }

    public function generate(Request $request, Device $device, DeviceRegistry $registry, ActivityLogger $logger): RedirectResponse
    {
        $this->checkTransport($request, $device);
        if (! $registry->generateCredential($device)) {
            return back()->with('peringatan', 'Kredensial tidak diubah. Gunakan Unduh CSV EMQX untuk mengambil kredensial yang sudah ada.');
        }

        $logger->record($request->user(), 'device.credential_generated', $device->device_id, $device);

        return redirect()->to(route('admin.devices.show', $device).'#security-title')
            ->with('sukses', 'Kredensial berhasil dibuat. Unduh CSV EMQX untuk mendaftarkan akun perangkat.');
    }

    public function download(Request $request, Device $device, ActivityLogger $logger): StreamedResponse|RedirectResponse
    {
        $this->checkTransport($request, $device);
        $password = $device->mqtt_password_encrypted;
        if (! $password) {
            return back()->with('peringatan', 'Buat kredensial perangkat terlebih dahulu.');
        }

        $logger->record($request->user(), 'device.credential_downloaded', $device->device_id, $device);

        return response()->streamDownload(function () use ($device, $password): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['username', 'password'], ',', '"', '', "\r\n");
            fputcsv($output, [$device->mqtt_username, $password], ',', '"', '', "\r\n");
            fclose($output);
        }, 'emqx-'.$device->device_id.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function firmware(Request $request, Device $device): BinaryFileResponse|JsonResponse
    {
        $this->checkTransport($request, $device);
        $file = $request->query('file');
        if ($file !== null) {
            abort_unless(is_string($file) && isset(self::IMAGES[$file]), 404);

            return response()->file(resource_path('firmware/'.$file), ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store']);
        }
        $images = [];
        foreach (self::IMAGES as $name => $address) {
            $path = resource_path('firmware/'.$name);
            abort_unless(is_file($path), 503, 'Firmware belum tersedia.');
            $images[] = ['file' => $name, 'address' => $address, 'sha256' => hash_file('sha256', $path)];
        }

        return response()->json($images)->header('Cache-Control', 'private, no-store');
    }

    public function settings(Request $request, Device $device, ActivityLogger $logger): JsonResponse
    {
        $this->checkTransport($request, $device);
        $pair = $device->activePairing;
        abort_unless($pair, 409, 'Pasangkan perangkat dengan ruangan terlebih dahulu.');
        $broker = BrokerSettings::current();
        abort_unless($broker->isConfigured() && $broker->scheme === 'tls', 409, 'Atur broker EMQX dengan TLS terlebih dahulu.');
        abort_unless($device->mqtt_password_encrypted, 409, 'Buat kredensial MQTT di bagian Kredensial dan aktivasi.');
        $logger->record($request->user(), 'device.provisioning', $device->name, $device);

        return response()->json([
            'device_id' => $device->device_id, 'room_id' => (int) $pair->room_id,
            'revision' => (int) $pair->pairing_revision, 'host' => $broker->host, 'port' => $broker->port,
            'username' => $device->mqtt_username, 'client_id' => $device->mqtt_client_id,
            'mqtt_password' => $device->mqtt_password_encrypted,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, Device $device): JsonResponse
    {
        $this->checkTransport($request, $device);
        $pair = $device->activePairing;
        $seen = Cache::get('esp32:presence:'.$device->id);
        $online = $pair && $device->isConnected() && $seen
            && $seen['room_id'] === (int) $pair->room_id && $seen['revision'] === (int) $pair->pairing_revision
            && hash_equals($seen['provisioning'], (string) $request->header('X-Provisioning-Id'));

        return response()->json(['online' => $online])->header('Cache-Control', 'private, no-store');
    }
}
