<?php

use App\Enums\InquiryStatus;
use App\Enums\LoyaltyEntryType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
use App\Enums\Role;
use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Models\LoyaltyBenefit;
use App\Models\LoyaltyEntry;
use App\Models\LoyaltyTier;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Queries\LoyaltyClients;
use App\Support\Settings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
    $this->tier = fn (string $name): LoyaltyTier => LoyaltyTier::query()->where('name', $name)->sole();
    $this->benefit = fn (string $name): LoyaltyBenefit => LoyaltyBenefit::query()->where('name', $name)->sole();
});

test('only the Administrator opens the Loyalty pages or changes them', function () {
    $pages = ['admin.loyalty.points', 'admin.loyalty.history', 'admin.loyalty.tiers', 'admin.loyalty.benefits', 'admin.loyalty.rules'];

    foreach ([staff(Role::Owner), staff(Role::Accounting), staff(Role::Sales), User::factory()->create()] as $other) {
        foreach ($pages as $page) {
            expect($this->actingAs($other)->get(route($page))->status())->not->toBe(200);
        }

        $this->post(route('admin.loyalty.tiers.store'), ['name' => 'Mine', 'lifetime_from' => '5', 'rate' => '90']);
        $this->patch(route('admin.loyalty.rules.update'), ['value' => '900', 'minimum' => '1']);
    }

    expect(LoyaltyTier::query()->count())->toBe(4)->and(app(Settings::class)->pointValue())->toBe(0.25);

    foreach ($pages as $page) {
        $this->actingAs($this->admin)->get(route($page))->assertOk();
    }
});

test('lifetime purchases are the total before VAT of completed and fully paid inquiries, and set the tier', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $inquiry = qualifiedFor($paolo);
    $total = (float) acceptedFor($inquiry, $paolo)->total;
    $of = fn () => app(LoyaltyClients::class)->query()->whereKey($inquiry->client_id)->sole();
    $request = PaymentRequest::query()->create(['quotation_id' => $inquiry->quotations()->sole()->id, 'type' => PaymentRequestType::AddedInitial, 'amount' => $total, 'requested_by' => $this->admin->id]);
    $payment = Payment::query()->create(['payment_request_id' => $request->id, 'method' => PaymentMethod::Cash, 'amount' => $total - 1, 'received_at' => now(), 'confirmed_at' => now(), 'recorded_by' => $this->admin->id]);
    $inquiry->update(['status' => InquiryStatus::Completed]);

    // One peso is still missing.
    expect((float) $of()->lifetime)->toBe(0.0);

    $payment->update(['amount' => $total]);
    $lifetime = (float) $of()->lifetime;
    expect($lifetime)->toBe(round($total / 1.12, 2))->and($of()->tier_id)->toBe(($this->tier)('Silver')->id);

    // A tier that starts exactly there takes the client in.
    ($this->tier)('Gold')->update(['lifetime_from' => $lifetime]);
    expect($of()->tier_id)->toBe(($this->tier)('Gold')->id);

    $inquiry->update(['status' => InquiryStatus::Cancelled]);
    expect((float) $of()->lifetime)->toBe(0.0);
});

test('opening points are entered once, with a reason, and show in the history', function () {
    $client = leadOf(staff(Role::Marketing))->client;
    $this->actingAs($this->admin)->get(route('admin.loyalty.points'))->assertInertia(fn (Assert $page) => $page->has('clients', 0));
    // A search finds a client with nothing yet.
    $this->get(route('admin.loyalty.points', ['q' => $client->full_name]))->assertInertia(fn (Assert $page) => $page->has('clients', 1)->where('clients.0.can_open', true)->where('clients.0.status', 'none'));

    $this->post(route('admin.loyalty.points.open', $client), ['points' => '0', 'reason' => ''])->assertSessionHasErrors(['points', 'reason']);
    $this->post(route('admin.loyalty.points.open', $client), ['points' => '2400', 'reason' => 'Left in Regray'])->assertSessionHasNoErrors();
    $this->post(route('admin.loyalty.points.open', $client), ['points' => '9000', 'reason' => 'Again']);

    expect(LoyaltyEntry::query()->sole())->points->toBe(2400)->type->toBe(LoyaltyEntryType::Opening)->point_value->toBe('0.25');
    $log = AuditLog::query()->with('values', 'subject')->where('event', 'points.opened')->sole();
    expect($log->reason)->toBe('Left in Regray')->and(AuditPresenter::describe($log))->toBe(['Opening points entered', '2,400 points'])->and(AuditPresenter::kind($log->event))->toBe('loyalty');

    $this->get(route('admin.loyalty.points'))->assertInertia(fn (Assert $page) => $page
        ->where('clients.0.points', 2400)->where('clients.0.worth', '₱600.00')->where('clients.0.status', 'ready')->where('clients.0.tier', 'Silver')->where('clients.0.can_open', false)
        ->where('figures.points', 2400)->where('figures.ready', 1)->where('figures.earned', 0));
    $this->get(route('admin.loyalty.history', ['change' => 'opening', 'when' => 'today']))->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.after', 2400));
    $this->get(route('admin.loyalty.history', ['change' => 'used']))->assertInertia(fn (Assert $page) => $page->has('entries', 0));
});

