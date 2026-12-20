<?php

namespace App\Actions\Fortify;

use App\Actions\Auth\RegisterClient;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /** Accounts one address can make in an hour. */
    private const int HOURLY_LIMIT = 10;

    public function __construct(private readonly RegisterClient $registerClient) {}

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
            'phone' => $this->phoneRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
            'marketing_emails' => ['nullable', 'boolean'],
        ], [
            'terms.accepted' => 'Please agree to the Terms & Conditions to sign up.',
        ], ['phone' => 'phone number'])->validate();

        $limit = 'register:'.Request::ip();

        if (RateLimiter::tooManyAttempts($limit, self::HOURLY_LIMIT)) {
            throw ValidationException::withMessages(['email' => 'Too many accounts were made from your connection. Please try again in an hour.']);
        }

        RateLimiter::hit($limit, 3600);

        return $this->registerClient->handle(
            name: (string) $input['name'],
            email: (string) $input['email'],
            phone: (string) $input['phone'],
            password: (string) $input['password'],
            marketingEmails: filter_var($input['marketing_emails'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ipAddress: Request::ip(),
            source: TermsAcceptance::SOURCE_REGISTRATION,
        );
    }
}
