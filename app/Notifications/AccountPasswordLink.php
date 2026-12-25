<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountPasswordLink extends Notification
{
    public function __construct(#[\SensitiveParameter] public string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('Atur kata sandi akun '.config('app.name'))
            ->greeting('Halo, '.$notifiable->name)
            ->line('Gunakan tombol berikut untuk mengatur kata sandi akun Anda.')
            ->action('Atur Kata Sandi', $url)
            ->line('Tautan berlaku selama '.config('auth.passwords.users.expire').' menit. Abaikan surel ini jika Anda tidak memintanya.')
            ->salutation('Salam, '.config('app.name'));
    }
}