test('wrong opening points are removed with a reason, until the points change', function () {
    $client = leadOf(staff(Role::Marketing))->client;
    $enter = fn (string $points) => $this->actingAs($this->admin)->post(route('admin.loyalty.points.open', $client), ['points' => $points, 'reason' => 'Left in Regray']);
    $remove = fn (string $reason = 'One zero too many') => $this->actingAs($this->admin)->delete(route('admin.loyalty.points.remove', $client), ['reason' => $reason]);
    $enter('24000');

    $this->actingAs(staff(Role::Sales))->delete(route('admin.loyalty.points.remove', $client), ['reason' => 'x'])->assertForbidden();
    $remove('')->assertSessionHasErrors('reason');
    $this->get(route('admin.loyalty.history'))->assertInertia(fn (Assert $page) => $page->where('entries.0.can_remove', true));
    $remove()->assertRedirect();
    $remove();

    expect(LoyaltyEntry::query()->count())->toBe(0);
    $log = AuditLog::query()->with('values', 'subject')->where('event', 'points.opening_removed')->sole();
    expect($log->reason)->toBe('One zero too many')->and(AuditPresenter::describe($log))->toBe(['Opening points removed', '24,000 points'])->and(AuditPresenter::kind($log->event))->toBe('loyalty');

    $enter('2400');
    LoyaltyEntry::query()->create(['client_id' => $client->id, 'type' => 'used', 'points' => -1000, 'point_value' => '0.25']);
    $this->get(route('admin.loyalty.history'))->assertInertia(fn (Assert $page) => $page->where('entries.0.can_remove', false)->where('entries.1.can_remove', false));
    $remove();
    expect((int) LoyaltyEntry::query()->sum('points'))->toBe(1400);
});

test('the history filters by dates and adds up the points after each change', function () {
    $client = leadOf(staff(Role::Marketing))->client;

    foreach ([['earned', 3000, 40], ['used', -1000, 5]] as [$type, $points, $days]) {
        $this->travelTo(now()->subDays($days), fn () => LoyaltyEntry::query()->create(['client_id' => $client->id, 'type' => $type, 'points' => $points, 'point_value' => '0.25']));
    }

    $this->actingAs($this->admin)->get(route('admin.loyalty.history'))->assertInertia(fn (Assert $page) => $page->has('entries', 2)->where('entries.0.after', 2000)->where('entries.0.worth', '₱250.00')->where('entries.1.after', 3000));
    $this->get(route('admin.loyalty.history', ['when' => 'month']))->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.points', -1000));
    $this->get(route('admin.loyalty.history', ['when' => 'dates', 'to' => now()->subDays(20)->format('Y-m-d')]))->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.points', 3000));
});

test('a tier is added and changed, each with its own amount', function () {
    $this->actingAs($this->admin)->post(route('admin.loyalty.tiers.store'), ['name' => 'Diamond', 'lifetime_from' => '5000000', 'rate' => '4'])->assertSessionHasErrors('lifetime_from');
    $this->post(route('admin.loyalty.tiers.store'), ['name' => 'Gold', 'lifetime_from' => '20000000', 'rate' => '101'])->assertSessionHasErrors(['name', 'rate']);
    $this->post(route('admin.loyalty.tiers.store'), ['name' => 'Diamond', 'lifetime_from' => '20000000', 'rate' => '4'])->assertSessionHasNoErrors();
    $this->patch(route('admin.loyalty.tiers.update', ($this->tier)('Gold')), ['name' => 'Gold', 'lifetime_from' => '1500000', 'rate' => '1.75'])->assertSessionHasNoErrors();

    expect(($this->tier)('Diamond')->rate)->toBe('4.00')
        ->and(($this->tier)('Gold'))->lifetime_from->toBe('1500000.00')->rate->toBe('1.75')
        ->and(AuditLog::query()->where('event', 'catalog.updated')->sole()->values->pluck('new_value', 'field')->all())->toBe(['lifetime_from' => '1500000.00', 'rate' => '1.75']);
});

test('a tier never earns back more than a higher one', function () {
    $save = fn (string $name, string $rate) => $this->actingAs($this->admin)
        ->patch(route('admin.loyalty.tiers.update', ($this->tier)($name)), ['name' => $name, 'lifetime_from' => (float) ($this->tier)($name)->lifetime_from, 'rate' => $rate]);

    // Gold is 1.5%, between Silver at 1% and Platinum at 2%.
    $save('Gold', '2.01')->assertSessionHasErrors('rate');
    $save('Gold', '0.99')->assertSessionHasErrors('rate');
    $save('Silver', '1.51')->assertSessionHasErrors('rate');
    $this->post(route('admin.loyalty.tiers.store'), ['name' => 'Diamond', 'lifetime_from' => '20000000', 'rate' => '2.5'])->assertSessionHasErrors('rate');
    expect(($this->tier)('Gold')->rate)->toBe('1.50');

    $save('Gold', '2')->assertSessionHasNoErrors();

    // One that no longer fits stays archived.
    $bronze = LoyaltyTier::query()->create(['name' => 'Bronze', 'lifetime_from' => '500000', 'rate' => '3', 'archived_at' => now()]);
    $this->post(route('admin.loyalty.tiers.restore', $bronze))->assertInertiaFlash('toast.type', 'error');
    expect($bronze->refresh()->archived_at)->not->toBeNull();
});

