<?php

namespace App\Actions\Auth;

use App\Enums\LegalDocumentType;
use App\Models\EmailPreference;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Make a client account, with the records every sign-up keeps: the version of
 * the Terms they agreed to and their choice of update emails.
 */
class RegisterClient
{
    /**
     * @param  string  $source  How they signed up, such as TermsAcceptance::SOURCE_REGISTRATION.
     */
    public function handle(
        string $name,
        string $email,
        string $password,
        bool $marketingEmails,
        ?string $ipAddress,
        string $source,
        bool $emailVerified = false,
    ): User {
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        abort_if($terms === null, 503, 'The Terms & Conditions are not published yet.');

        return DB::transaction(function () use ($name, $email, $password, $marketingEmails, $ipAddress, $source, $emailVerified, $terms): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $now = Date::now();

            if ($emailVerified) {
                $user->forceFill(['email_verified_at' => $now])->save();
            }

            TermsAcceptance::create([
                'user_id' => $user->id,
                'legal_document_id' => $terms->id,
                'source' => $source,
                'ip_address' => $ipAddress,
                'accepted_at' => $now,
            ]);

            EmailPreference::create([
                'user_id' => $user->id,
                'is_on' => $marketingEmails,
                'source' => $source,
                'ip_address' => $ipAddress,
                'changed_at' => $now,
            ]);

            return $user;
        });
    }
}
