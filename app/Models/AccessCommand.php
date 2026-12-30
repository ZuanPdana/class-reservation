<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessCommand extends Model
{
    public const PENDING_STATUSES = ['waiting', 'published'];

    protected $fillable = [
        'command_id', 'room_id', 'device_id', 'access_grant_id', 'actor_id',
        'action', 'pairing_revision', 'status', 'broker_outcome', 'ack_status',
        'ack_reason', 'reason', 'request_id', 'issued_at', 'expires_at',
        'published_at', 'acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'pairing_revision' => 'integer',
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'published_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function brokerLabel(): string
    {
        return match ($this->broker_outcome) {
            'published' => 'Terkirim ke Broker',
            'failed' => 'Gagal Kirim ke Broker',
            default => match ($this->status) {
                'published' => 'Terkirim ke Broker',
                'invalidated' => 'Dibatalkan',
                'failed' => 'Gagal',
                default => 'Menunggu',
            },
        };
    }

    public function ackLabel(): string
    {
        if ($this->ack_status === 'executed') {
            return 'Dieksekusi Perangkat';
        }
        if ($this->ack_status === 'timeout' || (in_array($this->status, self::PENDING_STATUSES, true) && $this->expires_at->lte(now('UTC')))) {
            return 'Tidak Pasti / Waktu Habis';
        }
        if ($this->ack_status === 'accepted') {
            return 'Diterima Perangkat, Menunggu Eksekusi';
        }
        if ($this->ack_status === 'rejected') {
            return 'Ditolak Perangkat';
        }
        if ($this->ack_status === 'failed') {
            return 'Gagal di Perangkat';
        }
        if ($this->status === 'invalidated') {
            return 'Dibatalkan';
        }
        if ($this->status === 'failed') {
            return 'Gagal Kirim / Hasil Tidak Pasti';
        }

        return 'Menunggu Konfirmasi';
    }
}
