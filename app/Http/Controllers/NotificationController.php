<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->status === 'approved', 403);

        $notifications = $request->user()->notifications()->latest()->paginate(20);
        $unreadCount = $request->user()->unreadNotifications()->count();

        return view('notifications.index', compact('notifications', 'unreadCount'));
    }

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved', 403);

        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        if (!$item->read_at) {
            $item->markAsRead();
        }

        $url = $item->data['url'] ?? route('notifications.index');
        $allowed = str_starts_with($url, '/') && !str_starts_with($url, '//');

        return redirect($allowed ? $url : route('notifications.index'));
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved', 403);
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi telah ditandai dibaca.');
    }
}
