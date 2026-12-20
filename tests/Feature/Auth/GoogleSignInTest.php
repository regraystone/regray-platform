<?php

use App\Enums\ContactType;
use App\Enums\LegalDocumentType;
use App\Enums\SocialProvider;
use App\Models\LegalDocument;
use App\Models\SocialAccount;
use App\Models\TermsAcceptance;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(function () {
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
    ]);

    LegalDocument::create([
        'type' => LegalDocumentType::Terms,
        'version' => 1,
        'body' => "Intro.\n\n## 1. Your account\n\nKeep your password to yourself.",
        'published_at' => now()->subDay(),
    ]);
});

/** Google answering the callback with this person. */
function googleReturns(string $id = 'google-123', string $email = 'jane@example.com', bool $verified = true): void
{
    $user = (new GoogleUser)->setRaw(['email_verified' => $verified])->map([
        'id' => $id,
        'name' => 'Jane Doe',
        'email' => $email,
    ]);

    Socialite::shouldReceive('driver->user')->andReturn($user);
}

test('continue with google goes to google', function () {
    $this->get(route('auth.google.redirect'))
        ->assertRedirectContains('accounts.google.com');
});

test('without a google client the sign-in page says so and hides the button', function () {
    config(['services.google.client_id' => null]);

    $this->get(route('auth.google.redirect'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('authError');

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('googleEnabled', false));
});

test('a connected google account signs in', function () {
    $user = User::factory()->create();
    $user->socialAccounts()->create(['provider' => SocialProvider::Google, 'provider_user_id' => 'google-123']);
    googleReturns();

    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('a new person from google finishes signing up after agreeing to the terms', function () {
    googleReturns();

    $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.finish'));

    $this->get(route('auth.google.finish'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/google-finish')
        ->where('email', 'jane@example.com')
        ->where('name', 'Jane Doe')
        ->where('terms.version', 1));

    $this->post(route('auth.google.finish.store'), ['name' => 'Jane Doe'])
        ->assertSessionHasErrors(['phone', 'terms']);
    $this->assertGuest();

    $this->post(route('auth.google.finish.store'), ['name' => 'Jane D.', 'phone' => '0917 555 0142', 'terms' => '1'])
        ->assertRedirect(route('dashboard'));

    $user = User::sole();

    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Jane D.')
        ->and($user->client->contact(ContactType::Phone))->toBe('09175550142')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->socialAccounts()->sole()->provider_user_id)->toBe('google-123')
        ->and(TermsAcceptance::sole()->source)->toBe(TermsAcceptance::SOURCE_GOOGLE_SIGN_UP)
        ->and($user->emailPreference->is_on)->toBeFalse();
});

test('an email that already has an account needs its password before google is connected', function () {
    $user = User::factory()->create(['email' => 'Jane@Example.com', 'email_verified_at' => null]);
    googleReturns();

    $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.confirm'));
    $this->assertGuest();

    $this->get(route('auth.google.confirm'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/google-confirm')
        ->where('email', 'jane@example.com'));

    $this->post(route('auth.google.confirm.store'), ['password' => 'wrong'])
        ->assertSessionHasErrors('password');
    $this->assertGuest();

    $this->post(route('auth.google.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(SocialAccount::sole()->user_id)->toBe($user->id)
        ->and($user->fresh()->email_verified_at)->not->toBeNull();
});

test('cancelling connect google signs nobody in', function () {
    User::factory()->create(['email' => 'jane@example.com']);
    googleReturns();
    $this->get(route('auth.google.callback'));

    $this->delete(route('auth.google.confirm.cancel'))->assertRedirect(route('login'));

    $this->get(route('auth.google.confirm'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a google email google has not verified cannot sign in', function () {
    googleReturns(verified: false);

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('authError');

    expect(User::count())->toBe(0);
});

test('cancelling on google page comes back with a message', function () {
    $this->get(route('auth.google.callback', ['error' => 'access_denied']))
        ->assertRedirect(route('login'))
        ->assertSessionHas('authError', 'Google sign-in was cancelled.');
});

test('a google sign-up left too long has to start again', function () {
    googleReturns();
    $this->get(route('auth.google.callback'));

    $this->travel(16)->minutes();

    $this->get(route('auth.google.finish'))->assertRedirect(route('register'));
    $this->post(route('auth.google.finish.store'), ['name' => 'Jane', 'phone' => '0917 555 0142', 'terms' => '1'])->assertRedirect(route('register'));

    expect(User::count())->toBe(0);
});

test('a user with two-factor on still gives their code after google', function () {
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->socialAccounts()->create(['provider' => SocialProvider::Google, 'provider_user_id' => 'google-123']);
    googleReturns();

    $this->get(route('auth.google.callback'))->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});
