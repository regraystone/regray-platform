<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ApprovalBackup;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\User;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who approves while the owner is away. An owner has one backup at a time, and
 * can still approve themselves. Only the Administrator names or ends one.
 */
class ApprovalBackups
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The owner's backup, now or in the days ahead. */
    public function of(User $owner): ?ApprovalBackup
    {
        return ApprovalBackup::query()->notOver()->where('owner_id', $owner->id)->with('backup')->latest('id')->first();
    }

    /** Names a backup from one day up to and including another. It takes the place of the one before. */
    public function name(User $owner, User $backup, CarbonImmutable $from, CarbonImmutable $to, ?User $by = null): ApprovalBackup
    {
        return DB::transaction(function () use ($owner, $backup, $from, $to, $by): ApprovalBackup {
            User::query()->whereKey($owner->id)->lockForUpdate()->first();

            $before = $this->of($owner);
            $before?->update(['ends_at' => now()]);

            $named = ApprovalBackup::create([
                'owner_id' => $owner->id,
                'backup_id' => $backup->id,
                'starts_at' => $from->startOfDay()->max(LocalTime::now())->utc(),
                'ends_at' => $to->addDay()->startOfDay()->utc(),
            ]);
            $this->audit->record($by ?? $owner, 'backup.named', $named, [
                'backup' => [$before?->backup->name, $backup->name],
                'from' => [null, $from->format('Y-m-d')],
                'to' => [null, $to->format('Y-m-d')],
            ]);

            return $named;
        });
    }

    public function end(User $owner, ?User $by = null): void
    {
        DB::transaction(function () use ($owner, $by): void {
            User::query()->whereKey($owner->id)->lockForUpdate()->first();
            $named = $this->of($owner);

            if ($named !== null) {
                $named->update(['ends_at' => now()]);
                $this->audit->record($by ?? $owner, 'backup.ended', $named, ['backup' => [$named->backup->name, null]]);
            }
        });
    }

    /** Whether this person approves for an owner now. */
    public function standsIn(User $user): bool
    {
        return ApprovalBackup::query()->current()->where('backup_id', $user->id)->exists();
    }

    /** Nobody approves for the owner what they sent themselves. */
    public static function isTheirOwn(User $user, Quotation|Refund $work): bool
    {
        $by = $work instanceof Refund ? $work->requested_by : $work->created_by;
        $inquiry = $work instanceof Refund ? $work->quotation->inquiry : $work->inquiry;

        return $by === $user->id || ($inquiry->assigned(Role::Sales)?->is($user) ?? false);
    }

    /**
     * Who hears that a quotation or refund waits: each owner, or their backup
     * while there is one who can decide it.
     *
     * @return Collection<int, User>
     */
    public function approversOf(Quotation|Refund $work): Collection
    {
        $backups = ApprovalBackup::query()->current()
            ->whereHas('backup', fn ($user) => $user->active())
            ->with('backup')
            ->get()
            ->reject(fn (ApprovalBackup $named): bool => self::isTheirOwn($named->backup, $work))
            ->keyBy('owner_id');

        return User::role(Role::Owner->value)->active()->get()
            ->map(fn (User $owner): User => $backups->get($owner->id)->backup ?? $owner)
            ->unique('id')
            ->values();
    }
}
