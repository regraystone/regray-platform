<?php

use App\Enums\ContactType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '0917 555 0142',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email is stored in lowercase so the user can still log in', function () {
    $user = User::factory()->create();

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Test@Example.com',
            'phone' => '0917 555 0142',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'Taken@Example.com',
            'phone' => '0917 555 0142',
        ]);

    $response
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('profile.edit'));
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
            'phone' => '0917 555 0142',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can deactivate their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh()->profile->deactivated_at)->not->toBeNull();
});

test('correct password must be provided to deactivate an account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('a client’s new name and phone reach the record staff see, and the log keeps no values', function () {
    $client = leadOf(name: 'Elena Cruz', phone: '09175550119')->client;

    $this->actingAs($client->user)->patch(route('profile.update'), [
        'name' => 'Elena Reyes',
        'email' => $client->user->email,
        'phone' => '+63 917 555 0142',
    ])->assertSessionHasNoErrors();

    expect($client->fresh()->full_name)->toBe('Elena Reyes')
        ->and($client->contacts()->pluck('value')->all())->toBe(['09175550142']);

    $values = AuditLog::query()->where('event', 'account.updated')->sole()->values;
    expect($values->pluck('field')->all())->toBe(['name', 'phone'])
        ->and($values->pluck('new_value')->filter()->all())->toBe([]);
});

test('a client with no client record gets one with their phone, and staff are not asked for one', function () {
    $user = User::factory()->create();
    $details = ['name' => $user->name, 'email' => $user->email];

    $this->actingAs($user)->patch(route('profile.update'), $details)->assertSessionHasErrors('phone');
    $this->actingAs($user)->patch(route('profile.update'), [...$details, 'phone' => '0917 555 0142'])->assertSessionHasNoErrors();
    expect($user->fresh()->client->contact(ContactType::Phone))->toBe('09175550142');

    $staff = staff(Role::Marketing);
    $this->actingAs($staff)->patch(route('profile.update'), ['name' => 'Bea', 'email' => $staff->email])->assertSessionHasNoErrors();
    expect($staff->fresh()->client)->toBeNull();
});
