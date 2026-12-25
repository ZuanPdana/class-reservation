<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Services\LocalTime;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationConfirmed extends Notification
{
    public function __construct(public Reservation $reservation) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reservasi '.$this->reservation->reference.' dikonfirmasi')
            ->greeting('Halo, '.$notifiable->name)
            ->line('Reservasi ruang Anda sudah dikonfirmasi.')
            ->line($this->summary())
            ->action('Lihat Reservasi', route('reservations.show', $this->reservation))
            ->salutation('Salam, '.config('app.name'));
    }

    /**
     * @return array{title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Reservasi '.$this->reservation->reference.' dikonfirmasi',
            'message' => $this->summary(),
            'url' => route('reservations.show', $this->reservation, false),
        ];
    }

    private function summary(): string
    {
        return $this->reservation->room->name.' · '
            .LocalTime::date($this->reservation->starts_at).' · '
            .LocalTime::range($this->reservation->starts_at, $this->reservation->ends_at);
    }
}
