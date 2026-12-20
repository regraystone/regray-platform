<?php

use App\Enums\LegalDocumentType;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('a signed-in user who has no password of their own is emailed a link, and signed out to use it', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('password.link'))->assertRedirect(route('login'))->assertSessionHas('status');

    $this->assertGuest();
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notice) use ($user) {
        $this->post(route('password.update'), [
            'token' => $notice->token,
            'email' => $user->email,
            'password' => 'my-own-password',
            'password_confirmation' => 'my-own-password',
        ])->assertSessionHasNoErrors();

        return true;
    });

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'my-own-password']);
    $this->assertAuthenticatedAs($user);
    expect(AuditLog::query()->pluck('event')->all())->toBe(['account.password_changed', 'account.signed_in']);
});

test('guests cannot ask for the signed-in password link', function () {
    $this->post(route('password.link'))->assertRedirect(route('login'));
});

test('one connection can make only ten accounts in an hour', function () {
    LegalDocument::create(['type' => LegalDocumentType::Terms, 'version' => 1, 'body' => 'Intro.', 'published_at' => now()->subDay()]);
    $register = function (int $number) {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => "test{$number}@example.com",
            'phone' => '0917 555 0142',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => '1',
        ]);
        auth()->logout();

        return $response;
    };

    foreach (range(1, 10) as $number) {
        $register($number)->assertSessionHasNoErrors();
    }

    $register(11)->assertSessionHasErrors('email');
    $this->travel(61)->minutes();
    $register(11)->assertSessionHasNoErrors();
});

test('a form sent too often says so on the page', function () {
    $this->actingAs(User::factory()->create());
    $send = fn () => $this->from(route('profile.edit'))
        ->withHeader('X-Inertia', 'true')
        ->patch(route('email-preferences.update'), ['marketing_emails' => 'maybe']);

    foreach (range(1, 6) as $attempt) {
        $send();
    }

    $send()->assertStatus(303)->assertRedirect(route('profile.edit'));
    expect(json_encode(session()->all()))->toContain('Too many tries');
});
