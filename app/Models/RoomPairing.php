<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomPairing extends Model
{
    protected $fillable = [
        'room_id', 'device_id', 'pairing_revision', 'paired_at', 'unpaired_at',
    ];

    protected function casts(): array
    {
        return [
            'paired_at' => 'datetime',
            'unpaired_at' => 'datetime',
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
}
