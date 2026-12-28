<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    protected $fillable = [
        'reference', 'room_id', 'owner_id', 'initiated_by', 'starts_at',
        'ends_at', 'status', 'access_mode', 'cancellation_reason',
        'cancelled_by', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /** Confirmed or completed bookings, the statuses that count toward usage. */
    #[Scope]
    protected function countable(Builder $query): void
    {
        $query->whereIn('status', ['confirmed', 'completed']);
    }

    #[Scope]
    protected function notCancelled(Builder $query): void
    {
        $query->where('status', '!=', 'cancelled');
    }

    /** Half-open overlap with [start, end). Both bounds must be UTC. */
    #[Scope]
    protected function overlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->where('starts_at', '<', $end->copy()->utc())
            ->where('ends_at', '>', $start->copy()->utc());
    }

    /** Valid bookings where start <= now < end. */
    #[Scope]
    protected function ongoing(Builder $query, ?CarbonInterface $moment = null): void
    {
        $moment = ($moment ?? now())->copy()->utc();

        $query->where('status', 'confirmed')
            ->where('starts_at', '<=', $moment)
            ->where('ends_at', '>', $moment);
    }

    public function stateLabel(?CarbonInterface $moment = null): string
    {
        $moment ??= now();

        return match (true) {
            $this->status === 'cancelled' => 'Dibatalkan',
            $this->status === 'completed', $this->ends_at->lte($moment) => 'Selesai',
            $this->starts_at->lte($moment) => 'Berlangsung',
            default => 'Dikonfirmasi',
        };
    }
}
