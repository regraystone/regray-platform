<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Presenters\NotificationPresenter;
use App\Models\Quotation;
use App\Models\User;
use App\Queries\AccountingWork;
use App\Queries\AdminWork;
use App\Queries\ApprovalWork;
use App\Queries\DraftsmanWork;
use App\Queries\InstallationWork;
use App\Queries\MarketingWork;
use App\Queries\OperationsWork;
use App\Queries\ProjectWork;
use App\Queries\RecordsWork;
use App\Queries\SalesWork;
use App\Queries\SupplyWork;
use App\Queries\UnreadChats;
use App\Services\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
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
            // The Administrator's file limits, checked in the browser before a file is sent.
            'uploads' => fn (): ?array => $request->user() === null ? null : [
                'files' => PrivateFiles::maxFiles(),
                'at_once' => PrivateFiles::mostAtOnce(),
                'file_mb' => intdiv(PrivateFiles::largestKilobytes(), 1024),
                'total_mb' => intdiv(PrivateFiles::maxTotalBytes(), 1024 * 1024),
            ],
            // The same for a client, on their own pages.
            'client' => fn (): ?array => $request->routeIs('client.*') && $request->user()?->isStaff() === false
                ? ['role' => 'Client', 'approves' => false, 'counts' => [], ...self::bell($request->user())]
                : null,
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

        $role = Role::tryFrom((string) $user->getRoleNames()->first())?->label();

        // The menu shows only what they may open.
        $can = array_values(array_filter(array_column(Permission::cases(), 'value'), fn (string $permission): bool => $user->can($permission)));

        // Nothing of the business shows before two-factor is on, as in EnsureTwoFactorIsOn.
        if ($user->mustSetUpTwoFactor()) {
            return ['role' => $role, 'can' => $can, 'approves' => false, 'counts' => [], 'unread_notices' => 0, 'notices' => []];
        }

        $approves = $user->can('viewWaiting', Quotation::class);

        return [
            'role' => $role,
            'can' => $can,
            // The owner, and whoever is their backup today.
            'approves' => $approves,
            'counts' => [
                ...match (true) {
                    $user->isAdministrator() => app(AdminWork::class)->counts($user),
                    $user->can(Permission::LeadsClaim->value) => app(MarketingWork::class)->counts($user),
                    $user->can(Permission::QuotationsSubmit->value) => app(SalesWork::class)->counts($user),
                    $user->can(Permission::PaymentsManage->value) => app(AccountingWork::class)->counts($user),
                    $user->can(Permission::OrdersVerify->value) => app(RecordsWork::class)->counts($user),
                    $user->can(Permission::JobOrdersCreate->value) => app(OperationsWork::class)->counts($user),
                    $user->can(Permission::InstallersAssign->value) => app(InstallationWork::class)->counts($user),
                    $user->can(Permission::MaterialsRelease->value) => app(SupplyWork::class)->counts($user),
                    $user->can(Permission::SchedulesManage->value) => app(ProjectWork::class)->counts($user),
                    $user->hasRole(Role::Draftsman->value) => app(DraftsmanWork::class)->counts($user),
                    default => ['inbox' => app(UnreadChats::class)->total($user)],
                },
                // The Administrator's count of approvals, of every kind, comes from AdminWork.
                ...($approves && ! $user->isAdministrator() ? ['approvals' => app(ApprovalWork::class)->count($user)] : []),
            ],
            ...self::bell($user),
        ];
    }

    /** @return array{unread_notices: int, notices: Collection<int, array{id: string, title: string, body: string, when: string, unread: bool}>} */
    private static function bell(User $user): array
    {
        return [
            'unread_notices' => $user->unreadNotifications()->count(),
            'notices' => $user->notifications()->limit(15)->get()->toBase()->map(fn (DatabaseNotification $notice): array => NotificationPresenter::bell($notice)),
        ];
    }
}
