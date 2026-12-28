<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

$pages = ['marketing.home', 'marketing.leads', 'marketing.clients.create', 'marketing.inquiries', 'marketing.inquiries.create', 'marketing.visits', 'marketing.visits.create'];

test('Marketing opens every Marketing page', function (string $page) {
    $this->actingAs(staff(Role::Marketing))->get(route($page))->assertOk();
})->with($pages);

test('only Marketing opens the Marketing pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route($page))->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get(route($page))->assertForbidden();
    $this->actingAs(staff(Role::Draftsman))->get(route($page))->assertForbidden();
})->with($pages);

test('signing in takes Marketing to their Home', function () {
    $this->actingAs(staff(Role::Marketing))->get(route('dashboard'))->assertRedirect(route('marketing.home'));
    $this->actingAs(staff(Role::Sales))->get(route('dashboard'))->assertRedirect(route('sales.home'));
    $this->actingAs(staff(Role::Draftsman))->get(route('dashboard'))->assertRedirect(route('draftsman.inquiries'));
});

test('the menu counts what is waiting, and clients get no staff details', function () {
    $marketing = staff(Role::Marketing);
    leadOf();
    leadOf($marketing, 'Elena Cruz', phone: '09175550119');

    $this->actingAs($marketing)->get(route('marketing.home'))->assertInertia(fn (Assert $page) => $page
        ->where('staff.role', 'Marketing')
        ->where('staff.counts', ['leads' => 1, 'visits' => 0, 'inbox' => 0])
        ->has('unclaimed', 1)
        ->missing('auth.user.roles'));

    $this->actingAs(User::factory()->create())->get(route('client.calendar'))->assertInertia(fn (Assert $page) => $page->where('staff', null));
});
