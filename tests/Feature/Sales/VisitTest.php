<?php

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Enums\SiteVisitState;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Queries\SalesWork;
use App\Services\InquiryService;
use App\Services\LeadService;
use App\Services\ShowroomBookingService;
use App\Services\SiteVisitService;
use App\Services\VisitReminder;
use App\Services\WaitingWorkReminder;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Monday, 8 AM in Manila.
    $this->travelTo(LocalTime::parse('2027-01-11', '08:00'));
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->lea = staff(Role::Draftsman, 'Lea Gomez');
    $this->showroom = app(ShowroomBookingService::class);
    $this->booking = function (string $day = '2027-01-12') {
        $booking = $this->showroom->book(leadOf($this->bea)->load(['client.user', 'owner']), $this->bea, LocalTime::parse($day, '14:00'), 'Dark stones.');
        $this->showroom->assign($booking, $this->bea, $this->paolo);

        return $booking->refresh();
    };
    $this->inquiry = function () {
        return withAddress(qualifiedFor($this->paolo, draftsman: $this->lea, marketing: $this->bea));
    };
    $this->slot = fn (array $changes = []): array => ['date' => '2027-01-13', 'time' => '09:00', 'minutes' => 120, ...$changes];
});

test('the chosen sales person approves a showroom visit', function () {
    $booking = ($this->booking)();

    $this->actingAs(staff(Role::Sales))->post(route('sales.visits.approve', $booking))->assertForbidden();
    $this->actingAs($this->paolo)->post(route('sales.visits.approve', $booking))->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($this->bea->notifications()->where('type', 'visit.approved')->count())->toBe(1)
        ->and($booking->lead->client->user->notifications()->where('type', 'visit.approved')->count())->toBe(1);
});

test('a declined visit goes back to the lead owner, who picks someone else', function () {
    $booking = ($this->booking)();

    $this->actingAs($this->paolo)->post(route('sales.visits.decline', $booking))->assertSessionHasErrors('reason');
    $this->post(route('sales.visits.decline', $booking), ['reason' => 'On leave'])->assertSessionHasNoErrors();

    expect($booking->refresh())->status->toBe(BookingStatus::Pending)->sales_id->toBeNull()
        ->and($this->bea->notifications()->where('type', 'visit.declined')->sole()->data['body'])->toBe('On leave. Choose someone else.')
        ->and($booking->lead->client->user->notifications()->where('type', 'visit.declined')->count())->toBe(0);
});

test('attendance is marked once the visit has started', function (bool $came, BookingStatus $status) {
    $booking = ($this->booking)();
    $this->showroom->approve($booking, $this->paolo);

    $this->actingAs($this->paolo)->post(route('sales.visits.attendance', $booking), ['came' => $came]);
    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed);

    $this->travelTo(LocalTime::parse('2027-01-12', '15:30'));
    $this->post(route('sales.visits.attendance', $booking), ['came' => $came]);
    expect($booking->refresh()->status)->toBe($status);
})->with([[true, BookingStatus::Attended], [false, BookingStatus::Cancelled]]);

test('a site visit cannot be booked on a holiday or moved to one', function () {
    $holiday = Holiday::create(['holiday_date' => '2027-01-13', 'name' => 'Founding Day']);
    $inquiry = ($this->inquiry)();
    $message = ['date' => 'That day is a holiday, Founding Day. Pick another day.'];

    $this->actingAs($this->paolo)->post(route('sales.site-visits.store', $inquiry), ($this->slot)())->assertSessionHasErrors($message);
    $this->post(route('sales.site-visits.store', $inquiry), ($this->slot)(['date' => '2027-01-14']))->assertSessionHasNoErrors();
    $visit = $inquiry->siteVisits()->sole();
    $this->put(route('sales.site-visits.update', $visit), ($this->slot)(['reason' => 'Rain']))->assertSessionHasErrors($message);

    $holiday->update(['archived_at' => now()]);
    $this->put(route('sales.site-visits.update', $visit), ($this->slot)(['reason' => 'Rain']))->assertSessionHasNoErrors();
});

