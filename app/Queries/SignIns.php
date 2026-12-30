<?php

namespace App\Queries;

use App\Http\Presenters\AuditPresenter;
use App\Models\FailedSignIn;
use App\Models\User;
use App\Support\Device;
use App\Support\LocalTime;
use App\Support\Paging;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as Eloquent;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who is signed in, and the sign-ins that were refused.
 *
 * The devices come from the sessions table, so SESSION_DRIVER must be
 * "database". With another driver the table stays empty: the page then says it
 * cannot list anyone, and nobody can be signed out from it.
 */
class SignIns
{
    private const int SIZE = 10;

    /** Where a session keeps the moment its person signed in. */
    public const string SIGNED_IN_AT = 'signed_in_at';

    public static function isKept(): bool
    {
        return config('session.driver') === 'database';
    }

    /** The sessions that still count. An older one is refused, and removed later. */
    public static function open(): Builder
    {
        return DB::table('sessions')->whereNotNull('sessions.user_id')
            ->where('sessions.last_activity', '>=', now()->subMinutes(config()->integer('session.lifetime'))->getTimestamp());
    }

    /** Names a session on a page without giving away its id. */
    public static function key(string $id): string
    {
        return hash('sha256', $id);
    }

    /**
     * @param  array{q: string, person: string|null, sort: string}  $filters
     * @param  string  $current  The session of the one who looks.
     * @return array{paging: array{page: int, last: int, from: int|null, to: int|null, total: int}, rows: list<array<string, mixed>>}
     */
    public function devices(array $filters, string $current): array
    {
        $query = self::open()->join('users', 'users.id', '=', 'sessions.user_id')
            ->when($filters['q'] !== '', fn (Builder $query) => $query->whereAny(['users.name', 'users.email'], 'ilike', self::like($filters['q'])))
            ->when($filters['person'] !== null, fn (Builder $query) => $query->whereIn('sessions.user_id', self::staff()->select('users.id'), not: $filters['person'] === 'clients'));
        $total = $query->clone()->count();
        $page = min(Paginator::resolveCurrentPage(), max(1, (int) ceil($total / self::SIZE)));

        $sessions = $query
            ->when($filters['sort'] === 'name', fn (Builder $query) => $query->orderBy('users.name'))
            ->orderByDesc('sessions.last_activity')->orderBy('sessions.id')
            ->forPage($page, self::SIZE)
            ->get(['sessions.id', 'sessions.user_id', 'sessions.ip_address', 'sessions.user_agent', 'sessions.last_activity', 'sessions.payload']);
        $people = User::query()->with('roles')->findMany($sessions->pluck('user_id'))->keyBy('id');
        /** @var Collection<int, Collection<int, stdClass>> $all */
        $all = self::open()->whereIn('user_id', $people->keys())->orderByDesc('last_activity')->get(['id', 'user_id', 'user_agent', 'last_activity'])->groupBy('user_id');

        return [
            'paging' => Paging::present(new LengthAwarePaginator($sessions, $total, self::SIZE, $page)),
            'rows' => array_values($sessions->map(function (stdClass $session) use ($people, $all, $current): array {
                /** @var User $person */
                $person = $people[$session->user_id];

                return [
                    'key' => self::key($session->id),
                    'user_id' => $person->id,
                    'name' => $person->name,
                    'role' => AuditPresenter::role($person->getRoleNames()->first()),
                    'device' => Device::name($session->user_agent),
                    'ip' => $session->ip_address,
                    'signed_in' => self::signedIn($session->payload),
                    'active' => $session->id === $current ? 'This device' : self::active($session->last_activity),
                    'current' => $session->id === $current,
                    'others' => array_values($all[$session->user_id]->where('id', '!=', $session->id)
                        ->map(fn (stdClass $other): string => Device::name($other->user_agent).', '.($other->id === $current ? 'this device' : self::active($other->last_activity)))->all()),
                ];
            })->all()),
        ];
    }

    /**
     * @param  array{q: string, person: string|null, sort: string}  $filters
     * @return array{paging: array{page: int, last: int, from: int|null, to: int|null, total: int}, rows: list<array<string, mixed>>}
     */
    public function failed(array $filters): array
    {
        $rows = Paging::of(FailedSignIn::query()->with('user.roles')
            ->when($filters['q'] !== '', fn (Eloquent $query) => $query->where(fn (Eloquent $any) => $any
                ->where('email', 'ilike', self::like($filters['q']))
                ->orWhereHas('user', fn (Eloquent $user) => $user->whereAny(['name', 'email'], 'ilike', self::like($filters['q'])))))
            ->when($filters['person'] !== null, fn (Eloquent $query) => $query->whereNotNull('user_id')->whereIn('user_id', self::staff()->select('users.id'), not: $filters['person'] === 'clients'))
            // By the name shown, so an unknown email sorts among the names.
            ->when($filters['sort'] === 'name', fn (Eloquent $query) => $query->orderByRaw('coalesce((select name from users where users.id = failed_sign_ins.user_id), email)'))
            ->latest('created_at')->latest('id'));

        return [
            'paging' => Paging::present($rows),
            'rows' => array_values($rows->getCollection()->map(fn (FailedSignIn $row): array => [
                'id' => $row->id,
                'name' => $row->user->name ?? $row->email ?? 'Not an email address',
                'role' => $row->user === null ? 'No account' : AuditPresenter::role($row->user->getRoleNames()->first()),
                'why' => match (true) {
                    $row->is_code => 'Wrong code',
                    $row->user === null => 'No account has this email',
                    default => 'Wrong password',
                },
                'device' => Device::name($row->user_agent),
                'ip' => $row->ip_address,
                'when' => LocalTime::from($row->created_at)->format('M j, Y, g:i A'),
            ])->all()),
        ];
    }

    /** @return Eloquent<User> */
    private static function staff(): Eloquent
    {
        return User::query()->whereHas('roles', fn (Eloquent $role) => $role->where('name', '!=', 'client'));
    }

    private static function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    /** "2 min ago" today, then "Dec 27". */
    private static function active(int $at): string
    {
        $time = CarbonImmutable::createFromTimestamp($at);
        $minutes = (int) $time->diffInMinutes(now());

        return match (true) {
            LocalTime::since($time) !== 'today' => LocalTime::shortDay($time),
            $minutes < 1 => 'Just now',
            $minutes < 60 => "{$minutes} min ago",
            default => intdiv($minutes, 60).(intdiv($minutes, 60) === 1 ? ' hour ago' : ' hours ago'),
        };
    }

    /** Null for a session from before this was kept, or an encrypted one. Nothing else of the session is read. */
    private static function signedIn(string $payload): ?string
    {
        $at = json_decode((string) base64_decode($payload), true)[self::SIGNED_IN_AT] ?? null;

        return is_int($at) ? LocalTime::from(CarbonImmutable::createFromTimestamp($at))->format('M j, Y, g:i A') : null;
    }
}
