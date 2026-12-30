<?php

use App\Enums\BookingStatus;
use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\LoyaltyEntryType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ConversationMember;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Services\ConversationService;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
});

test('a claimed lead moves to another Marketing user with its chats, and both hear of it', function () {
    Notification::fake();
    [$bea, $nina] = [staff(Role::Marketing, 'Bea Navarro'), staff(Role::Marketing, 'Nina Valdez')];
    $lead = leadOf($bea);
    $team = app(ConversationService::class)->teamChat($lead->client);
    app(ConversationService::class)->addMember($team, $bea->id);

    $this->actingAs($this->admin)->post(route('admin.leads.move', $lead), ['owner_id' => $nina->id, 'reason' => 'Bea is on leave'])->assertRedirect();

    expect($lead->refresh()->owner_id)->toBe($nina->id)
        ->and(ConversationMember::query()->where(['conversation_id' => $team->id, 'user_id' => $bea->id])->value('left_at'))->not->toBeNull()
        ->and(ConversationMember::query()->where(['conversation_id' => $team->id, 'user_id' => $nina->id])->whereNull('left_at')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'lead.reassigned')->sole()->reason)->toBe('Bea is on leave');

    Notification::assertSentTo($nina, fn (WorkNotice $notice): bool => $notice->kind === 'lead.reassigned');
    Notification::assertSentTo($bea, fn (WorkNotice $notice): bool => $notice->kind === 'lead.reassigned');
});

test('a lead moves only to Marketing, with a reason', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $lead = leadOf($bea);

    $this->actingAs($this->admin)->post(route('admin.leads.move', $lead), ['owner_id' => staff(Role::Sales)->id, 'reason' => 'x'])->assertSessionHasErrors('owner_id');
    $this->post(route('admin.leads.move', $lead), ['owner_id' => staff(Role::Marketing)->id, 'reason' => ''])->assertSessionHasErrors('reason');
    expect($lead->refresh()->owner_id)->toBe($bea->id);
});

test('the sales person of an inquiry is replaced, and the group chat follows', function () {
    Notification::fake();
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $kim = staff(Role::Sales, 'Kim Abad');
    $inquiry = qualifiedFor($paolo);

    $this->actingAs($this->admin)->post(route('admin.inquiries.team', $inquiry), ['sales_id' => $kim->id, 'reason' => 'Paolo moved to another branch'])->assertRedirect();

    $inquiry->refresh()->load('staff.user');
    expect($inquiry->assigned(Role::Sales)?->is($kim))->toBeTrue()
        ->and(ConversationMember::query()->where(['conversation_id' => $inquiry->conversation->id, 'user_id' => $kim->id])->whereNull('left_at')->exists())->toBeTrue()
        ->and(ConversationMember::query()->where(['conversation_id' => $inquiry->conversation->id, 'user_id' => $paolo->id])->whereNull('left_at')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'inquiry.staff_replaced')->sole()->reason)->toBe('Paolo moved to another branch');

    // Paolo no longer opens it; Kim does.
    $this->actingAs($paolo)->get(route('sales.inquiries.show', $inquiry))->assertForbidden();
    $this->actingAs($kim)->get(route('sales.inquiries.show', $inquiry))->assertOk();
});

test('a closed inquiry keeps its team', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $inquiry = qualifiedFor($paolo);
    $inquiry->update(['status' => InquiryStatus::Cancelled]);

    $this->actingAs($this->admin)->post(route('admin.inquiries.team', $inquiry), ['sales_id' => staff(Role::Sales)->id, 'reason' => 'x'])->assertRedirect();

    expect($inquiry->refresh()->load('staff.user')->assigned(Role::Sales)?->is($paolo))->toBeTrue();
});