test('a site visit goes ahead once the client confirms it, and marks the inquiry', function () {
    $inquiry = ($this->inquiry)();
    $book = fn (array $changes = []) => $this->actingAs($this->paolo)->post(route('sales.site-visits.store', $inquiry), ($this->slot)($changes));

    $book(['date' => '2027-01-10'])->assertSessionHasErrors('time');
    $book(['time' => '03:00'])->assertSessionHasErrors('time');
    $book()->assertSessionHasNoErrors();
    $book(['date' => '2027-01-14']);

    $visit = $inquiry->siteVisits()->sole();
    expect($visit->state())->toBe(SiteVisitState::Waiting)
        ->and($inquiry->conversation->messages()->whereHas('card')->count())->toBe(1)
        ->and($this->lea->notifications()->where('type', 'site_visit.booked')->count())->toBe(1);

    app(SiteVisitService::class)->respond($visit, $inquiry->client->user, SiteVisitDecision::Confirmed);
    $this->post(route('sales.site-visits.visited', $visit));
    expect($inquiry->refresh()->status)->toBe(InquiryStatus::Negotiation);

    $this->travelTo(LocalTime::parse('2027-01-13', '12:00'));
    $this->post(route('sales.site-visits.visited', $visit));
    expect($inquiry->refresh()->status)->toBe(InquiryStatus::SiteVisited);
});

test('only the assigned sales person books a site visit', function () {
    $inquiry = ($this->inquiry)();

    foreach ([staff(Role::Sales), $this->bea, $this->lea, $inquiry->client->user] as $user) {
        $this->actingAs($user)->post(route('sales.site-visits.store', $inquiry), ($this->slot)())->assertForbidden();
    }

    expect($inquiry->siteVisits()->count())->toBe(0);
});

test('a new date is a new visit that the client confirms again', function () {
    $inquiry = ($this->inquiry)();
    $visit = app(SiteVisitService::class)->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    app(SiteVisitService::class)->respond($visit, $inquiry->client->user, SiteVisitDecision::Confirmed);

    $this->actingAs($this->paolo)->put(route('sales.site-visits.update', $visit), ($this->slot)(['date' => '2027-01-15']))->assertSessionHasErrors('reason');
    $this->put(route('sales.site-visits.update', $visit), ($this->slot)(['date' => '2027-01-15', 'reason' => 'The truck is in repair.']))->assertSessionHasNoErrors();

    $new = $inquiry->siteVisits()->whereNull('cancelled_at')->sole();
    expect($visit->refresh()->state())->toBe(SiteVisitState::Cancelled)->and($new->state())->toBe(SiteVisitState::Waiting);

    $this->actingAs(staff(Role::Sales))->post(route('sales.site-visits.cancel', $new), ['reason' => 'No'])->assertForbidden();
    $this->actingAs($this->paolo)->post(route('sales.site-visits.cancel', $new), ['reason' => 'The client asked.']);
    expect($new->refresh()->state())->toBe(SiteVisitState::Cancelled);
});

test('the calendar shows each person only their own visits', function () {
    $booking = ($this->booking)();
    $inquiry = ($this->inquiry)();
    app(SiteVisitService::class)->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);

    $visits = function ($user, array $query = []): array {
        $keys = [];
        $this->actingAs($user)->get(route('staff.calendar', ['day' => '2027-01-12', ...$query]))->assertOk()->assertInertia(function (Assert $page) use (&$keys) {
            $keys = collect($page->toArray()['props']['calendar']['visits'])->pluck('kind')->all();
        });

        return $keys;
    };

    expect($visits($this->paolo))->toBe(['showroom', 'site'])
        ->and($visits($this->bea))->toBe(['showroom', 'site'])
        // The draftsman has no part in a showroom visit.
        ->and($visits($this->lea))->toBe(['site'])
        ->and($visits(staff(Role::Sales)))->toBe([])
        ->and($visits(staff(Role::Marketing)))->toBe([]);
});

test('the calendar shows the target dates of a person’s own open inquiries', function () {
    $inquiry = ($this->inquiry)();
    $inquiry->update(['target_date' => '2027-01-20']);

    $targets = function ($user, string $day = '2027-01-19'): array {
        $found = [];
        $this->actingAs($user)->get(route('staff.calendar', ['day' => $day]))->assertOk()->assertInertia(function (Assert $page) use (&$found) {
            $calendar = $page->toArray()['props']['calendar'];
            $found = collect($calendar['visits'])->where('kind', 'target')->mapWithKeys(fn (array $visit): array => [$visit['day'] => $calendar['windows'][$visit['bar']]['url']])->all();
        });

        return $found;
    };

    expect($targets($this->paolo))->toBe(['2027-01-20' => route('sales.inquiries.show', $inquiry, absolute: false)])
        ->and($targets($this->paolo, '2027-03-12'))->toBe([])
        ->and($targets($this->bea))->toBe(['2027-01-20' => route('marketing.inquiries.show', $inquiry, absolute: false)])
        ->and($targets($this->lea))->toBe(['2027-01-20' => route('draftsman.inquiries.show', $inquiry, absolute: false)])
        ->and($targets(staff(Role::Sales)))->toBe([])
        ->and($targets(staff(Role::Marketing)))->toBe([]);

    $inquiry->update(['status' => InquiryStatus::Cancelled]);
    expect($targets($this->paolo))->toBe([]);
});

