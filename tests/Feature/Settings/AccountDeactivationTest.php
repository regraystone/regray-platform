<?php

use App\Actions\Auth\RegisterClient;
use App\Enums\LeadSource;
use App\Enums\LegalDocumentType;
use App\Enums\Role;
use App\Enums\SocialProvider;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\FailedSignIn;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

/** A client who signed up, with everything an account can hold. */
function registeredClient(): User
{
    LegalDocument::create(['type' => LegalDocumentType::Terms, 'version' => 1, 'body' => 'Intro.', 'published_at' => now()->subDay()]);
    $user = app(RegisterClient::class)->handle(
        name: 'Maria Santos',
        email: 'maria@example.com',
        phone: '0917 555 0142',
        password: 'password',
        marketingEmails: true,
        ipAddress: null,
        source: TermsAcceptance::SOURCE_REGISTRATION,
        emailVerified: true,
    );
    $user->socialAccounts()->create(['provider' => SocialProvider::Google, 'provider_user_id' => 'google-123', 'email' => 'maria@example.com']);

    return $user;
}

test('an account whose records are kept cannot be deactivated, and is told why', function (Closure $account, string $reason) {
    $user = $account();

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('closingRefusal', fn (string $text) => str_contains($text, $reason)));

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('account');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->profile?->deactivated_at)->toBeNull();
})->with([
    'staff' => [fn () => staff(Role::Marketing), 'managed by an administrator'],
    'a client with a lead' => [fn () => leadOf()->client->user, 'existing inquiries, bookings or messages'],
]);

test('deactivating signs out every device and keeps everything for 30 days', function () {
    $user = registeredClient();
    $user->forceFill(['remember_token' => 'token'])->save();
    DB::table('sessions')->insert(['id' => 'another-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->freezeSecond();
    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

    $this->assertGuest();
    $user = $user->fresh();
    expect($user->name)->toBe('Maria Santos')
        ->and($user->remember_token)->toBeNull()
        ->and($user->client->full_name)->toBe('Maria Santos')
        ->and($user->profile->delete_after->equalTo(now()->addDays(30)))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'account.deactivated')->sole()->user_id)->toBe($user->id);
});

test('a deactivated account can only be taken back', function () {
    $user = registeredClient();
    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);
    $this->travel(29)->days();

    $this->post(route('login.store'), ['email' => 'maria@example.com', 'password' => 'password']);
    $this->assertAuthenticatedAs($user);

    $this->get(route('profile.show'))->assertRedirect(route('account.deactivated'));
    $this->get(route('account.deactivated'))->assertInertia(fn (Assert $page) => $page->component('auth/deactivated')->has('deleteAfter'));

    $this->post(route('account.reactivate'))->assertRedirect(route('profile.show'));

    // A new request reads the account again.
    auth()->forgetGuards();
    $this->get(route('profile.show'))->assertOk();
    $this->travel(30)->days();
    $this->artisan('accounts:delete')->expectsOutput('0 accounts deleted.');

    expect($user->fresh()->name)->toBe('Maria Santos')
        ->and(AuditLog::query()->where('event', 'account.reactivated')->count())->toBe(1);
});

test('an account an administrator deactivated is signed out, cannot be taken back, and is never deleted', function () {
    $user = staff(Role::Marketing);
    $user->profile()->create(['deactivated_at' => now()]);

    $this->actingAs($user)->post(route('account.reactivate'));
    $this->actingAs($user->fresh())->get(route('marketing.home'))->assertRedirect(route('login'))->assertSessionHas('authError');

    $this->assertGuest();
    $this->travel(60)->days();
    $this->artisan('accounts:delete')->expectsOutput('0 accounts deleted.');
    expect($user->fresh()->profile->deactivated_at)->not->toBeNull();
});

test('after 30 days who it was is erased, and the terms record stays', function () {
    $user = registeredClient();
    $user->client->loyaltyEntries()->create(['type' => 'opening', 'points' => 2400, 'point_value' => 0.25]);
    $user->forceFill(['two_factor_secret' => 'secret'])->save();
    // Two of theirs, one from before the account, and one of someone else, all recent enough to be kept.
    $this->travelTo(now()->addDays(20), fn () => FailedSignIn::keep($user, 'maria@example.com'));
    $this->travelTo(now()->addDays(20), fn () => FailedSignIn::keep(null, 'Maria@Example.com'));
    $this->travelTo(now()->addDays(20), fn () => FailedSignIn::keep(null, 'someone@example.com'));
    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

    $this->travel(29)->days();
    $this->artisan('accounts:delete')->expectsOutput('0 accounts deleted.');
    $this->travel(1)->days();
    $this->artisan('accounts:delete')->expectsOutput('1 accounts deleted.');
    $this->artisan('accounts:delete')->expectsOutput('0 accounts deleted.');

    $deleted = $user->fresh();
    expect($deleted)->name->toBe('Deleted account')
        ->email->toBe("deleted-{$user->id}@deleted.invalid")
        ->email_verified_at->toBeNull()
        ->two_factor_secret->toBeNull()
        ->and(Hash::check('password', $deleted->password))->toBeFalse()
        ->and($deleted->profile->deactivated_at)->not->toBeNull()
        ->and($deleted->termsAcceptances()->count())->toBe(1)
        ->and($deleted->emailPreferences()->count())->toBe(1)
        ->and($deleted->socialAccounts()->count())->toBe(0)
        ->and(FailedSignIn::query()->pluck('email')->all())->toBe(['someone@example.com'])
        ->and(Client::query()->count())->toBe(0)
        ->and(ClientContact::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'account.deleted')->sole()->subject_id)->toBe($user->id);

    $this->post(route('register.store'), [
        'name' => 'Maria Santos',
        'email' => 'maria@example.com',
        'phone' => '0917 555 0142',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

test('a deactivated client who gained a lead is not deleted', function () {
    $user = registeredClient();
    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);
    $user->fresh()->client->lead()->create(['source' => LeadSource::WalkIn]);

    $this->travel(31)->days();
    $this->artisan('accounts:delete')->expectsOutput('0 accounts deleted.');

    expect($user->fresh()->name)->toBe('Maria Santos');
});
