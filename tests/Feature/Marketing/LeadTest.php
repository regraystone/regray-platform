<?php

use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Lead;
use App\Services\ConversationService;
use App\Services\LeadService;
use App\Services\ShowroomBookingService;
use App\Support\LocalTime;
use Inertia\Testing\AssertableInertia as Assert;

test('the first to claim becomes the owner, and the second is told who was first', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $nina = staff(Role::Marketing, 'Nina Valdez');
    $lead = leadOf();

    $this->actingAs($bea)->post(route('marketing.leads.claim', $lead))->assertRedirect();
    $this->actingAs($nina)->from(route('marketing.leads'))->post(route('marketing.leads.claim', $lead))
        ->assertRedirect(route('marketing.leads'))
        ->assertInertiaFlash('toast.message', 'Bea Navarro claimed Jonas Herrera first.');

    expect($lead->refresh())->owner_id->toBe($bea->id)->status()->toBe(LeadStatus::Claimed)
        ->and(AuditLog::query()->where('event', 'lead.claimed')->count())->toBe(1);
});

test('two people claiming at the same moment leave one owner', function () {
    $bea = staff(Role::Marketing);
    $nina = staff(Role::Marketing);
    $lead = leadOf();
    // Both opened the page while the lead was unclaimed.
    $stale = Lead::query()->findOrFail($lead->id);

    app(LeadService::class)->claim($lead, $bea);

    expect(fn () => app(LeadService::class)->claim($stale, $nina))->toThrow(ActionBlocked::class)
        ->and($lead->refresh()->owner_id)->toBe($bea->id);
});

test('Sales and clients cannot claim', function () {
    $lead = leadOf();

    $this->actingAs(staff(Role::Sales))->post(route('marketing.leads.claim', $lead))->assertForbidden();
    $this->actingAs($lead->client->user)->post(route('marketing.leads.claim', $lead))->assertForbidden();
});

test('a client has one lead, and Marketing hears about it once', function () {
    $bea = staff(Role::Marketing);
    $client = Client::create(['full_name' => 'Sofia Tan']);

    $first = app(LeadService::class)->openFor($client, LeadSource::Chat);
    $second = app(LeadService::class)->openFor($client, LeadSource::Form);

    expect($second->id)->toBe($first->id)
        ->and($second->source)->toBe(LeadSource::Chat)
        ->and($bea->notifications()->where('type', 'lead.unclaimed')->count())->toBe(1);
});

test('the Leads page shows only the user’s own leads, with the next step', function () {
    $bea = staff(Role::Marketing);
    $nina = staff(Role::Marketing);
    $elena = leadOf($bea, 'Elena Cruz', phone: '09175550119');
    $inquiry = inquiryOf($elena);
    leadOf($bea, 'Grace Uy', phone: '09205550155');
    leadOf($nina, 'Someone Else', phone: '09205550199');

    $this->actingAs($bea)->get(route('marketing.leads'))->assertInertia(fn (Assert $page) => $page
        ->where('paging.total', 2)
        ->has('leads', 2)
        ->where('leads.0.name', 'Grace Uy')
        ->where('leads.0.next.kind', 'create')
        ->where('leads.1.next.kind', 'decide')
        ->where('qualify.reference', $inquiry->reference));
});

test('a lead has what its view window and its menu show', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $open = leadOf($bea, 'Elena Cruz', phone: '09175550119');
    $inquiry = inquiryOf($open);
    $open->notes()->create(['user_id' => $bea->id, 'body' => 'Call after lunch.']);
    app(ShowroomBookingService::class)->book($open, $bea, LocalTime::now()->addDays(3)->setTime(11, 0), null);
    app(LeadService::class)->markLost(inquiryOf(leadOf($bea, 'Pia Lorenzo', phone: '09175550120')), $bea, 'No reply.');

    $this->actingAs($bea)->get(route('marketing.leads'))->assertInertia(fn (Assert $page) => $page
        ->has('leads', 1)
        ->where('leads.0.can_qualify', true)
        ->where('leads.0.view.client_id', $open->client_id)
        ->where('leads.0.view.phone', '0917 555 0119')
        ->where('leads.0.view.owner', 'Bea Navarro')
        ->where('leads.0.view.lost_reason', null)
        ->where('leads.0.view.inquiries.0.reference', $inquiry->reference)
        ->where('leads.0.view.visits.0.status.label', 'No sales person')
        ->where('leads.0.view.notes.0.body', 'Call after lunch.'));

    $this->get(route('marketing.leads', ['status' => 'lost']))->assertInertia(fn (Assert $page) => $page
        ->where('leads.0.can_qualify', false)
        ->where('leads.0.view.lost_reason', 'No reply.'));
});

