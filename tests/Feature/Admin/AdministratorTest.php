<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\QuotationTermSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
});

test('the Administrator lands on the approvals, with their own menu counts', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))->assertRedirect(route('admin.approvals'));
    $this->get(route('admin.approvals'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/approvals')
        ->where('staff.role', 'Administrator')
        ->has('staff.counts.approvals')
        ->has('staff.counts.links')
        ->has('staff.counts.checks')
        ->has('staff.counts.inbox'));
});

test('the Administrator must turn on two-factor first', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Administrator->value);

    $this->actingAs($admin)->get(route('admin.accounts'))->assertRedirect(route('security.edit'));
});

test('the Administrator passes every permission check', function () {
    foreach (Permission::cases() as $permission) {
        expect($this->admin->can($permission->value))->toBeTrue("{$permission->value} is refused");
    }
});

test('a policy still checks the step, so nothing is done out of order', function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $inquiry = qualifiedFor($paolo);

    // They open every inquiry, but the quotation is Sales' to write.
    expect(Gate::forUser($this->admin)->allows('view', $inquiry))->toBeTrue()
        ->and(Gate::forUser($this->admin)->allows('quote', $inquiry))->toBeFalse();

    $quotation = submittedFor($inquiry, $paolo);
    $this->actingAs($this->admin)->post(route('owner.approvals.decide', $quotation), [
        'version' => $quotation->submitted_at->getTimestamp(),
        'decision' => 'approved',
    ])->assertRedirect();

    // Approved under their own name and role, never as the owner.
    expect($quotation->refresh()->approval->decided_by)->toBe($this->admin->id)
        ->and(AuditLog::query()->where('event', 'quotation.approved')->sole()->role)->toBe('administrator');

    // Once decided, it is not waiting, so it cannot be decided again.
    $this->get(route('owner.approvals.show', $quotation))->assertRedirect(route('owner.inquiries.show', $inquiry));
});

test('the approvals list every kind that waits, each opening on the page that gives it', function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $quotation = submittedFor(qualifiedFor($paolo), $paolo);

    $this->actingAs($this->admin)->get(route('admin.approvals'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.kind.label', 'Quotation')
        ->where('waiting.0.waiting_for', 'Owner')
        ->where('waiting.0.url', route('owner.approvals.show', $quotation, absolute: false)));

    $this->get(route('owner.approvals.show', $quotation))->assertOk();
});

test('only the Administrator opens the Administrator pages', function (Role $role) {
    $this->actingAs(staff($role));

    foreach (['admin.approvals', 'admin.accounts', 'admin.roles', 'admin.people', 'admin.prices', 'admin.holidays', 'admin.settings', 'admin.legal'] as $page) {
        $this->get(route($page))->assertForbidden();
    }
})->with([Role::Owner, Role::Marketing, Role::Sales, Role::Accounting, Role::SupplyOperations]);

test('a client opens none of them', function () {
    $client = User::factory()->create();

    $this->actingAs($client)->get(route('admin.accounts'))->assertForbidden();
});

test('the Administrator reads every inquiry and every group chat, as the owner does', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $inquiry = qualifiedFor($paolo);

    $this->actingAs($this->admin)->get(route('owner.inquiries.show', $inquiry))->assertOk();
    expect(Gate::forUser($this->admin)->allows('view', $inquiry->conversation))->toBeTrue();
});

test('the Administrator is not mistaken for Marketing on shared pages', function () {
    leadOf(null, 'Grace Uy');

    $this->actingAs($this->admin)->get(route('staff.inbox'))->assertInertia(fn (Assert $page) => $page
        ->where('filters', ['all', 'unread', 'group']));
});
