<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ConversationType;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\Conversation;
use App\Models\EmailPreference;
use App\Models\InquiryStaff;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * The Administrator's staff accounts. A new account and a reset one get a random
 * password, shown to the Administrator once, and their user chooses their own first. A deactivated account
 * loses access at once and keeps its history; it is never deleted.
 */
class StaffAccounts
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ConversationService $chats,
    ) {}

    /** @param  array{name: string, email: string, phone: string|null, role: Role}  $details */
    public function create(User $by, array $details, #[SensitiveParameter] string $password): User
    {
        return DB::transaction(function () use ($by, $details, $password): User {
            $user = User::create([
                'name' => $details['name'],
                'email' => $details['email'],
                'password' => $password,
            ]);
            $user->assignRole($details['role']->value);
            $user->profile()->create([
                'phone' => $details['phone'] === null ? null : PhoneNumber::normalize($details['phone']),
                'must_change_password' => true,
            ]);
            // Staff hear of their work by email until they turn it off.
            $user->emailPreferences()->create([
                'is_on' => true,
                'source' => EmailPreference::SOURCE_REGISTRATION,
                'changed_at' => Date::now(),
            ]);

            $this->audit->record($by, 'account.created', $user, [
                'name' => [null, $user->name],
                'email' => [null, $user->email],
                'role' => [null, $details['role']->value],
            ]);

            return $user;
        });
    }

    /** @param  array{name: string, email: string, phone: string|null, role: Role}  $details */
    public function update(User $by, User $user, array $details): void
    {
        DB::transaction(function () use ($by, $user, $details): void {
            $this->lock($user);
            $role = $this->roleOf($user);

            if ($role === Role::Administrator && $details['role'] !== Role::Administrator) {
                $this->keepAnAdministrator($user, 'You cannot change the role of the last active Administrator.');
            }

            $phone = $details['phone'] === null ? null : PhoneNumber::normalize($details['phone']);
            $changes = array_filter([
                'name' => [$user->name, $details['name']],
                'email' => [$user->email, $details['email']],
                'phone' => [$user->profile?->phone, $phone],
                'role' => [$role?->value, $details['role']->value],
            ], fn (array $pair): bool => $pair[0] !== $pair[1]);

            if ($changes === []) {
                return;
            }

            // Their work stays with the old role, where they could not open it any more.
            if (isset($changes['role'])) {
                $this->needsNoOpenWork($user);
            }

            $emailChanged = isset($changes['email']);
            $user->forceFill([
                'name' => $details['name'],
                'email' => $details['email'],
                // A new address is checked again before email goes to it.
                ...($emailChanged ? ['email_verified_at' => null] : []),
            ])->save();
            $user->profile()->updateOrCreate([], ['phone' => $phone]);

            if (isset($changes['role'])) {
                $user->syncRoles([$details['role']->value]);

                // The Administrator can do every team's work, so stays in the chats of theirs.
                if ($details['role'] !== Role::Administrator) {
                    $this->leaveWorkChats($user);
                }
            }

            $this->audit->record($by, 'account.updated', $user, $changes);
        });
    }

    /** A new password, which they must change when they next sign in. */
    public function resetPassword(User $by, User $user, #[SensitiveParameter] string $password): void
    {
        // It signs them out everywhere, so they would never see their own new password.
        if ($user->is($by)) {
            throw new ActionBlocked('Change your own password in Account & Security.');
        }

        DB::transaction(function () use ($by, $user, $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => null])->save();
            $user->profile()->updateOrCreate([], ['must_change_password' => true]);
            $this->signOutEverywhere($user);
            $this->audit->record($by, 'account.password_reset', $user);
        });
    }

    /** For someone who lost their phone and recovery codes. A role that needs two-factor sets it up again first. */
    public function turnOffTwoFactor(User $by, User $user): void
    {
        if ($user->is($by)) {
            throw new ActionBlocked('Change your own two-factor in Account & Security.');
        }

        DB::transaction(function () use ($by, $user): void {
            $this->lock($user);

            if (! $user->hasEnabledTwoFactorAuthentication()) {
                throw new ActionBlocked("{$user->name} does not have two-factor on.");
            }

            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => null,
            ])->save();
            $this->signOutEverywhere($user);
            $this->audit->record($by, 'account.two_factor_off', $user);
        });
    }

    public function deactivate(User $by, User $user, string $reason): void
    {
        DB::transaction(function () use ($by, $user, $reason): void {
            if ($user->is($by)) {
                throw new ActionBlocked('You cannot deactivate your own account. Another Administrator can.');
            }

            $this->lock($user);

            if ($this->roleOf($user) === Role::Administrator) {
                $this->keepAnAdministrator($user, 'You cannot deactivate the last active Administrator.');
            }

            if ($user->profile?->deactivated_at !== null) {
                return;
            }

            $this->needsNoOpenWork($user);

            // Not set to be deleted: only a client closing their own account is.
            $user->profile()->updateOrCreate([], ['deactivated_at' => Date::now(), 'delete_after' => null]);
            $user->forceFill(['remember_token' => null])->save();
            $this->signOutEverywhere($user);
            $this->audit->record($by, 'account.deactivated', $user, [], $reason);
        });
    }

    public function reactivate(User $by, User $user): void
    {
        DB::transaction(function () use ($by, $user): void {
            $this->lock($user);

            if ($user->profile?->deactivated_at === null) {
                return;
            }

            $user->profile->update(['deactivated_at' => null, 'delete_after' => null]);
            $this->audit->record($by, 'account.reactivated', $user);
        });
    }

    /**
     * The open inquiries, leads and showroom visits to come that each
     * person looks after. A lead counts even after it is decided, since its
     * owner still answers the client's chat. Someone else must have it all
     * before the account is deactivated or changes role.
     *
     * @param  list<int>  $ids
     * @return array{inquiries: array<int, int>, leads: array<int, int>, visits: array<int, int>}
     */
    public static function openWork(array $ids): array
    {
        return [
            'inquiries' => InquiryStaff::query()->whereNull('removed_at')->whereIn('user_id', $ids)
                ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->whereIn('status', InquiryStatus::open()))
                ->groupBy('user_id')->selectRaw('user_id, count(distinct inquiry_id) as total')->pluck('total', 'user_id')->all(),
            'leads' => Lead::query()->whereIn('owner_id', $ids)
                ->groupBy('owner_id')->selectRaw('owner_id, count(*) as total')->pluck('total', 'owner_id')->all(),
            'visits' => ShowroomBooking::query()->whereIn('status', BookingStatus::upcoming())->where('starts_at', '>', Date::now())->whereIn('sales_id', $ids)
                ->groupBy('sales_id')->selectRaw('sales_id, count(*) as total')->pluck('total', 'sales_id')->all(),
        ];
    }

    /** What a new or reset account signs in with, once. Without letters and digits that look alike, as it may be read aloud. */
    public static function newPassword(): string
    {
        return strtr(Str::password(12, symbols: false), '0O1lI', '2P3mK');
    }

    public function roleOf(User $user): ?Role
    {
        return Role::tryFrom((string) $user->getRoleNames()->first());
    }

    /**
     * The account and every Administrator, always in the same order: two
     * Administrators cannot remove each other at once.
     */
    private function lock(User $user): void
    {
        User::query()->whereKey($user->id)->orWhereHas('roles', fn (Builder $role) => $role->where('name', Role::Administrator->value))
            ->orderBy('id')->lockForUpdate()->get(['id']);
        $user->refresh();
    }

    /** Someone must always be able to manage the system. */
    private function keepAnAdministrator(User $user, string $message): void
    {
        if (User::role(Role::Administrator->value)->active()->whereKeyNot($user->id)->doesntExist()) {
            throw new ActionBlocked($message);
        }
    }

    private function needsNoOpenWork(User $user): void
    {
        $work = self::openWork([$user->id]);

        foreach (['open inquiry' => $work['inquiries'][$user->id] ?? 0, 'lead' => $work['leads'][$user->id] ?? 0, 'showroom visit' => $work['visits'][$user->id] ?? 0] as $what => $count) {
            if ($count > 0) {
                throw new ActionBlocked("{$user->name} still has {$count} ".Str::plural($what, $count).'. Give them to someone else first.');
            }
        }
    }

    /** The chats with clients belong to the old role. Direct chats with colleagues stay. */
    private function leaveWorkChats(User $user): void
    {
        Conversation::query()->where('type', '!=', ConversationType::Staff)
            ->whereHas('members', fn (Builder $member) => $member->where('user_id', $user->id))
            ->get()
            ->each(fn (Conversation $chat) => $this->chats->removeMember($chat, $user->id));
    }

    private function signOutEverywhere(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
