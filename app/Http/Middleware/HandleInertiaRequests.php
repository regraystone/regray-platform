<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Queries\MarketingWork;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'staff' => fn (): ?array => $this->staff($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * What the staff pages' menu and bell need. Null for clients and guests.
     *
     * @return array<string, mixed>|null
     */
    private function staff(?User $user): ?array
    {
        if ($user === null || ! $user->isStaff()) {
            return null;
        }

        return [
            'role' => Role::tryFrom((string) $user->getRoleNames()->first())?->label(),
            'counts' => $user->can(Permission::LeadsClaim->value) ? app(MarketingWork::class)->counts($user) : null,
            'unread_notices' => $user->unreadNotifications()->count(),
            'notices' => $user->notifications()->limit(15)->get()->map(fn (DatabaseNotification $notice): array => [
                'id' => $notice->id,
                'title' => $notice->data['title'] ?? '',
                'body' => $notice->data['body'] ?? '',
                'when' => $notice->created_at === null ? '' : LocalTime::ago($notice->created_at),
                'unread' => $notice->read_at === null,
            ]),
        ];
    }
}
