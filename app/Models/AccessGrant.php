<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccessGrant extends Model
{
    protected $fillable = [
        'room_id', 'reservation_id', 'user_id', 'type', 'starts_at',
        'ends_at', 'totp_secret_encrypted', 'status',
    ];

    protected $hidden = ['totp_secret_encrypted'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'totp_secret_encrypted' => 'encrypted',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function consumedPeriods(): HasMany
    {
        return $this->hasMany(ConsumedCodePeriod::class);
    }

    public function isActiveAt(?CarbonInterface $moment = null): bool
    {
        $moment = ($moment ?? now('UTC'))->copy()->utc();

        return $this->status === 'active'
            && $this->starts_at->lte($moment)
            && $this->ends_at->gt($moment);
    }
}
