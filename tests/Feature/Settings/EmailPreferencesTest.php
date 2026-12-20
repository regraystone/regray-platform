<?php

use App\Models\AuditLog;
use App\Models\EmailPreference;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the email switch is saved as a change, with its audit entry', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('email-preferences.update'), ['marketing_emails' => '1'])
        ->assertRedirect(route('profile.edit'));

    $preference = $user->emailPreferences()->sole();
    expect($preference)->is_on->toBeTrue()->source->toBe(EmailPreference::SOURCE_SETTINGS);

    $log = AuditLog::query()->where('event', 'account.email_switch_changed')->sole();
    expect($log)->user_id->toBe($user->id)->subject_id->toBe($preference->id)
        ->and($log->values()->sole())->old_value->toBe('0')->new_value->toBe('1');

    $this->actingAs($user->fresh())->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('emailPreferences.on', true));
});

test('the email switch needs a yes or no, and a signed-in user', function () {
    $this->patch(route('email-preferences.update'), ['marketing_emails' => '1'])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->patch(route('email-preferences.update'), ['marketing_emails' => 'maybe'])
        ->assertSessionHasErrors('marketing_emails');

    expect(EmailPreference::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('using up the email switch limit leaves the password form open', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $attempt) {
        $this->actingAs($user)->patch(route('email-preferences.update'), ['marketing_emails' => 'maybe'])->assertRedirect();
    }

    $this->actingAs($user)->patch(route('email-preferences.update'), ['marketing_emails' => 'maybe'])->assertTooManyRequests();

    $this->actingAs($user)
        ->put(route('user-password.update'), ['current_password' => 'wrong'])
        ->assertSessionHasErrors('current_password');
});
