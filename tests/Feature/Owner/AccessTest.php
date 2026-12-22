<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the Owner sets up two-factor before opening anything', function () {
    staff(Role::Marketing);
    $rafael = User::factory()->create();
    $rafael->assignRole(Role::Owner->value);

    foreach (['dashboard', 'staff.inbox', 'staff.calendar', 'staff.notifications'] as $page) {
        $this->actingAs($rafael)->get(route($page))->assertRedirect(route('security.edit'));
    }

    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/security')
        ->where('twoFactorRequired', true)
        ->where('twoFactorEnabled', false)
        ->where('staff.counts', [])
        ->where('staff.notices', []));
});

test('two-factor stays a choice for Marketing and Sales', function (Role $role) {
    $this->actingAs(staff($role))->get(route('staff.inbox'))->assertOk();
})->with([Role::Marketing, Role::Sales, Role::Draftsman]);

test('the Owner can do what the documentation lists, and none of the work of Marketing and Sales', function () {
    $rafael = staff(Role::Owner);
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $rafael->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::InquiriesViewAll, Permission::QuotationsDecide, Permission::RefundsDecide, Permission::ApprovalsNameBackup, Permission::ChatsReadAll,
        Permission::ReportsView, Permission::AuditView, Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
});

test('the Owner opens every inquiry, and can change none', function () {
    $rafael = staff(Role::Owner);
    $inquiry = qualifiedFor(staff(Role::Sales))->load(['lead', 'staff.user', 'conversation', 'quotations.response']);

    expect($rafael->can('view', $inquiry))->toBeTrue();

    foreach (['update', 'qualify', 'edit', 'setStatus', 'cancel', 'addNote', 'quote', 'visitSite'] as $ability) {
        expect($rafael->can($ability, $inquiry))->toBeFalse();
    }
});