test('marketing sees the target dates of the leads they claimed only', function () {
    $inquiry = inquiryOf(leadOf());
    $inquiry->update(['target_date' => '2027-01-13']);

    $this->actingAs($this->bea)->get(route('staff.calendar', ['day' => '2027-01-12']))->assertInertia(fn (Assert $page) => $page->has('calendar.visits', 0));

    $inquiry->lead->update(['owner_id' => $this->bea->id]);
    $this->get(route('staff.calendar', ['day' => '2027-01-12']))->assertInertia(fn (Assert $page) => $page
        ->has('calendar.visits', 1)
        ->where("calendar.windows.target-{$inquiry->id}.text", "{$inquiry->reference}, {$inquiry->title()}"));

    $inquiry->lead->update(['owner_id' => staff(Role::Marketing)->id]);
    $this->get(route('staff.calendar', ['day' => '2027-01-12']))->assertInertia(fn (Assert $page) => $page->has('calendar.visits', 0));
});

test('a site visit that needs a new date stays with Sales until it is moved', function (?SiteVisitDecision $decision, string $now, string $word) {
    $inquiry = ($this->inquiry)();
    $visits = app(SiteVisitService::class);
    $visit = $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);

    if ($decision !== null) {
        $visits->respond($visit, $inquiry->client->user, $decision, 'We are away.');
    }

    $this->travelTo(LocalTime::parse($now, '12:00'));
    $this->actingAs($this->paolo)->get(route('sales.visits', ['day' => '2027-01-13', 'site' => $visit->id]))->assertInertia(fn (Assert $page) => $page
        ->where('calendar.visits.0.state', 'attention')
        ->where('calendar.visits.0.word', $word)
        ->has('waiting', 1)
        ->where('waiting.0.kind', 'move')
        ->where('waiting.0.id', $visit->id)
        // The card opens its own windows, so it carries the whole visit.
        ->where('waiting.0.visit.id', $visit->id)
        ->where('waiting.0.visit.needs_date', true)
        ->where('waiting.0.visit.has_account', true)
        ->where('waiting.0.visit.reason', $decision === null ? null : 'We are away.')
        ->where('site.can_change', true)
        ->where('site.needs_date', true));
    $this->get(route('sales.home'))->assertInertia(fn (Assert $page) => $page->where('waiting.0.key', "move-{$visit->id}"));
    expect(app(SalesWork::class)->counts($this->paolo)['visits'])->toBe(1)
        ->and(app(SalesWork::class)->counts(staff(Role::Sales))['visits'])->toBe(0);

    $this->put(route('sales.site-visits.update', $visit), ($this->slot)(['date' => '2027-01-18', 'reason' => 'A new date.']))->assertSessionHasNoErrors();
    expect(app(SalesWork::class)->counts($this->paolo)['visits'])->toBe(0);
})->with([
    'another date asked' => [SiteVisitDecision::AnotherDate, '2027-01-12', 'Another date asked'],
    'no answer in time' => [null, '2027-01-14', 'Not confirmed in time'],
]);

test('an unanswered visit cannot be moved once another one is booked', function () {
    $inquiry = ($this->inquiry)();
    $visits = app(SiteVisitService::class);
    $old = $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    $this->travelTo(LocalTime::parse('2027-01-14', '08:00'));
    $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-18', '09:00'), 120);

    expect(app(SalesWork::class)->counts($this->paolo)['visits'])->toBe(0);
    $this->actingAs($this->paolo)->put(route('sales.site-visits.update', $old), ($this->slot)(['date' => '2027-01-20', 'reason' => 'Again.']));
    expect($inquiry->siteVisits()->count())->toBe(2)->and($old->refresh()->cancelled_at)->toBeNull();
});

test('cancelling an inquiry cancels its coming site visit and nobody is reminded', function () {
    $inquiry = ($this->inquiry)();
    $visits = app(SiteVisitService::class);
    $visit = $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    $visits->respond($visit, $inquiry->client->user, SiteVisitDecision::Confirmed);
    $inquiry->update(['status' => InquiryStatus::AwaitingPayment]);

    $this->actingAs($this->paolo)->post(route('sales.inquiries.status', $inquiry), ['action' => 'cancel', 'reason' => 'They cannot pay.'])->assertSessionHasNoErrors();

    expect($visit->refresh()->state())->toBe(SiteVisitState::Cancelled)
        ->and(AuditLog::query()->where('event', 'site_visit.cancelled')->count())->toBe(1)
        ->and($this->lea->notifications()->where('type', 'site_visit.cancelled')->count())->toBe(1)
        ->and($inquiry->client->user->notifications()->where('type', 'site_visit.cancelled')->sole()->data['body'])->not->toContain('They cannot pay');

    $this->travelTo(LocalTime::parse('2027-01-13', '08:30'));
    expect(app(VisitReminder::class)->send())->toBe(0);
});

