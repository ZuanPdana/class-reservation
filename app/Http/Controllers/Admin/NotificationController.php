<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Personal notifications. Reading one never resolves the underlying issue. */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.notifications', [
            'notifications' => $request->user()->notifications()->paginate(20),
            'hasUnread' => $request->user()->unreadNotifications()->exists(),
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->findOrFail($notification);
        $item->markAsRead();

        $url = (string) ($item->data['url'] ?? '');
        // Only follow paths inside this application.
        if (! Str::startsWith($url, '/') || Str::startsWith($url, '//') || Str::contains($url, '\\')) {
            return back();
        }

        return redirect($url);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('sukses', 'Semua notifikasi ditandai dibaca.');
    }
}