test('the Leads list opens one page at a time, and the last one when the page is gone', function () {
    $bea = staff(Role::Marketing);
    foreach (range(1, 12) as $number) {
        leadOf($bea, "Client {$number}", phone: sprintf('091755501%02d', $number));
    }
    leadOf(staff(Role::Marketing), 'Someone Else', phone: '09205550199');
    $open = fn (array $query) => $this->actingAs($bea)->get(route('marketing.leads', $query))->assertOk();

    $open([])->assertInertia(fn (Assert $page) => $page
        ->has('leads', 10)->where('leads.0.name', 'Client 12')->where('leads.9.name', 'Client 3')
        ->where('paging', ['page' => 1, 'last' => 2, 'from' => 1, 'to' => 10, 'total' => 12]));
    $open(['page' => 2])->assertInertia(fn (Assert $page) => $page
        ->has('leads', 2)->where('leads.0.name', 'Client 2')->where('leads.1.name', 'Client 1')
        ->where('paging', ['page' => 2, 'last' => 2, 'from' => 11, 'to' => 12, 'total' => 12]));
    $open(['page' => 9])->assertInertia(fn (Assert $page) => $page->has('leads', 2)->where('paging.page', 2));
    $open(['page' => 'x'])->assertInertia(fn (Assert $page) => $page->has('leads', 10)->where('paging.page', 1));
    $open(['page' => 2, 'q' => 'Client 12'])->assertInertia(fn (Assert $page) => $page->has('leads', 1)->where('paging.page', 1));
    $open(['q' => 'nobody'])->assertInertia(fn (Assert $page) => $page->has('leads', 0)->where('paging.last', 1));
});

test('the Leads list filters the user’s own leads by status and search', function () {
    $bea = staff(Role::Marketing);
    leadOf($bea, 'Elena Cruz', phone: '09175550119');
    $lost = inquiryOf(leadOf($bea, 'Pia Lorenzo', phone: '09175550120'));
    app(LeadService::class)->markLost($lost, $bea, 'No reply.');
    leadOf(staff(Role::Marketing), 'Elena Other', phone: '09175550121');

    $open = fn (array $query) => $this->actingAs($bea)->get(route('marketing.leads', $query));

    $open(['status' => 'lost'])->assertInertia(fn (Assert $page) => $page->has('leads', 1)->where('leads.0.name', 'Pia Lorenzo'));
    $open(['q' => 'elena'])->assertInertia(fn (Assert $page) => $page->has('leads', 1)->where('leads.0.name', 'Elena Cruz'));
    $open(['q' => $lost->reference, 'status' => 'lost'])->assertInertia(fn (Assert $page) => $page->has('leads', 1));
    $open(['q' => '100%'])->assertInertia(fn (Assert $page) => $page->has('leads', 0));
});

test('qualifying assigns the team, opens the group chat and moves to Negotiation', function () {
    $bea = staff(Role::Marketing);
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $lea = staff(Role::Draftsman, 'Lea Gomez');
    $inquiry = inquiryOf(leadOf($bea));

    $this->actingAs($bea)->post(route('marketing.inquiries.qualify', $inquiry), [
        'sales_id' => $paolo->id, 'draftsman_id' => $lea->id, 'note' => 'Prefers calls after 5 PM.',
    ])->assertRedirect(route('marketing.inquiries.show', $inquiry));

    $inquiry->refresh();

    expect($inquiry->status)->toBe(InquiryStatus::Negotiation)
        ->and($inquiry->lead->status())->toBe(LeadStatus::Qualified)
        ->and($inquiry->assigned(Role::Sales)->id)->toBe($paolo->id)
        ->and($inquiry->assigned(Role::Draftsman)->id)->toBe($lea->id)
        ->and($inquiry->notes()->value('body'))->toBe('Prefers calls after 5 PM.')
        ->and($inquiry->statusHistory->pluck('status')->all())->toBe([InquiryStatus::Pending, InquiryStatus::Negotiation])
        ->and($inquiry->conversation->members->pluck('role', 'user_id')->all())->toEqual([
            $inquiry->client->user_id => 'member', $paolo->id => 'member', $lea->id => 'member', $bea->id => 'reader',
        ]);

    foreach ([$paolo, $lea, $inquiry->client->user] as $person) {
        expect($person->notifications()->where('type', 'inquiry.qualified')->count())->toBe(1);
    }

    // The lead owner reads the group chat, and does not write in it.
    $this->actingAs($bea)->get(route('staff.inbox', ['chat' => $inquiry->conversation->id]))->assertOk();
    $this->actingAs($bea)->post(route('staff.inbox.send', $inquiry->conversation), ['body' => 'Hello'])->assertForbidden();
});