test('a client on file who registers is linked to the new account, or kept apart', function () {
    Notification::fake();
    $lead = leadOf(staff(Role::Marketing, 'Bea Navarro'), 'Grace Uy', account: false, phone: '09175550188');
    $record = $lead->client;
    inquiryOf($lead);

    // Grace registers with the same phone.
    $grace = User::factory()->create(['name' => 'Grace Uy']);
    Client::create(['user_id' => $grace->id, 'full_name' => 'Grace Uy'])->savePhone('0917 555 0188');

    $this->actingAs($this->admin)->get(route('admin.clients'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/clients')
        ->where('counts', ['all' => 2, 'link' => 1, 'none' => 1])
        // The record that needs the Administrator comes before the newer client.
        ->where('clients.0.id', $record->id)
        ->where('clients.0.match.user_id', $grace->id)
        ->where('clients.0.match.same', ['phone'])
        ->where('clients.1.has_account', true)
        ->where('staff.counts.links', 1));

    $this->post(route('admin.clients.link', [$record, $grace]))->assertRedirect();

    expect($record->refresh()->user_id)->toBe($grace->id)
        ->and(Client::query()->where('user_id', $grace->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'client.linked')->exists())->toBeTrue();
    Notification::assertSentTo($lead->owner, fn (WorkNotice $notice): bool => $notice->kind === 'client.linked');
    $this->get(route('admin.clients'))->assertInertia(fn (Assert $page) => $page->where('counts.link', 0));
});

test('a match said to be a different person stays hidden', function () {
    $record = leadOf(null, 'Grace Uy', account: false, phone: '09175550188')->client;
    $other = User::factory()->create(['name' => 'Grace Ong']);
    Client::create(['user_id' => $other->id, 'full_name' => 'Grace Ong'])->contacts()->create([
        'type' => ContactType::Phone, 'value' => ClientContact::normalize(ContactType::Phone, '09175550188'),
    ]);

    $this->actingAs($this->admin)->post(route('admin.clients.separate', [$record, $other]))->assertRedirect();

    expect($record->refresh()->user_id)->toBeNull();
    $this->get(route('admin.clients'))->assertInertia(fn (Assert $page) => $page->where('counts.link', 0));
});

test('Marketing cannot move leads or link clients', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $lead = leadOf($bea);

    $this->actingAs($bea)->post(route('admin.leads.move', $lead), ['owner_id' => $bea->id, 'reason' => 'x'])->assertForbidden();
    $this->get(route('admin.clients'))->assertForbidden();
    $this->post(route('admin.clients.link', [$lead->client, $bea]))->assertForbidden();
    $this->post(route('admin.inquiries.team', inquiryOf($lead)), ['sales_id' => $bea->id, 'reason' => 'x'])->assertForbidden();
});

test('a client opens none of it', function () {
    $lead = leadOf(staff(Role::Marketing));

    $this->actingAs($lead->client->user)->get(route('admin.clients'))->assertForbidden();
    $this->get(route('marketing.leads'))->assertForbidden();
});

test('only an account with the same phone or verified email is linked', function () {
    $record = leadOf(null, 'Grace Uy', account: false, phone: '09175550188')->client;
    $other = User::factory()->create();
    Client::create(['user_id' => $other->id, 'full_name' => 'Someone Else'])->savePhone('0917 555 0999');

    $this->actingAs($this->admin)->post(route('admin.clients.link', [$record, $other]))->assertRedirect();

    expect($record->refresh()->user_id)->toBeNull();
});

test('the client list is searched by name, email and phone, and has a tab for no account', function () {
    leadOf(null, 'Grace Uy', account: false, phone: '09175550188');
    leadOf(null, 'Henry Sy', phone: '09205550131')->client->user->update(['email' => 'henry@example.com']);
    $names = fn (array $query): array => array_column($this->actingAs($this->admin)->get(route('admin.clients', $query))->inertiaProps('clients'), 'name');

    expect($names(['q' => 'grace']))->toBe(['Grace Uy'])
        ->and($names(['q' => '0917 555']))->toBe(['Grace Uy'])
        ->and($names(['q' => 'henry@']))->toBe(['Henry Sy'])
        ->and($names(['q' => '+63 (917) 555-0188']))->toBe(['Grace Uy'])
        // A digit in a name or an email is not a phone number.
        ->and($names(['q' => 'grace5']))->toBe([])
        ->and($names(['q' => '---']))->toBe([])
        ->and($names(['tab' => 'none']))->toBe(['Grace Uy'])
        ->and($names(['tab' => 'link']))->toBe([]);
});

test('the team changes both at once, or not at all', function () {
    [$paolo, $kim, $lea, $marlon] = [staff(Role::Sales, 'Paolo Santiago'), staff(Role::Sales, 'Kim Abad'), staff(Role::Draftsman, 'Lea Gomez'), staff(Role::Draftsman, 'Marlon Cruz')];
    $inquiry = qualifiedFor($paolo, draftsman: $lea);
    $change = fn (array $data) => $this->actingAs($this->admin)->post(route('admin.inquiries.team', $inquiry), ['reason' => 'On leave', ...$data]);

    $change([])->assertSessionHasErrors('sales_id');
    $change(['draftsman_id' => $kim->id])->assertSessionHasErrors('draftsman_id');
    // Lea is the draftsman already, so the sales person stays too.
    $change(['sales_id' => $kim->id, 'draftsman_id' => $lea->id])->assertRedirect();
    expect($inquiry->refresh()->load('staff.user')->assigned(Role::Sales)?->is($paolo))->toBeTrue();

    $change(['sales_id' => $kim->id, 'draftsman_id' => $marlon->id])->assertSessionHasNoErrors();
    $inquiry->refresh()->load('staff.user');
    expect($inquiry->assigned(Role::Sales)?->is($kim))->toBeTrue()
        ->and($inquiry->assigned(Role::Draftsman)?->is($marlon))->toBeTrue()
        ->and(AuditLog::query()->where('event', 'inquiry.staff_replaced')->count())->toBe(2);
});

