<?php

namespace App\Services;

use App\Exceptions\ActionBlocked;
use App\Models\User;
use App\Queries\SignIns;
use App\Support\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Signs someone out of one device or all of them, from the Sign-ins page. */
class SignOut
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  string  $current  The session of the one who asks, which always stays. */
    public function from(User $by, User $person, string $key, bool $everywhere, string $current): void
    {
        DB::transaction(function () use ($by, $person, $key, $everywhere, $current): void {
            $sessions = SignIns::open()->where('user_id', $person->id)->lockForUpdate()->get(['id', 'user_agent']);
            $picked = $sessions->first(fn (object $session): bool => hash_equals(SignIns::key($session->id), $key));

            if ($picked === null) {
                throw new ActionBlocked("{$person->name} is not signed in on that device any more.");
            }

            if ($picked->id === $current) {
                throw new ActionBlocked('This is the device you are using. Sign out from the menu instead.');
            }

            $leaving = ($everywhere ? $sessions : $sessions->where('id', $picked->id))->where('id', '!=', $current);
            DB::table('sessions')->whereIn('id', $leaving->pluck('id'))->delete();
            // "Remember me" would sign the device straight back in. The token is one for all the person's
            // devices: the others stay signed in, and ask for the password once their session ends.
            $person->forceFill(['remember_token' => Str::random(60)])->save();

            $this->audit->record($by, 'account.signed_out', $person, [
                'person' => [null, $person->name],
                'device' => [$leaving->map(fn (object $session): string => Device::name($session->user_agent))->implode(', '), null],
            ]);
        });
    }
}