test('a visit that has started is still marked after its inquiry is cancelled', function () {
    $inquiry = ($this->inquiry)();
    $visits = app(SiteVisitService::class);
    $visit = $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    $visits->respond($visit, $inquiry->client->user, SiteVisitDecision::Confirmed);
    $this->travelTo(LocalTime::parse('2027-01-13', '12:00'));
    app(InquiryService::class)->changeStatus($inquiry, InquiryStatus::Cancelled, $this->paolo, 'They left.');

    expect($visit->refresh()->cancelled_at)->toBeNull()
        ->and(app(SalesWork::class)->siteVisitsToMark($this->paolo)->count())->toBe(1);
});

test('a visit on the calendar keeps the day it was opened from', function () {
    $booking = ($this->booking)('2027-01-20');

    $this->actingAs($this->paolo)->get(route('sales.visits', ['day' => '2027-01-18']))->assertInertia(fn (Assert $page) => $page
        ->where('calendar.visits.0.url', route('sales.visits', ['visit' => $booking->id, 'day' => '2027-01-18'], absolute: false)));
});

test('a showroom visit is not shown under the inquiry of another sales person', function () {
    $own = qualifiedFor($this->paolo, marketing: $this->bea, draftsman: $this->lea);
    $booking = $this->showroom->book($own->lead->load(['client.user', 'owner']), $this->bea, LocalTime::parse('2027-01-12', '14:00'), null);
    $this->showroom->assign($booking, $this->bea, $this->paolo);
    $newer = inquiryOf($own->lead, $this->bea);
    app(LeadService::class)->qualify($newer, $this->bea, staff(Role::Sales), $this->lea);

    $this->actingAs($this->paolo)->get(route('sales.visits', ['day' => '2027-01-12', 'visit' => $booking->id]))->assertInertia(fn (Assert $page) => $page
        ->where("calendar.windows.showroom-{$booking->id}.text", "{$own->reference}, {$own->title()}")
        ->where('showroom.inquiry', $own->reference));
});

test('a showroom visit waits above the calendar until it is answered, and again once it has started', function () {
    $booking = ($this->booking)();
    $open = fn () => $this->actingAs($this->paolo)->get(route('sales.visits', ['visit' => $booking->id]))->assertOk();

    $open()->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)->where('waiting.0.kind', 'answer')->where('waiting.0.id', $booking->id)
        ->where('waiting.0.visit.client', $booking->lead->client->full_name)->where('waiting.0.visit.owner', $booking->lead->owner->name)
        ->where('waiting.0.visit.has_account', $booking->lead->client->user_id !== null)
        ->where('showroom.can_answer', true)->where('showroom.can_mark', false));

    $this->showroom->approve($booking, $this->paolo);
    $open()->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)->where('showroom.can_answer', false)->where('showroom.can_mark', false));

    $this->travelTo(LocalTime::parse('2027-01-12', '15:30'));
    $open()->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)->where('waiting.0.kind', 'attendance')
        ->where('showroom.can_answer', false)->where('showroom.can_mark', true));
});

test('a site visit is confirmed by the client, and marked by Sales once it has started', function () {
    $inquiry = ($this->inquiry)();
    $visits = app(SiteVisitService::class);
    $visit = $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    $open = fn () => $this->actingAs($this->paolo)->get(route('sales.visits', ['site' => $visit->id]))->assertOk();

    $open()->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)
        ->where('site.can_mark', false)->where('site.can_change', true)->where('site.needs_date', false)
        ->where('site.note', "{$inquiry->client->full_name} confirms this visit in their account. You are told as soon as they answer."));

    $visits->respond($visit, $inquiry->client->user, SiteVisitDecision::Confirmed);
    $this->travelTo(LocalTime::parse('2027-01-13', '12:00'));
    $open()->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)->where('waiting.0.kind', 'visited')->where('waiting.0.visit.can_mark', true)->where('waiting.0.visit.moves_inquiry', true)
        ->where('site.can_mark', true)->where('site.can_change', true)->where('site.needs_date', false)->where('site.note', null));
});

