<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /** 通知を新しい順で表示する。 */
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('notifications.index', ['notifications' => $notifications]);
    }

    /** 本人の通知を既読にする。 */
    public function read(Request $request, string $notification): RedirectResponse
    {
        $userNotification = $request->user()->notifications()->findOrFail($notification);
        $userNotification->markAsRead();

        return redirect()->route('notifications.index')->with('success', '通知を既読にしました。');
    }
}
