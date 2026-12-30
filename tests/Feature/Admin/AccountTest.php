<?php

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Models\AuditLogValue;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Support\SessionKey;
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
        ->where('accounts.1.role', 'draftsman')
        ->where('accounts.1.role_label', 'Draftsman')
        ->where('accounts.1.two_factor', false)
        ->where('accounts.1.open', ['inquiries' => 0, 'leads' => 0])
        ->where('accounts.0.is_me', true)
        ->where('permissions', count(Permission::cases()))
        ->where('accounts.1.last_sign_in', null));

    $this->get(route('admin.accounts', ['role' => 'draftsman']))->assertInertia(fn (Assert $page) => $page->has('accounts', 1));
});

test('a new account gets a random password, shown once, and its user must change it first', function () {
    $this->actingAs($this->admin)->post(route('admin.accounts.store'), [
        'name' => 'Marvin Cruz',
        'email' => 'Marvin.Cruz@example.com',
        'phone' => '0917 555 0163',
        'role' => 'draftsman',
        'password' => 'from-the-browser',
    ])->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('new_password.email', 'marvin.cruz@example.com');
    $password = session(SessionKey::FLASH_DATA)['new_password']['password'];
    expect($password)->toMatch('/^[^0O1lI]{12}$/');

    $marvin = User::query()->firstWhere('email', 'marvin.cruz@example.com');
    expect($marvin->hasRole('draftsman'))->toBeTrue()
        ->and($marvin->mustChangePassword())->toBeTrue()
        ->and($password)->toHaveLength(12)->not->toBe('from-the-browser')
        ->and(Hash::check($password, $marvin->password))->toBeTrue()
        ->and(AuditLogValue::query()->where('new_value', 'like', "%{$password}%")->exists())->toBeFalse()
        ->and($marvin->profile->phone)->toBe('09175550163')
        ->and(AuditPresenter::describe(AuditLog::query()->with('values')->where('event', 'account.created')->sole()))->toBe(['Account created', 'Draftsman'])
        ->and(AuditLog::query()->where('event', 'account.created')->sole()->user_id)->toBe($this->admin->id);

    $marvin->markEmailAsVerified();
    $this->actingAs($marvin)->get(route('dashboard'))->assertRedirect(route('password.set'));
});

