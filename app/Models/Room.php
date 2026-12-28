<?php

namespace App\Models;

use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'category_id', 'building', 'floor', 'room_number',
        'location', 'capacity', 'status', 'description', 'access_mode',
        'booking_window_days', 'minimum_notice_minutes', 'cutoff_minutes',
        'max_duration_minutes', 'daily_booking_limit', 'door_grace_seconds',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'booking_window_days' => 'integer',
            'minimum_notice_minutes' => 'integer',
            'cutoff_minutes' => 'integer',
            'max_duration_minutes' => 'integer',
            'daily_booking_limit' => 'integer',
            'door_grace_seconds' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'room_managers')->withTimestamps();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function activePairing(): HasOne
    {
        return $this->hasOne(RoomPairing::class)->whereNull('unpaired_at');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(RoomIncident::class);
    }

    public function operatingHours(): HasMany
    {
        return $this->hasMany(OperatingHour::class);
    }

    public function scheduleExceptions(): HasMany
    {
        return $this->hasMany(ScheduleException::class);
    }
}
