<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role as RoleModel;

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
});

test('the list shows staff only, with their role and how they sign in', function () {
    staff(Role::Draftsman, 'Lea Gomez');
    User::factory()->create(['name' => 'Grace Uy']);

    $this->actingAs($this->admin)->get(route('admin.accounts'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/accounts')
        ->where('counts.active', 2)
        ->has('accounts', 2)
        ->where('accounts.0.name', 'Andrea Villanueva')
        ->where('accounts.1.name', 'Lea Gomez')
        ->where('accounts.1.role', 'Draftsman')
        ->where('accounts.1.last_sign_in', null));

    $this->get(route('admin.accounts', ['role' => 'draftsman']))->assertInertia(fn (Assert $page) => $page->has('accounts', 1));
});

test('a new account has a temporary password its user must change first', function () {
    $this->actingAs($this->admin)->post(route('admin.accounts.store'), [
        'name' => 'Marvin Cruz',
        'email' => 'Marvin.Cruz@example.com',
        'phone' => '0917 555 0163',
        'role' => 'draftsman',
        'password' => 'temporary-123',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $marvin = User::query()->firstWhere('email', 'marvin.cruz@example.com');
    expect($marvin->hasRole('draftsman'))->toBeTrue()
        ->and($marvin->mustChangePassword())->toBeTrue()
        ->and($marvin->profile->phone)->toBe('09175550163')
        ->and(AuditLog::query()->where('event', 'account.created')->sole()->user_id)->toBe($this->admin->id);

    $marvin->markEmailAsVerified();
    $this->actingAs($marvin)->get(route('dashboard'))->assertRedirect(route('password.set'));
});

test('an email already used is refused', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->post(route('admin.accounts.store'), [
        'name' => 'Lea Again', 'email' => $lea->email, 'role' => 'sales', 'password' => 'temporary-123',
    ])->assertSessionHasErrors('email');
});

test('changing the role and email is logged, and a new email is checked again', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->put(route('admin.accounts.update', $lea), [
        'name' => 'Lea Gomez', 'email' => 'lea.new@example.com', 'phone' => '', 'role' => 'sales',
    ])->assertRedirect();

    expect($lea->refresh()->hasRole('sales'))->toBeTrue()
        ->and($lea->hasRole('draftsman'))->toBeFalse()
        ->and($lea->email_verified_at)->toBeNull()
        ->and(AuditLog::query()->where('event', 'account.updated')->sole()->values->pluck('field')->sort()->values()->all())->toBe(['email', 'role']);
});

test('a reset password is temporary and signs them out', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->post(route('admin.accounts.password', $lea), ['password' => 'another-temp-1'])->assertRedirect();

    expect($lea->refresh()->mustChangePassword())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'account.password_reset')->exists())->toBeTrue();
});

test('a deactivated account loses access at once and keeps its history', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->post(route('admin.accounts.deactivate', $lea), ['reason' => 'Left Regray'])->assertRedirect();

    expect($lea->refresh()->profile->deactivated_at)->not->toBeNull()
        ->and($lea->profile->delete_after)->toBeNull()
        ->and(User::query()->whereKey($lea->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'account.deactivated')->sole()->reason)->toBe('Left Regray');

    $this->actingAs($lea)->get(route('draftsman.inquiries'))->assertRedirect(route('login'));

    $this->actingAs($this->admin)->post(route('admin.accounts.reactivate', $lea))->assertRedirect();
    expect($lea->refresh()->profile->deactivated_at)->toBeNull();
});

test('the Administrator cannot deactivate themselves, nor leave the system without an Administrator', function () {
    $this->actingAs($this->admin)->post(route('admin.accounts.deactivate', $this->admin))->assertRedirect();
    expect($this->admin->refresh()->profile?->deactivated_at)->toBeNull();

    $this->put(route('admin.accounts.update', $this->admin), [
        'name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'sales',
    ])->assertRedirect();
    expect($this->admin->refresh()->isAdministrator())->toBeTrue();

    // With a second Administrator, the first can be changed.
    $other = staff(Role::Administrator, 'Second Admin');
    $this->actingAs($other)->post(route('admin.accounts.deactivate', $this->admin))->assertRedirect();
    expect($this->admin->refresh()->profile->deactivated_at)->not->toBeNull();
});

test('a client account is not opened here', function () {
    $client = User::factory()->create();

    $this->actingAs($this->admin)->get(route('admin.accounts.show', $client))->assertNotFound();
});

test('the roles page saves what a role may do, but never a fixed permission', function () {
    $this->actingAs($this->admin)->get(route('admin.roles', ['role' => 'sales']))->assertInertia(fn (Assert $page) => $page
        ->component('admin/roles')
        ->where('role', 'sales')
        ->where('editable', true));

    $sales = RoleModel::findByName('sales', 'web')->permissions->pluck('name')->all();
    $chosen = [...array_diff($sales, [Permission::BookingsAttend->value]), Permission::ReportsView->value, Permission::QuotationsDecide->value];

    $this->put(route('admin.roles.update', 'sales'), ['permissions' => array_values($chosen)])->assertRedirect();

    $after = RoleModel::findByName('sales', 'web')->permissions()->pluck('name')->all();
    expect($after)->toContain(Permission::ReportsView->value)
        ->not->toContain(Permission::BookingsAttend->value)
        // Approving a quotation stays with the owner.
        ->not->toContain(Permission::QuotationsDecide->value)
        // A fixed one that opens the role's pages cannot be taken away either.
        ->toContain(Permission::QuotationsSubmit->value)
        ->and(AuditLog::query()->where('event', 'role.permissions_changed')->sole()->user_id)->toBe($this->admin->id);

    // Running the seeder again keeps the change.
    (new RolePermissionSeeder)->run();
    expect(RoleModel::findByName('sales', 'web')->permissions()->pluck('name')->all())->toContain(Permission::ReportsView->value);
});

test('the Administrator role cannot be changed', function () {
    $this->actingAs($this->admin)->put(route('admin.roles.update', 'administrator'), ['permissions' => []])->assertRedirect();

    expect(RoleModel::findByName('administrator', 'web')->permissions()->count())->toBe(count(Permission::cases()));
});
