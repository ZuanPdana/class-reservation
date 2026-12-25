<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Services\LocalTime;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationCancelled extends Notification
{
    public function __construct(
        public Reservation $reservation,
        public string $reason,
        public string $actorName,
    ) {}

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
            ->subject('Reservasi '.$this->reservation->reference.' dibatalkan')
            ->greeting('Halo, '.$notifiable->name)
            ->line('Reservasi '.$this->reservation->room->name.' pada '.LocalTime::date($this->reservation->starts_at).' ('.LocalTime::range($this->reservation->starts_at, $this->reservation->ends_at).') telah dibatalkan oleh '.$this->actorName.'.')
            ->line('Alasan: '.$this->reason)
            ->action('Lihat Reservasi', route('reservations.show', $this->reservation))
            ->salutation('Salam, '.config('app.name'));
    }

    /**
     * @return array{title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        $url = match ($notifiable->role ?? null) {
            'Admin' => route('admin.reservations.show', $this->reservation, false),
            'Pengelola' => route('manager.reservations.show', $this->reservation, false),
            default => route('reservations.show', $this->reservation, false),
        };

        return [
            'title' => 'Reservasi '.$this->reservation->reference.' dibatalkan',
            'message' => $this->reservation->room->name.' · '.$this->reason,
            'url' => $url,
        ];
    }
}