test('an email already used is refused', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->post(route('admin.accounts.store'), [
        'name' => 'Lea Again', 'email' => $lea->email, 'role' => 'sales',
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

test('a reset gives a new random password, to change at the next sign-in, but never to yourself', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->post(route('admin.accounts.password', $lea), ['password' => 'from-the-browser'])->assertRedirect();
    $password = session(SessionKey::FLASH_DATA)['new_password']['password'];

    expect($lea->refresh()->mustChangePassword())->toBeTrue()
        ->and(Hash::check($password, $lea->password))->toBeTrue()
        ->and(AuditLog::query()->where('event', 'account.password_reset')->count())->toBe(1);

    // They would be signed out before they could read it.
    $before = $this->admin->password;
    $this->post(route('admin.accounts.password', $this->admin))->assertInertiaFlash('toast.type', 'error');
    expect($this->admin->refresh()->password)->toBe($before);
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
    $this->actingAs($this->admin)->post(route('admin.accounts.deactivate', $this->admin), ['reason' => 'Left Regray'])->assertRedirect();
    expect($this->admin->refresh()->profile?->deactivated_at)->toBeNull();

    $this->put(route('admin.accounts.update', $this->admin), [
        'name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'sales',
    ])->assertRedirect();
    expect($this->admin->refresh()->isAdministrator())->toBeTrue();

    // With a second Administrator, the first can be changed.
    $other = staff(Role::Administrator, 'Second Admin');
    $this->actingAs($other)->post(route('admin.accounts.deactivate', $this->admin), ['reason' => 'Left Regray'])->assertRedirect();
    expect($this->admin->refresh()->profile->deactivated_at)->not->toBeNull();
});

test('a deactivation needs a reason', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');

    $this->actingAs($this->admin)->post(route('admin.accounts.deactivate', $lea), ['reason' => ' '])->assertSessionHasErrors('reason');

    expect($lea->refresh()->profile?->deactivated_at)->toBeNull();
});

test('someone with open work keeps the account and the role until a colleague has it', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $inquiry = qualifiedFor($paolo, marketing: $bea);
    leadOf($bea, 'Grace Uy');

    $this->actingAs($this->admin)->get(route('admin.accounts', ['q' => 'paolo']))
        ->assertInertia(fn (Assert $page) => $page->where('accounts.0.open', ['inquiries' => 1, 'leads' => 0]));

    foreach ([$paolo, $bea] as $person) {
        $this->post(route('admin.accounts.deactivate', $person), ['reason' => 'Left Regray'])->assertRedirect();
        expect($person->refresh()->profile?->deactivated_at)->toBeNull();
        $this->put(route('admin.accounts.update', $person), ['name' => 'New Name', 'email' => $person->email, 'role' => 'draftsman'])->assertInertiaFlash('toast.type', 'error');
        expect($person->refresh()->hasRole('draftsman'))->toBeFalse()->and($person->name)->not->toBe('New Name');
    }

    // The rest can still be changed.
    $this->put(route('admin.accounts.update', $paolo), ['name' => 'Paolo S. Santiago', 'email' => $paolo->email, 'role' => 'sales'])->assertRedirect();
    expect($paolo->refresh()->name)->toBe('Paolo S. Santiago');

    // A cancelled inquiry needs nobody any more.
    $inquiry->update(['status' => InquiryStatus::Cancelled]);
    $this->post(route('admin.accounts.deactivate', $paolo), ['reason' => 'Left Regray'])->assertRedirect();
    expect($paolo->refresh()->profile->deactivated_at)->not->toBeNull();
});

test('only the Administrator changes accounts and roles, and never a client’s', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');
    $client = User::factory()->create();

    foreach ([staff(Role::Owner), $client] as $other) {
        $this->actingAs($other);
        $this->post(route('admin.accounts.deactivate', $lea), ['reason' => 'No'])->assertForbidden();
        $this->post(route('admin.accounts.password', $lea))->assertForbidden();
        $this->put(route('admin.roles.update', 'sales'), ['permissions' => []])->assertForbidden();
    }

    $this->actingAs($this->admin)->post(route('admin.accounts.deactivate', $client), ['reason' => 'No'])->assertNotFound();
});

test('the roles page saves what a role may do, but never a fixed permission', function () {
    staff(Role::Sales, 'Paolo Santiago');

    $this->actingAs($this->admin)->get(route('admin.roles'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/roles')
        ->has('roles', count(Role::cases()))
        ->where('roles', fn ($roles): bool => collect($roles)->firstWhere('value', 'sales')['people'] === ['Paolo Santiago']
            && collect($roles)->firstWhere('value', 'sales')['editable'] === true
            && collect($roles)->firstWhere('value', 'administrator')['editable'] === false)
        ->has('groups', count(Permission::GROUPS)));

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

    // The log names only what changed.
    $this->put(route('admin.roles.update', 'sales'), ['permissions' => array_values(array_diff($chosen, [Permission::ReportsView->value]))])->assertRedirect();
    expect(AuditPresenter::row(AuditLog::query()->with('values')->latest('id')->firstOrFail())['detail'])->toStartWith('Removed: ')->not->toContain('Added');
    $this->put(route('admin.roles.update', 'sales'), ['permissions' => array_values($chosen)])->assertRedirect();

    // Running the seeder again keeps the change.
    (new RolePermissionSeeder)->run();
    expect(RoleModel::findByName('sales', 'web')->permissions()->pluck('name')->all())->toContain(Permission::ReportsView->value);
});

test('the Administrator role cannot be changed', function () {
    $this->actingAs($this->admin)->put(route('admin.roles.update', 'administrator'), ['permissions' => []])->assertRedirect();

    expect(RoleModel::findByName('administrator', 'web')->permissions()->count())->toBe(count(Permission::cases()));
});
