<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class CategoryAccessChanged extends Notification
{
    /**
     * @param  array<int, string>  $added
     * @param  array<int, string>  $removed
     */
    public function __construct(
        public array $added,
        public array $removed,
        public string $managerName,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        $parts = [];
        if ($this->added !== []) {
            $parts[] = 'Ditambahkan: '.implode(', ', $this->added);
        }
        if ($this->removed !== []) {
            $parts[] = 'Dicabut: '.implode(', ', $this->removed);
        }

        return [
            'title' => 'Hak akses kategori ruang diperbarui',
            'message' => implode('. ', $parts).' oleh '.$this->managerName.'.',
            'url' => route('rooms.index', absolute: false),
        ];
    }
}
