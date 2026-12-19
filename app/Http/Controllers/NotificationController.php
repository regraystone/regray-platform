<?php

namespace App\Http\Controllers;

use App\Http\Presenters\NotificationPresenter;
use App\Models\EmailPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    private const int PAGE = 20;

    /** The kinds of notices each tab shows. */
    private const array TABS = [
        'quotations' => ['quotation.%', 'reminder.quotation'],
        'visits' => ['visit.%', 'site_visit.%', 'reminder.visit', 'reminder.approval', 'reminder.attendance'],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), ['unread', 'quotations', 'visits'], true) ? (string) $request->query('tab') : 'all';
        $show = max(self::PAGE, min(500, $request->integer('show', self::PAGE)));
        $notices = $this->tab($user, $tab);

        return Inertia::render('staff/notifications', [
            'tab' => $tab,
            'counts' => ['all' => $user->notifications()->count(), 'unread' => $user->unreadNotifications()->count()],
            'total' => $notices->clone()->count(),
            'list' => $notices->limit($show)->get()->map(fn (DatabaseNotification $notice): array => NotificationPresenter::row($notice)),
            'email' => ['address' => $user->email, 'on' => $user->wantsEmail()],
        ]);
    }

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

    /** The "Email me about new messages and updates" switch. */
    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);

        $request->user()->emailPreferences()->create([
            'is_on' => (bool) $data['on'],
            'source' => EmailPreference::SOURCE_SETTINGS,
            'ip_address' => $request->ip(),
            'changed_at' => now(),
        ]);

        return back();
    }

    /** @return MorphMany<DatabaseNotification, User> */
    private function tab(User $user, string $tab): MorphMany
    {
        $notices = $user->notifications();

        if ($tab === 'unread') {
            $notices->whereNull('read_at');
        }

        if (isset(self::TABS[$tab])) {
            $notices->where(function ($query) use ($tab): void {
                foreach (self::TABS[$tab] as $kind) {
                    $query->orWhereLike('type', $kind);
                }
            });
        }

        return $notices;
    }
}
