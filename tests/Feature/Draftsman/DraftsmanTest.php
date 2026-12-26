<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\ConversationService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Database\Seeders\SalesDemoSeeder;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(LocalTime::parse('2027-03-01', '09:00'));
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->lea = staff(Role::Draftsman, 'Lea Gomez');
    $this->marlon = staff(Role::Draftsman, 'Marlon Cruz');

    $this->inquiry = withAddress(qualifiedFor($this->paolo, 'Elena Cruz', draftsman: $this->lea));
    $this->client = $this->inquiry->client->user;

    // Wednesday at 2 PM, for two hours.
    $this->book = fn () => app(SiteVisitService::class)->book($this->inquiry->refresh(), $this->paolo, LocalTime::parse('2027-03-03', '14:00'), 120);
});

$pages = ['draftsman.inquiries', 'draftsman.visits'];

test('only a draftsman opens their pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Owner, Role::Accounting, Role::RecordsCoordinator, Role::OperationsCoordinator, Role::InstallationCoordinator, Role::SupplyOperations, Role::ProjectCoordinator] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs($this->lea)->get(route($page))->assertOk();
})->with($pages);

test('a draftsman starts at their inquiries, and has only what all staff share', function () {
    $this->actingAs($this->lea)->get(route('dashboard'))->assertRedirect(route('draftsman.inquiries'));
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $this->lea->can($permission->value)));

    expect($can)->toEqualCanonicalizing([Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect]);
});

test('the list shows only their own open inquiries, with where each is', function () {
    $other = qualifiedFor($this->paolo, 'Dana Robles', draftsman: $this->marlon);

    $this->actingAs($this->lea)->get(route('draftsman.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->component('draftsman/inquiries')
        ->has('inquiries', 1)
        ->where('inquiries.0.reference', $this->inquiry->reference)
        ->where('inquiries.0.next', ['text' => 'Nothing for now', 'mine' => false])
        ->where('stats.assigned', 1)
        ->where('stats.sales', ['Paolo Santiago'])
        ->where('next_visit', null)
        ->where('staff.counts.inquiries', 1));

    $this->get(route('draftsman.inquiries.show', $this->inquiry))->assertOk();
    $this->get(route('draftsman.inquiries.show', $other))->assertForbidden();
});

test('a site visit Sales books shows as the next visit, and measuring is theirs once confirmed', function () {
    $visit = ($this->book)();

    $notice = $this->lea->notifications()->where('type', 'site_visit.booked')->sole();
    expect($notice->data['url'])->toBe(route('draftsman.inquiries.show', $this->inquiry, absolute: false));

    $this->actingAs($this->lea)->get(route('draftsman.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->where('inquiries.0.where', 'Site visit Mar 3')
        ->where('inquiries.0.next', ['text' => 'Wait for the client to confirm the visit', 'mine' => false])
        ->where('stats.visits', 1)
        ->where('next_visit.when', 'Wed, Mar 3 at 2:00 PM, 2 hours')
        ->where('next_visit.state', 'Waiting for the client to confirm')
        ->where('next_visit.sales', 'Paolo Santiago')
        ->where('staff.counts.visits', 1));

    app(SiteVisitService::class)->respond($visit, $this->client, SiteVisitDecision::Confirmed);

    $this->get(route('draftsman.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->where('inquiries.0.next', ['text' => 'Measure the site', 'mine' => true])
        ->where('next_visit.state', 'Confirmed by the client'));

    $this->get(route('draftsman.visits'))->assertInertia(fn (Assert $page) => $page
        ->component('draftsman/visits')
        ->where('coming.0.id', $visit->id)
        ->where('past', []));

    // Once it is over it moves to the earlier ones.
    $this->travelTo(LocalTime::parse('2027-03-03', '17:00'));
    $this->get(route('draftsman.visits'))->assertInertia(fn (Assert $page) => $page
        ->where('coming', [])
        ->where('past.0.id', $visit->id));
});

test('a client message waits as a question until they read it', function () {
    app(ConversationService::class)->send($this->inquiry->conversation, $this->client, 'How thick is the landing slab?');

    $this->actingAs($this->lea)->get(route('draftsman.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.questions', 1)
        ->where('inquiries.0.unread', 1)
        ->where('inquiries.0.next', ['text' => 'Answer a message', 'mine' => true])
        ->where('inquiries.0.chat_url', route('staff.inbox', ['chat' => $this->inquiry->conversation->id], absolute: false)));
});

test('the inquiry page links to their group chat', function () {
    ($this->book)();

    $this->actingAs($this->lea)->get(route('draftsman.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('draftsman/inquiry')
        ->where('inquiry.group_chat_id', $this->inquiry->conversation->id)
        ->where('draftsman.sales', 'Paolo Santiago')
        ->where('draftsman.visit.reference', $this->inquiry->reference));
});

test('the demo data fills every draftsman page', function () {
    Http::preventStrayRequests();
    $this->travelBack();
    $this->seed();
    $this->seed(SalesDemoSeeder::class);
    $lea = User::query()->where('email', 'draftsman@example.com')->sole();

    $this->actingAs($lea)->get(route('draftsman.inquiries'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('stats.assigned', fn (int $count) => $count > 0));
    $this->get(route('draftsman.visits'))->assertOk();
    $this->get(route('draftsman.inquiries.show', Inquiry::query()->assignedTo($lea)->firstOrFail()))->assertOk();
});

test('when the client asks for another date, the step reads as Sales’', function () {
    $visit = ($this->book)();
    app(SiteVisitService::class)->respond($visit, $this->client, SiteVisitDecision::AnotherDate, 'We are away that week.');

    $this->actingAs($this->lea)->get(route('draftsman.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('progress.next.title', 'Sales to pick another date for the site visit.')
        ->where('draftsman.next', ['text' => 'Wait for Sales to pick another date', 'mine' => false])
        ->where('draftsman.visit.state', 'The client asked for another date. Sales picks a new one'));
});
