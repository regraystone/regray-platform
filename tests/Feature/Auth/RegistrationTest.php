<?php

use App\Enums\ContactType;
use App\Enums\LegalDocumentType;
use App\Models\EmailPreference;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $this->terms = LegalDocument::create([
        'type' => LegalDocumentType::Terms,
        'version' => 1,
        'body' => "Intro.\n\n## 1. Your account\n\nKeep your password to yourself.",
        'published_at' => now()->subDay(),
    ]);
});

test('registration screen can be rendered with the terms', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('terms.version', 1)
            ->where('terms.title', 'Terms & Conditions'));
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '0917 555 0142',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('registering keeps the phone number on the client record, without taking over one on file', function () {
    $onFile = leadOf(name: 'Test User', account: false, phone: '09175550142')->client;

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '+63 917 555 0142',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ])->assertSessionHasNoErrors();

    $client = User::sole()->client;

    expect($client->full_name)->toBe('Test User')
        ->and($client->contact(ContactType::Phone))->toBe('09175550142')
        ->and($client->lead)->toBeNull()
        ->and($onFile->fresh()->user_id)->toBeNull();
});

test('registering needs a real phone number', function (mixed $phone) {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => $phone,
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ])->assertSessionHasErrors('phone');

    expect(User::count())->toBe(0);
})->with(['missing' => [null], 'too short' => ['12345'], 'not text' => [['0917']]]);

test('users must agree to the terms to register', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '0917 555 0142',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('terms');

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('registering records the terms version agreed to and the email choice', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '0917 555 0142',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
        'marketing_emails' => '1',
    ]);

    $user = User::sole();
    $acceptance = TermsAcceptance::sole();

    expect($acceptance->user_id)->toBe($user->id)
        ->and($acceptance->legal_document_id)->toBe($this->terms->id)
        ->and($acceptance->source)->toBe(TermsAcceptance::SOURCE_REGISTRATION)
        ->and($acceptance->ip_address)->toBe('127.0.0.1')
        ->and($acceptance->accepted_at)->not->toBeNull()
        ->and($user->emailPreference->is_on)->toBeTrue()
        ->and($user->emailPreference->source)->toBe(EmailPreference::SOURCE_REGISTRATION);
});

test('the email switch starts off when the box is left empty', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '0917 555 0142',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ]);

    expect(User::sole()->emailPreference->is_on)->toBeFalse();
});

test('terms acceptances cannot be changed or deleted', function () {
    $user = User::factory()->create();
    $acceptance = TermsAcceptance::create([
        'user_id' => $user->id,
        'legal_document_id' => $this->terms->id,
        'source' => TermsAcceptance::SOURCE_REGISTRATION,
        'ip_address' => '127.0.0.1',
        'accepted_at' => now(),
    ]);

    expect(fn () => $acceptance->update(['source' => 'other']))->toThrow(LogicException::class)
        ->and(fn () => $acceptance->delete())->toThrow(LogicException::class);
});
