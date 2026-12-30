<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessLog extends Model
{
    public const EVENT_TYPES = [
        'scheduled_use' => 'Penggunaan terjadwal',
        'enter_request' => 'Akses Enter keypad',
        'code_request' => 'Verifikasi kode akses',
        'temp_grant' => 'Permintaan kode sementara',
        'manual_unlock' => 'Buka kunci manual',
        'sensor_open' => 'Sensor pintu terbuka',
        'sensor_closed' => 'Sensor pintu tertutup',
        'device_ack' => 'Konfirmasi perangkat',
        'incident_opened' => 'Insiden pintu terbuka',
        'incident_resolved' => 'Insiden diselesaikan',
        'access_revoked' => 'Akses dibatalkan/dicabut',
    ];

    protected $fillable = [
        'room_id', 'reservation_id', 'device_id', 'actor_id',
        'event_type', 'decision', 'reason', 'request_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function eventTypeLabel(): string
    {
        return self::EVENT_TYPES[$this->event_type] ?? $this->event_type;
    }

    public function decisionLabel(): string
    {
        return match ($this->decision) {
            'allowed', 'granted', 'published', 'executed', 'accepted', 'ok', 'resolved' => 'Berhasil',
            'denied', 'rejected', 'failed', 'expired', 'invalidated' => 'Ditolak / Gagal',
            'timeout', 'uncertain', 'open' => 'Perlu Perhatian',
            'closed' => 'Tertutup',
            default => ucfirst($this->decision),
        };
    }
}
