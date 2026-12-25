<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class AdminAlert extends Notification
{
    public function __construct(
        public string $key,
        public string $title,
        public string $message,
        public string $url,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{key: string, title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