test('the first tier stays at 0 and cannot be archived', function () {
    $silver = ($this->tier)('Silver');
    $this->actingAs($this->admin)->patch(route('admin.loyalty.tiers.update', $silver), ['name' => 'Silver', 'lifetime_from' => '100', 'rate' => '1'])->assertSessionHasErrors('lifetime_from');
    $this->delete(route('admin.loyalty.tiers.archive', $silver));

    expect($silver->refresh())->archived_at->toBeNull()->lifetime_from->toBe('0.00');
});

test('a tier is archived once no benefit starts from it, and its place can be taken', function () {
    $gold = ($this->tier)('Gold');
    $this->actingAs($this->admin)->delete(route('admin.loyalty.tiers.archive', $gold));
    expect($gold->refresh()->archived_at)->toBeNull();

    $gold->benefits->each(fn (LoyaltyBenefit $benefit) => $this->patch(route('admin.loyalty.benefits.update', $benefit), ['name' => $benefit->name, 'tier' => ($this->tier)('Platinum')->id])->assertSessionHasNoErrors());
    $this->delete(route('admin.loyalty.tiers.archive', $gold));
    expect($gold->refresh()->archived_at)->not->toBeNull();
    $this->get(route('admin.loyalty.tiers', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page->has('tiers', 1)->where('tiers.0.archived_by', 'Andrea Villanueva'));

    // Another tier starts at its amount now, so it cannot come back.
    $rose = LoyaltyTier::query()->create(['name' => 'Rose', 'lifetime_from' => '1000000', 'rate' => '1.5']);
    $this->post(route('admin.loyalty.tiers.restore', $gold));
    expect($gold->refresh()->archived_at)->not->toBeNull();

    $rose->delete();
    $this->post(route('admin.loyalty.tiers.restore', $gold));
    expect($gold->refresh()->archived_at)->toBeNull();
});

test('a benefit is hidden, archived and restored, and the Rewards page follows', function () {
    $benefit = ($this->benefit)('Extended price validity');
    $names = fn (): array => collect($this->get(route('rewards'))->viewData('page')['props']['benefits'])->pluck('name')->all();
    expect($names())->toHaveCount(7)->toContain($benefit->name);

    $this->actingAs($this->admin)->patch(route('admin.loyalty.benefits.show', $benefit), ['on' => false])->assertRedirect();
    expect($names())->toHaveCount(6)->not->toContain($benefit->name);

    $this->patch(route('admin.loyalty.benefits.show', $benefit), ['on' => true]);
    $this->delete(route('admin.loyalty.benefits.archive', $benefit));
    expect($names())->not->toContain($benefit->name);

    $this->post(route('admin.loyalty.benefits.restore', $benefit));
    expect($benefit->refresh())->archived_at->toBeNull()->is_active->toBeFalse();
    $this->post(route('admin.loyalty.benefits.store'), ['name' => 'Free design consultation', 'tier' => 999])->assertSessionHasErrors('tier');
    $this->post(route('admin.loyalty.benefits.store'), ['name' => 'Free design consultation', 'tier' => ($this->tier)('Black')->id])->assertSessionHasNoErrors();
    expect($names())->toContain('Free design consultation')
        ->and(AuditLog::query()->whereIn('event', ['catalog.switched', 'catalog.archived', 'catalog.restored', 'catalog.created'])->count())->toBe(5);
});

test('the points rules change what points are worth, on the website too', function () {
    $this->actingAs($this->admin)->patch(route('admin.loyalty.rules.update'), ['value' => '0', 'minimum' => '0'])->assertSessionHasErrors(['value', 'minimum']);
    $this->patch(route('admin.loyalty.rules.update'), ['value' => '0.5', 'minimum' => '1000'])->assertSessionHasNoErrors();

    app()->forgetScopedInstances();
    expect(app(Settings::class)->pointValue())->toBe(0.5)
        ->and(AuditLog::query()->where('event', 'settings.changed')->sole()->values->pluck('new_value', 'field')->all())->toBe(['points.value' => '0.5']);
    $this->get(route('rewards'))->assertInertia(fn (Assert $page) => $page->where('pointValue', 0.5)->where('tiers.1', ['name' => 'Gold', 'from' => 1_000_000, 'rate' => '1.5']));
});

test('points are whole, and never one short from rounding', function () {
    expect(($this->tier)('Gold')->pointsFor(100_000, 0.25))->toBe(6000)
        ->and(($this->tier)('Silver')->pointsFor(49, 0.25))->toBe(1)
        ->and(($this->tier)('Silver')->pointsFor(290, 0.29))->toBe(10);
});
