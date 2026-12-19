<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Opens what a notification is about, and marks it read. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $row = $request->user()->notifications()->findOrFail($notification);
        $row->markAsRead();

        return redirect()->to($row->data['url'] ?? route('dashboard', absolute: false));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
