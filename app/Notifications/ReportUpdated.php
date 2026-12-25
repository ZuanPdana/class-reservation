<?php

namespace App\Notifications;

use App\Models\Report;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReportUpdated extends Notification
{
    public function __construct(public Report $report, public ?string $reply = null, public ?string $actorLabel = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $actor = $this->actorLabel ?? 'Admin';
        $mail = (new MailMessage)
            ->subject('Pembaruan laporan '.$this->report->number())
            ->greeting('Halo, '.$notifiable->name)
            ->line('Laporan "'.$this->report->subject.'" sekarang berstatus '.$this->report->status.'.');

        if ($this->reply !== null) {
            $mail->line('Balasan '.$actor.':')->line($this->reply);
        }

        $mail->action('Lihat Laporan', $this->targetUrl($notifiable, true));

        return $mail->salutation('Salam, '.config('app.name'));
    }

    /**
     * @return array{title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Pembaruan laporan '.$this->report->number(),
            'message' => $this->reply ?? 'Status laporan: '.$this->report->status,
            'url' => $this->targetUrl($notifiable, false),
        ];
    }

    private function targetUrl(object $notifiable, bool $absolute): string
    {
        $role = $notifiable->role ?? null;

        return match (true) {
            $role === 'Admin' => route('admin.reports.show', $this->report, $absolute),
            $role === 'Pengelola' && (int) $this->report->recipient_id === (int) $notifiable->id => route('manager.reports.show', $this->report, $absolute),
            $role === 'Pengelola' && (int) $this->report->submitter_id === (int) $notifiable->id => route('manager.reports.submitted.show', $this->report, $absolute),
            $role === 'Penyewa' => route('tenant.reports.show', $this->report, $absolute),
            default => route('dashboard', absolute: $absolute),
        };
    }
}
