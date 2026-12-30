<?php

use App\Enums\ConversationType;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Models\AuditLogValue;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ConversationService;
use App\Services\ShowroomBookingService;
use App\Services\StaffReassignment;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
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
        ->where('accounts.1.open', ['inquiries' => 0, 'leads' => 0, 'visits' => 0])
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

    // The same email in capitals is the same email.
    $this->post(route('admin.accounts.store'), ['name' => 'Lea Again', 'email' => strtoupper($lea->email), 'role' => 'sales'])->assertSessionHasErrors('email');
    $this->put(route('admin.accounts.update', $this->admin), ['name' => 'Andrea', 'email' => strtoupper($lea->email), 'role' => 'administrator'])->assertSessionHasErrors('email');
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

test('typing in a chat does not use up the password resets', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');
    $chat = app(ConversationService::class)->staffChat($this->admin, $lea);
    $this->actingAs($this->admin);

    foreach (range(1, 11) as $time) {
        $this->post(route('staff.inbox.typing', $chat))->assertNoContent();
    }

    $this->post(route('admin.accounts.password', $lea))->assertRedirect();
});

test('two-factor is turned off for someone who lost their phone, but never your own', function () {
    $carla = staff(Role::Accounting, 'Carla Reyes');
    DB::table('sessions')->insert(['id' => 'her-laptop', 'user_id' => $carla->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin)->delete(route('admin.accounts.two-factor', $this->admin))->assertInertiaFlash('toast.type', 'error');
    expect($this->admin->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $this->delete(route('admin.accounts.two-factor', $carla))->assertInertiaFlash('toast.type', 'success');
    expect($carla->refresh())->two_factor_secret->toBeNull()->two_factor_recovery_codes->toBeNull()->two_factor_confirmed_at->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $carla->id)->exists())->toBeFalse()
        ->and(AuditPresenter::describe(AuditLog::query()->with('values')->where('event', 'account.two_factor_off')->sole()))->toBe(['Two-factor turned off', null]);

    // It is off already.
    $this->delete(route('admin.accounts.two-factor', $carla))->assertInertiaFlash('toast.type', 'error');

    // Accounting needs it, so she sets it up again before anything else.
    $this->actingAs($carla)->get(route('accounting.payments'))->assertRedirect(route('security.edit'));
    $this->delete(route('admin.accounts.two-factor', $this->admin))->assertRedirect(route('security.edit'));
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
        ->assertInertia(fn (Assert $page) => $page->where('accounts.0.open', ['inquiries' => 1, 'leads' => 0, 'visits' => 0]));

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

test('a sales person with a showroom visit to come keeps the account until someone else has it', function () {
    [$paolo, $bea] = [staff(Role::Sales, 'Paolo Santiago'), staff(Role::Marketing, 'Bea Navarro')];
    $visits = app(ShowroomBookingService::class);
    $booking = $visits->book(leadOf($bea)->load(['client.user', 'owner']), $bea, CarbonImmutable::now()->addDays(3), null);
    $visits->assign($booking, $bea, $paolo);

    $this->actingAs($this->admin)->get(route('admin.accounts', ['q' => 'paolo']))
        ->assertInertia(fn (Assert $page) => $page->where('accounts.0.open.visits', 1));
    $this->post(route('admin.accounts.deactivate', $paolo), ['reason' => 'Left Regray'])->assertInertiaFlash('toast.type', 'error');
    expect($paolo->refresh()->profile?->deactivated_at)->toBeNull();

    $visits->assign($booking, $bea, staff(Role::Sales, 'Kim Abad'));
    $this->post(route('admin.accounts.deactivate', $paolo), ['reason' => 'Left Regray'])->assertInertiaFlash('toast.type', 'success');
});

test('a new role leaves the chats with clients, and keeps the direct ones', function () {
    [$paolo, $kim] = [staff(Role::Sales, 'Paolo Santiago'), staff(Role::Sales, 'Kim Abad')];
    $chats = app(ConversationService::class);
    $direct = $chats->staffChat($paolo, $kim);
    $chats->staffChat($kim, $this->admin);
    $group = function (User $sales): Conversation {
        $inquiry = qualifiedFor($sales);
        $inquiry->update(['status' => InquiryStatus::Cancelled]);

        return $inquiry->conversation;
    };
    [$his, $hers] = [$group($paolo), $group($kim)];
    // A lead owner is in the client's own chat too.
    $bea = $his->inquiry->lead->owner;
    $team = $chats->teamChat($his->inquiry->client->load('lead'));
    $in = fn (User $user): array => Conversation::query()->whereHas('members', fn ($member) => $member->where('user_id', $user->id))->orderBy('id')->pluck('id')->all();
    $to = fn (User $user, string $role) => $this->actingAs($this->admin)
        ->put(route('admin.accounts.update', $user), ['name' => $user->name, 'email' => $user->email, 'role' => $role])->assertInertiaFlash('toast.type', 'success');

    expect($in($bea))->toBe([$his->id, $team->id]);
    // Even a decided lead has to move first, or nobody would answer the client.
    $change = fn () => $this->actingAs($this->admin)->put(route('admin.accounts.update', $bea), ['name' => $bea->name, 'email' => $bea->email, 'role' => 'draftsman']);
    $change()->assertInertiaFlash('toast.message', 'Bea Navarro still has 1 lead. Give them to someone else first.');
    // Both clients were given a lead owner of this name.
    $this->get(route('marketing.leads', ['q' => 'bea nav', 'status' => 'qualified']))->assertInertia(fn (Assert $page) => $page->has('leads', 2));
    $this->get(route('marketing.leads', ['q' => 'joy cruz', 'status' => 'qualified']))->assertInertia(fn (Assert $page) => $page->has('leads', 0));
    app(StaffReassignment::class)->moveLead($this->admin, $his->inquiry->lead, staff(Role::Marketing, 'Joy Cruz'), 'New role');
    $to($bea, 'draftsman');
    $to($paolo, 'draftsman');

    expect($in($bea))->toBe([])
        ->and($in($paolo))->toBe([$direct->id])
        // With the new lead owner.
        ->and($his->members()->count())->toBe(3)
        ->and($direct->type)->toBe(ConversationType::Staff);
    $this->actingAs($paolo->fresh())->get(route('staff.inbox', ['chat' => $his->id]))->assertForbidden();

    // An Administrator can do the work of every team.
    $to($kim, 'administrator');
    expect($in($kim))->toContain($hers->id);
});

test('only the Administrator changes accounts and roles, and never a client’s', function () {
    $lea = staff(Role::Draftsman, 'Lea Gomez');
    $client = User::factory()->create();

    foreach ([staff(Role::Owner), $client] as $other) {
        $this->actingAs($other);
        $this->post(route('admin.accounts.deactivate', $lea), ['reason' => 'No'])->assertForbidden();
        $this->post(route('admin.accounts.password', $lea))->assertForbidden();
        $this->delete(route('admin.accounts.two-factor', $lea))->assertForbidden();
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
            && collect($roles)->firstWhere('value', 'administrator')['editable'] === false
            // Sales uses it on their own pages, where Marketing cannot.
            && ! isset(collect($roles)->firstWhere('value', 'sales')['fixed'][Permission::BookingsAttend->value])
            && isset(collect($roles)->firstWhere('value', 'marketing')['fixed'][Permission::BookingsAttend->value]))
        ->has('groups', count(Permission::GROUPS)));

    $sales = RoleModel::findByName('sales', 'web')->permissions->pluck('name')->all();
    $chosen = [...array_diff($sales, [Permission::BookingsAttend->value]), Permission::ReportsView->value, Permission::QuotationsDecide->value, Permission::BookingsCreate->value];

    $this->put(route('admin.roles.update', 'sales'), ['permissions' => array_values($chosen)])->assertRedirect();

    $after = RoleModel::findByName('sales', 'web')->permissions()->pluck('name')->all();
    expect($after)->toContain(Permission::ReportsView->value)
        ->not->toContain(Permission::BookingsAttend->value)
        // Approving a quotation stays with the owner.
        ->not->toContain(Permission::QuotationsDecide->value)
        // Booking is done on Marketing's pages.
        ->not->toContain(Permission::BookingsCreate->value)
        // A fixed one that opens the role's pages cannot be taken away either.
        ->toContain(Permission::QuotationsSubmit->value)
        ->and(AuditLog::query()->where('event', 'role.permissions_changed')->sole()->user_id)->toBe($this->admin->id);

    // The log names only what changed.
    $this->put(route('admin.roles.update', 'sales'), ['permissions' => array_values(array_diff($chosen, [Permission::ReportsView->value]))])->assertRedirect();
    expect(AuditPresenter::row(AuditLog::query()->with('values')->latest('id')->firstOrFail())['detail'])->toStartWith('Removed: ')->not->toContain('Added');
    $this->put(route('admin.roles.update', 'sales'), ['permissions' => array_values($chosen)])->assertRedirect();

    // Running the seeder again keeps the change.
    (new RolePermissionSeeder)->run();
    expect(RoleModel::findByName('sales', 'web')->permissions()->pluck('name')->all())->toContain(Permission::ReportsView->value)->not->toContain(Permission::BookingsAttend->value);
});

test('each shared page follows its own permission', function () {
    [$paolo, $kim] = [staff(Role::Sales, 'Paolo Santiago'), staff(Role::Sales, 'Kim Abad')];
    $without = fn (Permission $gone) => $this->actingAs($this->admin)->put(route('admin.roles.update', 'sales'), [
        'permissions' => array_column(array_filter(Role::Sales->permissions(), fn (Permission $one): bool => $one !== $gone), 'value'),
    ])->assertRedirect();

    $without(Permission::ChatsDirect);
    $this->actingAs($paolo->fresh())->get(route('staff.inbox'))->assertInertia(fn (Assert $page) => $page
        ->where('colleagues', null)
        ->where('staff.can', fn ($can): bool => $can->contains('calendar.view') && ! $can->contains('chats.direct')));
    $this->post(route('staff.inbox.staff'), ['user_id' => $kim->id])->assertForbidden();
    $this->get(route('staff.notifications'))->assertOk();
    $this->get(route('staff.calendar'))->assertOk();
    $this->getJson(route('staff.places.cities', ['q' => 'pasig']))->assertOk();
    $this->get(route('staff.inquiries.edit', qualifiedFor($paolo)))->assertOk();

    $without(Permission::CalendarView);
    $this->actingAs($paolo->fresh())->get(route('staff.calendar'))->assertForbidden();
    $this->get(route('staff.inbox'))->assertInertia(fn (Assert $page) => $page->has('colleagues'));

    // Clients have none of these pages.
    $this->actingAs(User::factory()->create());

    foreach (['staff.inbox', 'staff.notifications', 'staff.calendar', 'staff.places.cities'] as $page) {
        $this->get(route($page))->assertForbidden();
    }
});

test('the Administrator role cannot be changed', function () {
    $this->actingAs($this->admin)->put(route('admin.roles.update', 'administrator'), ['permissions' => []])->assertRedirect();

    expect(RoleModel::findByName('administrator', 'web')->permissions()->count())->toBe(count(Permission::cases()));
});