test('a confirmed visit that did not happen is cancelled or moved, with a reason', function (string $action) {
    $inquiry = ($this->inquiry)();
    $visits = app(SiteVisitService::class);
    $visit = $visits->book($inquiry, $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);
    $visits->respond($visit, $inquiry->client->user, SiteVisitDecision::Confirmed);
    $this->travelTo(LocalTime::parse('2027-01-13', '12:00'));
    $send = fn (string $reason) => $action === 'move'
        ? $this->actingAs($this->paolo)->put(route('sales.site-visits.update', $visit), ($this->slot)(['date' => '2027-01-18', 'reason' => $reason]))
        : $this->actingAs($this->paolo)->post(route('sales.site-visits.cancel', $visit), ['reason' => $reason]);

    $send('')->assertSessionHasErrors('reason');
    $send('Nobody was at the site.')->assertSessionHasNoErrors();

    expect($visit->refresh()->state())->toBe(SiteVisitState::Cancelled)
        ->and($inquiry->siteVisits()->whereNull('cancelled_at')->count())->toBe($action === 'move' ? 1 : 0)
        ->and($inquiry->refresh()->status)->toBe(InquiryStatus::Negotiation)
        ->and(app(SalesWork::class)->siteVisitsToMark($this->paolo)->count())->toBe(0);
})->with(['cancel', 'move']);

test('the address opens only the sales person’s own visits', function () {
    $booking = ($this->booking)();
    $visit = app(SiteVisitService::class)->book(($this->inquiry)(), $this->paolo, LocalTime::parse('2027-01-13', '09:00'), 120);

    $this->actingAs(staff(Role::Sales))->get(route('sales.visits', ['visit' => $booking->id, 'site' => $visit->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('showroom', null)->where('site', null)->has('waiting', 0));
});

test('a site visit is booked on the calendar, for the sales person’s own inquiries', function () {
    $inquiry = ($this->inquiry)();
    $open = fn ($user) => $this->actingAs($user)->get(route('sales.visits', ['book' => $inquiry->reference]))->assertOk();

    $this->actingAs($this->paolo)->get(route('sales.visits'))->assertInertia(fn (Assert $page) => $page->where('booking', null));
    $open($this->paolo)->assertInertia(fn (Assert $page) => $page
        ->where('booking.picked', $inquiry->reference)
        ->has('booking.inquiries', 1)->where('booking.inquiries.0.reference', $inquiry->reference)->where('booking.inquiries.0.blocked', null));
    $open(staff(Role::Sales))->assertInertia(fn (Assert $page) => $page->has('booking.inquiries', 0));

    $this->actingAs($this->paolo)->post(route('sales.site-visits.store', $inquiry), ($this->slot)())->assertRedirect(route('sales.visits', ['day' => '2027-01-13']));
    $open($this->paolo)->assertInertia(fn (Assert $page) => $page->where('booking.inquiries.0.blocked', 'It already has a site visit. Change its date instead.'));
});

test('the sales calendar moves one month at a time', function () {
    $this->actingAs($this->paolo)->get(route('sales.visits', ['day' => '2027-01-12']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sales/visits')
        ->has('calendar.days', 35)
        ->where('calendar.days.0.date', '2026-12-28')
        ->where('calendar.previous', '2026-12-01')
        ->where('calendar.next', '2027-02-01'));
});

test('staff are reminded on the morning of a visit and an hour before, once each', function () {
    $this->showroom->approve(($this->booking)(), $this->paolo);
    $reminder = app(VisitReminder::class);

    expect($reminder->send())->toBe(0);
    $this->travelTo(LocalTime::parse('2027-01-12', '07:05'));
    expect($reminder->send())->toBe(1)->and($reminder->send())->toBe(0);
    $this->travelTo(LocalTime::parse('2027-01-12', '13:05'));
    expect($reminder->send())->toBe(1)->and($reminder->send())->toBe(0);
});

test('a visit, a quotation and a step of Sales that wait a day send one reminder', function () {
    ($this->booking)('2027-01-20');
    qualifiedFor($this->paolo, marketing: $this->bea, draftsman: $this->lea);
    $rafael = staff(Role::Owner, 'Rafael Lim');
    Storage::fake('local');
    submittedFor(qualifiedFor($this->paolo, 'Marco Reyes', marketing: $this->bea, draftsman: $this->lea), $this->paolo);
    $reminder = app(WaitingWorkReminder::class);

    expect($reminder->send())->toBe(0);
    $this->travel(25)->hours();
    expect($reminder->send())->toBe(3)->and($reminder->send())->toBe(0)
        ->and($rafael->notifications()->where('type', 'reminder.quotation')->count())->toBe(1)
        ->and($this->paolo->notifications()->whereIn('type', ['reminder.visit', 'reminder.sales'])->count())->toBe(2);
});