test('a client with no account gets no group chat', function () {
    $bea = staff(Role::Marketing);
    $inquiry = inquiryOf(leadOf($bea, account: false));

    $this->actingAs($bea)->post(route('marketing.inquiries.qualify', $inquiry), [
        'sales_id' => staff(Role::Sales)->id, 'draftsman_id' => staff(Role::Draftsman)->id,
    ])->assertRedirect();

    expect($inquiry->refresh())->status->toBe(InquiryStatus::Negotiation)->conversation->toBeNull();
});

test('qualifying needs one real sales person and one real draftsman', function () {
    $bea = staff(Role::Marketing);
    $inquiry = inquiryOf(leadOf($bea));

    $this->actingAs($bea)->post(route('marketing.inquiries.qualify', $inquiry), [
        'sales_id' => staff(Role::Draftsman)->id, 'draftsman_id' => $bea->id,
    ])->assertSessionHasErrors(['sales_id', 'draftsman_id']);

    expect($inquiry->refresh()->status)->toBe(InquiryStatus::Pending);
});

test('a lost lead needs a reason the client never sees', function () {
    $bea = staff(Role::Marketing);
    $inquiry = inquiryOf(leadOf($bea));

    $this->actingAs($bea)->post(route('marketing.inquiries.lost', $inquiry), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($bea)->post(route('marketing.inquiries.lost', $inquiry), ['reason' => 'The budget is too small.'])->assertRedirect();

    expect($inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled)
        ->and($inquiry->lead->status())->toBe(LeadStatus::Lost)
        ->and(json_encode($inquiry->client->user->notifications->pluck('data')))->not->toContain('budget')
        ->and(AuditLog::query()->where('event', 'lead.lost')->value('reason'))->toBe('The budget is too small.');

    // A later inquiry opens the lead again, with the same owner.
    $later = inquiryOf($inquiry->lead->refresh());
    expect($later->lead->refresh())->status()->toBe(LeadStatus::Claimed)->owner_id->toBe($bea->id);
});

test('an inquiry is decided only once', function () {
    $bea = staff(Role::Marketing);
    $inquiry = inquiryOf(leadOf($bea));
    app(LeadService::class)->markLost($inquiry, $bea, 'No reply.');

    $this->actingAs($bea)->post(route('marketing.inquiries.qualify', $inquiry), [
        'sales_id' => staff(Role::Sales)->id, 'draftsman_id' => staff(Role::Draftsman)->id,
    ])->assertInertiaFlash('toast.type', 'error');

    expect($inquiry->refresh()->staff)->toBeEmpty();
});

test('only the lead owner decides or keeps notes', function () {
    $lead = leadOf(staff(Role::Marketing));
    $inquiry = inquiryOf($lead);
    $other = staff(Role::Marketing);

    $this->actingAs($other)->post(route('marketing.inquiries.lost', $inquiry), ['reason' => 'Mine now.'])->assertForbidden();
    $this->actingAs($other)->post(route('marketing.leads.notes.store', $lead), ['body' => 'Hi'])->assertForbidden();
    $this->actingAs($lead->owner)->post(route('marketing.leads.notes.store', $lead), ['body' => 'Called them.'])->assertRedirect();

    expect($lead->notes()->value('body'))->toBe('Called them.');
});

test('claiming a lead that started in chat puts the owner in the chat', function () {
    $bea = staff(Role::Marketing);
    $lead = leadOf();
    $chat = app(ConversationService::class)->teamChat($lead->client->load('lead'));

    app(LeadService::class)->claim($lead, $bea);

    expect($chat->members()->pluck('user_id'))->toContain($bea->id);
});

test('an audit log entry cannot be changed or deleted', function () {
    app(LeadService::class)->claim(leadOf(), staff(Role::Marketing));
    $entry = AuditLog::query()->firstOrFail();

    expect(fn () => $entry->update(['reason' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});