test('the Administrator works on every claimed lead, and its owner stays the lead owner', function () {
    [$bea, $paolo, $lea] = [staff(Role::Marketing, 'Bea Navarro'), staff(Role::Sales, 'Paolo Santiago'), staff(Role::Draftsman, 'Lea Gomez')];
    $lead = leadOf($bea);
    $inquiry = inquiryOf($lead);

    $this->actingAs($this->admin)->get(route('marketing.leads'))->assertInertia(fn (Assert $page) => $page
        ->has('leads', 1)
        ->where('leads.0.view.owner', 'Bea Navarro')
        // The client's own chat is only for the lead owner.
        ->where('leads.0.view.chat_id', null)
        ->where('owners', [['id' => $bea->id, 'name' => 'Bea Navarro']]));

    $this->post(route('marketing.inquiries.qualify', $inquiry), ['sales_id' => $paolo->id, 'draftsman_id' => $lea->id])
        ->assertRedirect(route('owner.inquiries.show', $inquiry));

    $members = $inquiry->refresh()->conversation->members->pluck('user_id');
    expect($lead->refresh()->owner_id)->toBe($bea->id)
        ->and($members)->toContain($bea->id)
        ->and($members)->not->toContain($this->admin->id);

    // Another Marketing user still sees only their own.
    $this->actingAs(staff(Role::Marketing))->get(route('marketing.leads'))->assertInertia(fn (Assert $page) => $page->has('leads', 0)->where('owners', null));
});

test('the Administrator books a visit for any lead and asks a sales person at once', function () {
    [$bea, $paolo] = [staff(Role::Marketing, 'Bea Navarro'), staff(Role::Sales, 'Paolo Santiago')];
    $lead = leadOf($bea);
    $visit = ['client_id' => $lead->client_id, 'date' => now()->addWeek()->next('Tuesday')->format('Y-m-d'), 'time' => '10:00'];

    $this->actingAs(staff(Role::Marketing))->post(route('marketing.visits.store'), $visit)->assertForbidden();
    $this->actingAs($this->admin)->post(route('marketing.visits.store'), [...$visit, 'sales_id' => $bea->id])->assertSessionHasErrors('sales_id');
    $this->post(route('marketing.visits.store'), [...$visit, 'sales_id' => $paolo->id])->assertRedirect(route('marketing.visits'));

    $booking = $lead->bookings()->sole();
    expect($booking->status)->toBe(BookingStatus::AwaitingSales)
        ->and($booking->sales_id)->toBe($paolo->id);

    $this->get(route('marketing.visits'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.about', 'Lead of Bea Navarro')
        ->where('booking.clients.0.id', $lead->client_id));
    $this->actingAs($bea)->get(route('marketing.visits'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.about', 'Your lead')
        ->where('booking', null));
});

test('points follow the client who is linked, unless both records have some', function () {
    $record = leadOf(null, 'Grace Uy', account: false, phone: '09175550188')->client;
    $grace = User::factory()->create(['name' => 'Grace Uy']);
    $made = Client::create(['user_id' => $grace->id, 'full_name' => 'Grace Uy']);
    $made->savePhone('0917 555 0188');
    $opening = ['type' => LoyaltyEntryType::Opening, 'points' => 500, 'point_value' => 1];
    $made->loyaltyEntries()->create($opening);
    $entry = $record->loyaltyEntries()->create($opening);

    $this->actingAs($this->admin)->post(route('admin.clients.link', [$record, $grace]))->assertRedirect();
    expect($record->refresh()->user_id)->toBeNull();

    $entry->delete();
    $this->post(route('admin.clients.link', [$record, $grace]))->assertRedirect();
    expect($record->refresh()->user_id)->toBe($grace->id)
        ->and((int) $record->loyaltyEntries()->sum('points'))->toBe(500);
    $this->get(route('admin.clients'))->assertInertia(fn (Assert $page) => $page->where('clients.0.points', 500)->has('clients.0.tier'));
});

test('only an account that matches is kept apart', function () {
    $record = leadOf(null, 'Grace Uy', account: false, phone: '09175550188')->client;
    $other = User::factory()->create();
    Client::create(['user_id' => $other->id, 'full_name' => 'Someone Else'])->savePhone('0917 555 0999');

    $this->actingAs($this->admin)->post(route('admin.clients.separate', [$record, $other]))->assertRedirect();
    $this->assertDatabaseEmpty('client_link_dismissals');
    expect(AuditLog::query()->where('event', 'client.link_dismissed')->exists())->toBeFalse();
});
