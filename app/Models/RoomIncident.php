<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomIncident extends Model
{
    protected $fillable = [
        'room_id', 'reservation_id', 'type', 'status',
        'opened_at', 'slot_ends_at', 'last_event_at', 'resolved_at',
        'resolved_event_id', 'description',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'slot_ends_at' => 'datetime',
            'last_event_at' => 'datetime',
            'resolved_at' => 'datetime',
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

    public function elapsedSeconds(): int
    {
        $end = $this->resolved_at ?? now('UTC');
        $start = $this->slot_ends_at ?? $this->opened_at;

        return max(0, (int) $start->diffInSeconds($end, false));
    }

    public function elapsedLabel(): string
    {
        $seconds = $this->elapsedSeconds();
        if ($seconds < 60) {
            return $seconds.' detik';
        }
        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return $minutes.' menit';
        }
        $hours = intdiv($minutes, 60);
        $remMinutes = $minutes % 60;

        return $remMinutes > 0 ? $hours.' jam '.$remMinutes.' menit' : $hours.' jam';
    }
}
