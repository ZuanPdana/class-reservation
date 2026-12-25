<?php

namespace App\Observers;

use App\Models\Reservation;
use App\Services\ReservationSchedulePublisher;

class ReservationObserver
{
    public function __construct(private ReservationSchedulePublisher $publisher) {}

    public function created(Reservation $reservation): void
    {
        $this->publisher->afterCommit([(int) $reservation->room_id]);
    }

    public function updated(Reservation $reservation): void
    {
        if ($reservation->wasChanged(['room_id', 'starts_at', 'ends_at', 'status'])) {
            $this->publisher->afterCommit([
                (int) $reservation->getOriginal('room_id'),
                (int) $reservation->room_id,
            ]);
        }
    }

    public function deleted(Reservation $reservation): void
    {
        $this->publisher->afterCommit([(int) $reservation->room_id]);
    }
}
