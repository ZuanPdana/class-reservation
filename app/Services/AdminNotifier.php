<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AdminAlert;
use Illuminate\Support\Facades\Notification;

class AdminNotifier
{
    /**
     * Notifies active Admins. An Admin who still has an unread alert for the same
     * event key is skipped, so repeated events do not pile up.
     */
    public function notify(string $key, string $title, string $message, string $url): void
    {
        $admins = User::query()
            ->where('role', 'Admin')
            ->where('is_active', true)
            ->whereDoesntHave('unreadNotifications', fn ($query) => $query->where('data->key', $key))
            ->get();

        Notification::send($admins, new AdminAlert($key, $title, $message, $url));
    }
}
