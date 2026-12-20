<?php

use App\Enums\BookingStatus;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Enums\SiteVisitState;
use App\Services\ShowroomBookingService;
use App\Services\SiteVisitService;
use App\Services\VisitReminder;
use App\Services\WaitingWorkReminder;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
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
        $inquiry = qualifiedFor($this->paolo, draftsman: $this->lea, marketing: $this->bea);
        DB::table('ph_regions')->insert(['code' => '130000000', 'name' => 'National Capital Region', 'designation' => 'NCR', 'search_name' => 'national capital region']);
        DB::table('ph_cities')->insert(['code' => '137403000', 'name' => 'City of Pasig', 'search_name' => 'pasig', 'region_code' => '130000000', 'province_code' => null, 'is_city' => true]);
        DB::table('ph_barangays')->insert(['code' => '137403001', 'name' => 'Bagong Ilog', 'search_name' => 'bagong ilog', 'city_code' => '137403000']);
        $inquiry->update(['delivery_method' => DeliveryMethod::Delivery]);
        $inquiry->address()->create(['barangay_code' => '137403001', 'street' => 'Mabini Street']);

        return $inquiry->refresh();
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
        ->and($visits($this->lea))->toBe(['site'])
        ->and($visits(staff(Role::Sales)))->toBe([])
        ->and($visits(staff(Role::Marketing)))->toBe([]);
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
