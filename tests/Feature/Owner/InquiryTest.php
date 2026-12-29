<?php

use App\Enums\InquiryStage;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Events\ConversationUpdated;
use App\Services\ConversationService;
use App\Services\InquiryService;
use App\Services\LeadService;
use App\Services\ShowroomBookingService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Database\Seeders\QuotationTermSeeder;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->rows = fn (array $query = []): array => collect($this->actingAs($this->rafael)->get(route('owner.inquiries', $query))->assertOk()->inertiaProps('inquiries'))->pluck('client')->all();
});

test('every open status is in one step', function () {
    $inSteps = collect(InquiryStage::cases())->flatMap(fn (InquiryStage $stage): array => $stage->statuses())->map->value->all();

    expect($inSteps)->toEqualCanonicalizing(array_map(fn (InquiryStatus $status): string => $status->value, InquiryStatus::open()));
});

test('the Owner sees every inquiry, and what needs them comes first', function () {
    submittedFor(qualifiedFor($this->paolo, 'Andrea Villanueva', marketing: $this->bea), $this->paolo);
    $held = qualifiedFor(staff(Role::Sales, 'Kim Abad'), 'Oscar Medina', marketing: $this->bea);
    app(InquiryService::class)->hold($held, $held->assigned(Role::Sales), 'The client is away.');
    // Nobody has claimed this one.
    inquiryOf(leadOf(null, 'Ramil Ong', phone: '09175550999'));
    $lost = inquiryOf(leadOf($this->bea, 'Tina Go', phone: '09175550998'));
    app(LeadService::class)->markLost($lost, $this->bea, 'Price');

    expect(($this->rows)())->toBe(['Andrea Villanueva', 'Ramil Ong', 'Oscar Medina'])
        ->and(($this->rows)(['sort' => 'oldest']))->toBe(['Andrea Villanueva', 'Oscar Medina', 'Ramil Ong'])
        ->and(($this->rows)(['status' => 'on_hold']))->toBe(['Oscar Medina'])
        ->and(($this->rows)(['q' => 'ramil']))->toBe(['Ramil Ong'])
        ->and(($this->rows)(['status' => 'cancelled']))->toBe(['Tina Go']);

    $this->get(route('owner.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->missing('tabs')
        ->missing('steps')
        ->missing('sales_people')
        ->where('inquiries.0.review.button', 'Review R1')
        ->where('inquiries.1.review', null)
        ->where('inquiries.2.badges.0.label', 'On hold')
        ->where('paging.total', 3));
});

test('the list opens one page at a time, in the same columns as Sales', function () {
    $lead = leadOf($this->bea, 'Elena Cruz', phone: '09175550119');
    $references = collect(range(1, 11))->map(fn () => inquiryOf($lead)->reference);

    $this->actingAs($this->rafael)->get(route('owner.inquiries', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)
        ->where('inquiries.0.reference', $references->first())
        ->where('inquiries.0.contact', '0917 555 0119')
        ->where('inquiries.0.badges.0.label', 'Pending')
        ->where('paging', ['page' => 2, 'last' => 2, 'from' => 11, 'to' => 11, 'total' => 11]));
});

test('an inquiry opens with its history, and without the buttons of Sales', function () {
    $this->travelTo(LocalTime::parse('2027-01-11', '08:00'));
    $inquiry = qualifiedFor($this->paolo, marketing: $this->bea);
    withAddress($inquiry);
    app(SiteVisitService::class)->book($inquiry, $this->paolo, LocalTime::parse('2027-01-12', '10:00'), 120);
    $quotation = submittedFor($inquiry->refresh(), $this->paolo);

    $this->actingAs($this->rafael)->get(route('owner.inquiries.show', $inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('owner/inquiry')
        ->where('inquiry.lead.owner', 'Bea Navarro')
        ->where('progress.review.url', route('owner.approvals.show', $quotation, absolute: false))
        ->has('progress.quotations', 1)
        ->where('progress.next.title', 'Quotation R1 waits for your approval.')
        ->where('progress.next.visit', null)
        ->where('progress.quotations.0.withdraw', null)
        ->missing('progress.update')
        ->missing('progress.quote')
        ->where('progress.facts.3.value', 'Tue, Jan 12 at 10:00 AM')
        ->where('tab', 'overview')
        ->where('history.0.kind', fn (string $kind): bool => $kind !== ''));

    $this->get(route('sales.inquiries.show', $inquiry))->assertForbidden();
    $this->get(route('marketing.inquiries.show', $inquiry))->assertForbidden();
});

test('an inquiry that nobody has claimed opens for the Owner', function (string $tab) {
    $inquiry = inquiryOf(leadOf(null, 'Ramil Ong', phone: '09175550999'));

    $this->actingAs($this->rafael)->get(route('owner.inquiries.show', [$inquiry, 'tab' => $tab]))->assertInertia(fn (Assert $page) => $page
        ->where('tab', $tab)->where('progress.review', null)->where('progress.badges.0.label', 'Pending'));
})->with(['overview', 'quotations']);

test('only the Owner opens the list of every inquiry', function (Role $role) {
    $inquiry = qualifiedFor($this->paolo, marketing: $this->bea);

    $this->actingAs(staff($role))->get(route('owner.inquiries'))->assertForbidden();
    $this->get(route('owner.inquiries.show', $inquiry))->assertForbidden();
})->with([Role::Marketing, Role::Sales, Role::Draftsman]);

test('the Owner reads every group chat, and no other chat', function () {
    $chats = app(ConversationService::class);
    $inquiry = qualifiedFor($this->paolo, 'Andrea Villanueva', marketing: $this->bea);
    $group = $inquiry->conversation;
    $chats->send($group, $this->paolo, 'The slab is here.');
    $team = $chats->teamChat($inquiry->client);
    $chats->send($team, $inquiry->client->user, 'Hello');
    $staff = $chats->staffChat($this->paolo, $this->bea);
    $chats->send($staff, $this->paolo, 'Lunch?');

    expect(inboxChats($this->rafael))->toBe([$group->id]);
    $this->get(route('owner.inquiries'))->assertInertia(fn (Assert $page) => $page->where('inquiries.0.chat_id', $group->id));

    $this->get(route('staff.inbox', ['chat' => $group->id]))->assertInertia(fn (Assert $page) => $page
        ->where('chat.name', "{$inquiry->reference}, Andrea Villanueva")
        ->where('chat.can_send', false)
        ->where('chat.muted', null)
        ->where('chat.group.url', route('owner.inquiries.show', $inquiry, absolute: false))
        ->where('chat.group.quote', null)
        ->where('staff.counts.inbox', 0));
    $this->post(route('staff.inbox.send', $group), ['body' => 'Hi'])->assertForbidden();
    $this->get(route('staff.inbox', ['chat' => $team->id]))->assertForbidden();
    $this->get(route('staff.inbox', ['chat' => $staff->id]))->assertForbidden();

    // Reading does not add them to the chat.
    expect($group->members()->where('user_id', $this->rafael->id)->exists())->toBeFalse();
});

test('a message in a group chat reaches the open inbox of the Owner', function () {
    $group = qualifiedFor($this->paolo, marketing: $this->bea)->conversation;
    $team = app(ConversationService::class)->teamChat($group->inquiry->client);
    $names = fn (array $channels): array => array_map(fn (PrivateChannel $channel): string => $channel->name, $channels);

    expect($names((new ConversationUpdated($group))->broadcastOn()))->toContain('private-group-chats')
        ->and($names((new ConversationUpdated($team))->broadcastOn()))->not->toContain('private-group-chats');
});

test('the calendar shows the Owner every visit', function () {
    $this->travelTo(LocalTime::parse('2027-01-11', '08:00'));
    $inquiry = qualifiedFor($this->paolo, 'Andrea Villanueva', marketing: $this->bea);
    // A Tuesday that is no holiday.
    $at = fn (string $time) => LocalTime::parse('2027-01-12', $time);
    withAddress($inquiry);
    app(SiteVisitService::class)->book($inquiry, $this->paolo, $at('10:00'), 120);
    app(ShowroomBookingService::class)->book(leadOf($this->bea, 'Dana Ilagan', phone: '09175550997'), $this->bea, $at('14:00'), null);

    $visits = collect($this->actingAs($this->rafael)->get(route('staff.calendar', ['day' => '2027-01-12']))->assertOk()->inertiaProps('calendar'));
    $windows = $visits['windows'];
    $visits = collect($visits['visits']);

    expect($visits->pluck('who')->all())->toBe(['Andrea Villanueva', 'Dana Ilagan'])
        ->and($windows[$visits[0]['bar']]['url'])->toBe(route('owner.inquiries.show', $inquiry, absolute: false))
        // This client has no inquiry to open.
        ->and($windows[$visits[1]['bar']]['url'])->toBeNull();
});
