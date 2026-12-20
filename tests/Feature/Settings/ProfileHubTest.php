<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\PhoneNumber;
use Inertia\Testing\AssertableInertia as Assert;

$pages = ['profile.show' => 'settings/index', 'profile.settings' => 'settings/menu', 'profile.edit' => 'settings/profile'];

test('staff and clients open their own account pages', function (string $route, string $component) {
    foreach ([staff(Role::Marketing), User::factory()->create()] as $user) {
        $this->actingAs($user)->get(route($route))->assertInertia(fn (Assert $page) => $page->component($component));
    }
})->with(fn () => collect($pages)->map(fn ($component, $route) => [$route, $component])->values()->all());

test('guests are sent to sign in', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(array_keys($pages));

test('the old settings addresses lead to the new pages', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/settings')->assertRedirect('/profile');
    $this->get('/settings/profile')->assertRedirect('/profile/account-security');
    $this->get('/settings/security')->assertRedirect('/profile/account-security/security');
});

test('a client’s profile shows the phone and company on their record', function () {
    $client = leadOf(name: 'Elena Cruz', phone: '09175550119')->client;
    $client->update(['company' => 'Cruz Interiors']);

    $this->actingAs($client->user)->get(route('profile.show'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.phone', PhoneNumber::display('09175550119'))
        ->where('summary.company', 'Cruz Interiors')
        ->where('summary.rewards', null));
});
