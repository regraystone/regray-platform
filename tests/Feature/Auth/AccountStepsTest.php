<?php

use App\Enums\LegalDocumentType;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function publishTerms(int $version, ?string $changes = null): LegalDocument
{
    return LegalDocument::create([
        'type' => LegalDocumentType::Terms,
        'version' => $version,
        'body' => "Intro.\n\n## 1. Your account\n\nKeep your password to yourself.",
        'changes' => $changes,
        'published_at' => now()->subMinutes(10 - $version),
    ]);
}

function agreeTo(User $user, LegalDocument $terms): void
{
    TermsAcceptance::create([
        'user_id' => $user->id,
        'legal_document_id' => $terms->id,
        'source' => TermsAcceptance::SOURCE_REGISTRATION,
        'accepted_at' => now(),
    ]);
}

test('a user who agreed to the terms in force goes straight in', function () {
    $user = User::factory()->create();
    agreeTo($user, publishTerms(1));

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('client.calendar'));
});

test('new terms are agreed to before the account is used again', function () {
    $user = User::factory()->create();
    agreeTo($user, publishTerms(1));
    $new = publishTerms(2, "- **Payment.** A 50% down payment before we order your stone.\n- **Schedule.** We confirm the installation date in writing.");

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('terms.update'));
    $this->get(route('profile.edit'))->assertRedirect(route('terms.update'));

    $this->get(route('terms.update'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/terms-update')
        ->where('agreedBefore', true)
        ->where('terms.version', 2)
        ->where('terms.changes', $new->changes));

    $this->post(route('terms.update.store'))->assertSessionHasErrors('terms');

    // Back to the page they were opening.
    $this->post(route('terms.update.store'), ['terms' => '1'])->assertRedirect(route('profile.edit'));

    $acceptance = $user->termsAcceptances()->latest('id')->first();
    expect($acceptance->legal_document_id)->toBe($new->id)
        ->and($acceptance->source)->toBe(TermsAcceptance::SOURCE_TERMS_UPDATE);

    $this->get(route('dashboard'))->assertRedirect(route('client.calendar'));
    $this->get(route('terms.update'))->assertRedirect(route('dashboard'));
});

test('a user who never agreed is asked to agree to the terms', function () {
    publishTerms(1);
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('terms.update'))->assertInertia(fn (Assert $page) => $page
        ->where('agreedBefore', false));
});

test('the public website stays open while new terms wait', function () {
    $user = User::factory()->create();
    agreeTo($user, publishTerms(1));
    publishTerms(2);

    $this->actingAs($user)->get(route('legal.terms'))->assertOk();
});

test('an account with a temporary password sets its own first', function () {
    $user = User::factory()->create(['password' => 'Temporary-pass-1']);
    UserProfile::create(['user_id' => $user->id, 'must_change_password' => true]);
    agreeTo($user, publishTerms(1));

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.set'));
    $this->get(route('terms.update'))->assertRedirect(route('password.set'));

    $this->get(route('password.set'))->assertInertia(fn (Assert $page) => $page->component('auth/set-password'));

    $this->put(route('password.set.store'), [
        'password' => 'Temporary-pass-1',
        'password_confirmation' => 'Temporary-pass-1',
    ])->assertSessionHasErrors('password');

    $this->put(route('password.set.store'), [
        'password' => 'My-own-password-9',
        'password_confirmation' => 'My-own-password-9',
    ])->assertRedirect(route('terms.update'));

    $user->refresh();
    expect(Hash::check('My-own-password-9', $user->password))->toBeTrue()
        ->and($user->profile->must_change_password)->toBeFalse();

    $this->get(route('dashboard'))->assertRedirect(route('client.calendar'));
    $this->get(route('password.set'))->assertRedirect(route('dashboard'));
});
