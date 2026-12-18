<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\LegalDocumentType;
use App\Models\EmailPreference;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user, with a record of the Terms
     * version they agreed to and of their choice of update emails.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
            'marketing_emails' => ['nullable', 'boolean'],
        ], [
            'terms.accepted' => 'Please agree to the Terms & Conditions to sign up.',
        ])->validate();

        $terms = LegalDocument::current(LegalDocumentType::Terms);

        abort_if($terms === null, 503, 'The Terms & Conditions are not published yet.');

        return DB::transaction(function () use ($input, $terms) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $now = now();
            $ip = Request::ip();

            TermsAcceptance::create([
                'user_id' => $user->id,
                'legal_document_id' => $terms->id,
                'source' => TermsAcceptance::SOURCE_REGISTRATION,
                'ip_address' => $ip,
                'accepted_at' => $now,
            ]);

            EmailPreference::create([
                'user_id' => $user->id,
                'is_on' => filter_var($input['marketing_emails'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'source' => EmailPreference::SOURCE_REGISTRATION,
                'ip_address' => $ip,
                'changed_at' => $now,
            ]);

            return $user;
        });
    }
}
