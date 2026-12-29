<?php

namespace App\Actions\Auth;

use App\Enums\LegalDocumentType;
use App\Models\Client;
use App\Models\EmailPreference;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ClientLinks;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Make a client account, with its client record and phone number, and the
 * records every sign-up keeps: the version of the Terms they agreed to and
 * their choice of update emails. A record Marketing already has with this phone
 * is left alone: only the Administrator links the two.
 */
class RegisterClient
{
    public function __construct(private readonly AuditLogger $audit, private readonly ClientLinks $links) {}

    /**
     * @param  string  $source  How they signed up, such as TermsAcceptance::SOURCE_REGISTRATION.
     */
    public function handle(
        string $name,
        string $email,
        string $phone,
        string $password,
        bool $marketingEmails,
        ?string $ipAddress,
        string $source,
        bool $emailVerified = false,
    ): User {
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        abort_if($terms === null, 503, 'The Terms & Conditions are not published yet.');

        return DB::transaction(function () use ($name, $email, $phone, $password, $marketingEmails, $ipAddress, $source, $emailVerified, $terms): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $now = Date::now();

            if ($emailVerified) {
                $user->forceFill(['email_verified_at' => $now])->save();
            }

            Client::create(['user_id' => $user->id, 'full_name' => $name])->savePhone($phone);

            $acceptance = TermsAcceptance::create([
                'user_id' => $user->id,
                'legal_document_id' => $terms->id,
                'source' => $source,
                'ip_address' => $ipAddress,
                'accepted_at' => $now,
            ]);

            $this->audit->record($user, 'account.terms_accepted', $acceptance);

            EmailPreference::create([
                'user_id' => $user->id,
                'is_on' => $marketingEmails,
                'source' => $source,
                'ip_address' => $ipAddress,
                'changed_at' => $now,
            ]);

            // A client Marketing already recorded is linked by the Administrator.
            $this->links->noticeAccount($user);

            return $user;
        });
    }
}
