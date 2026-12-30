<?php

namespace App\Models;

use Database\Factories\ActivityLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    /** @use HasFactory<ActivityLogFactory> */
    use HasFactory;

    public const ACTIONS = [
        'account.created' => 'Membuat akun',
        'account.updated' => 'Mengubah akun',
        'account.deactivated' => 'Menonaktifkan akun',
        'account.reactivated' => 'Mengaktifkan kembali akun',
        'account.password_link' => 'Mengirim tautan atur kata sandi',
        'scope.updated' => 'Mengubah cakupan pengelola',
        'reservation.assisted' => 'Membuat reservasi untuk Penyewa',
        'device.registered' => 'Mendaftarkan perangkat',
        'device.provisioning' => 'Mengambil konfigurasi ESP32 untuk pemasangan',
        'device.configured' => 'Menyimpan konfigurasi ESP32-S3',
        'device.flashed' => 'Mengunggah firmware ESP32-S3',
        'device.paired' => 'Memasangkan perangkat',
        'device.unpaired' => 'Melepas pasangan perangkat',
        'device.deactivated' => 'Menonaktifkan perangkat',
        'device.deleted' => 'Menghapus perangkat',
        'device.reactivated' => 'Mengaktifkan perangkat',
        'device.credential_rotated' => 'Merotasi kredensial perangkat',
        'device.credential_generated' => 'Membuat kredensial perangkat',
        'device.credential_downloaded' => 'Mengunduh CSV kredensial perangkat',
        'broker.saved' => 'Menyimpan konfigurasi EMQX',
        'broker.tested' => 'Menguji koneksi EMQX',
        'report.replied' => 'Membalas laporan',
        'report.status_changed' => 'Mengubah status laporan',
        'report.created' => 'Membuat laporan',
        'room.created' => 'Menambahkan ruangan',
        'room.updated' => 'Mengubah ruangan',
        'room.archived' => 'Mengarsipkan ruangan',
        'room.deleted' => 'Menghapus ruangan',
        'room.schedule_updated' => 'Mengubah jadwal ruangan',
        'room.exception_saved' => 'Menyimpan pengecualian jadwal',
        'room.exception_deleted' => 'Menghapus pengecualian jadwal',
        'category.created' => 'Menambahkan kategori ruang',
        'category.updated' => 'Mengubah kategori ruang',
        'category.archived' => 'Mengarsipkan kategori ruang',
        'grant.updated' => 'Mengubah hak akses penyewa',
        'reservation.cancelled_by_manager' => 'Membatalkan reservasi (Pengelola)',
        'reservation.cancelled_by_owner' => 'Membatalkan reservasi sendiri',
        'reservation.finished_by_owner' => 'Mengakhiri reservasi sendiri',
        'reservation.finished_by_keypad' => 'Mengakhiri reservasi melalui keypad',
        'door.manual_unlock' => 'Buka kunci pintu manual',
        'access.temp_grant' => 'Meminta kode sementara',
    ];

    protected $fillable = [
        'actor_id', 'action', 'target_type', 'target_id', 'target_label',
        'outcome', 'description', 'properties',
    ];

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
