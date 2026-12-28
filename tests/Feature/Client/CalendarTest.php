<?php

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\Schedule;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Services\SiteVisitService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-12 09:00', 'Asia/Manila'));
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->inquiry = qualifiedFor($this->paolo, 'Mark Velasco');
    $this->inquiry->update(['status' => InquiryStatus::NotStarted, 'target_date' => null]);
    $this->client = $this->inquiry->client->user;
    // The one about their team.
    $this->client->notifications()->delete();

    // Dates that wait for the client, unless they answered them.
    $this->sent = function (Inquiry $inquiry, string $delivery = '2027-01-16 09:00'): Schedule {
        $starts = CarbonImmutable::parse($delivery, 'Asia/Manila');

        return $inquiry->schedules()->create([
            'version' => $inquiry->schedules()->count() + 1,
            'delivery_starts_at' => $starts->utc(),
            'delivery_ends_at' => $starts->addHours(2)->utc(),
            'created_by' => $this->paolo->id,
            'sent_at' => now(),
        ]);
    };
});

test('a client lands on their calendar, in the dashboard', function () {
    $this->get(route('client.calendar'))->assertRedirect(route('login'));

    $this->actingAs($this->client)->get(route('dashboard'))->assertRedirect(route('client.calendar'));
    $this->get(route('client.calendar'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('client/calendar')
        ->has('calendar.days')
        // Nothing of the staff, and only what the menu and the bell need.
        ->where('staff', null)
        ->where('client', ['role' => 'Client', 'approves' => false, 'counts' => [], 'unread_notices' => 0, 'notices' => []]));
});

test('staff have no client calendar, and clients no staff calendar', function (Role $role) {
    $this->actingAs(staff($role))->get(route('client.calendar'))->assertNotFound();
})->with([Role::Marketing, Role::Owner, Role::ProjectCoordinator]);

test('a client cannot open the calendar or the notifications of the staff', function () {
    $this->actingAs($this->client)->get(route('staff.calendar'))->assertForbidden();
    $this->get(route('staff.notifications'))->assertForbidden();
});

test('dates that wait for the client show above their calendar until they answer or the dates pass', function () {
    $schedule = ($this->sent)($this->inquiry);
    $other = qualifiedFor($this->paolo, 'Ana Reyes');
    $other->update(['status' => InquiryStatus::NotStarted]);
    ($this->sent)($other);
    $waiting = fn (): array => $this->actingAs($this->client)->get(route('client.calendar'))->assertOk()->inertiaProps('waiting');

    // Never those of another client.
    expect($waiting())->toBe([['reference' => $this->inquiry->reference, 'title' => $this->inquiry->title()]]);

    $this->inquiry->update(['status' => InquiryStatus::ForRefund]);
    expect($waiting())->toBe([]);
    $this->inquiry->update(['status' => InquiryStatus::NotStarted]);

    $schedule->response()->create(['decision' => ScheduleDecision::AnotherDate, 'reason' => 'We are away.', 'responded_at' => now()]);
    expect($waiting())->toBe([]);

    ($this->sent)($this->inquiry, '2027-01-20 09:00');
    expect($waiting())->toHaveCount(1);
    $this->travelTo(CarbonImmutable::parse('2027-01-21 09:00', 'Asia/Manila'));
    expect($waiting())->toBe([]);
});

test('a client confirms their site visit, or asks for a date they prefer', function () {
    $inquiry = withAddress(qualifiedFor($this->paolo, 'Ana Reyes'));
    $client = $inquiry->client->user;
    $visits = app(SiteVisitService::class);
    $book = fn (string $at) => $visits->book($inquiry, $this->paolo, CarbonImmutable::parse($at, 'Asia/Manila'), 90);
    $visit = $book('2027-01-20 10:00');
    $page = route('client.calendar', ['visit' => $visit->id]);
    $answer = fn (array $data) => $this->from($page)->post(route('client.visits.store', $visit), $data);

    expect($client->notifications()->where('type', 'site_visit.booked')->sole()->data['url'])->toBe(route('client.calendar', ['visit' => $visit->id], absolute: false));

    // Nobody else sees or answers it.
    foreach ([$this->client, $this->paolo] as $other) {
        $this->actingAs($other);
        $answer(['decision' => 'confirmed'])->assertNotFound();
    }
    $this->actingAs($this->client)->get($page)->assertInertia(fn (Assert $page) => $page->where('visit', null)->where('visits', []));
    expect($visit->refresh()->response)->toBeNull();

    $this->actingAs($client)->get($page)->assertInertia(fn (Assert $page) => $page
        ->has('visits', 1)
        ->where('visits.0.id', $visit->id)
        ->where('visit.id', $visit->id)
        ->where('visit.reference', $inquiry->reference)
        ->where('visit.answer', null)
        ->where('visit.closed', null));

    $answer(['decision' => 'another_date'])->assertSessionHasErrors(['date', 'time', 'reason']);
    $answer(['decision' => 'another_date', 'date' => '2027-01-11', 'time' => '10:00', 'reason' => 'Away.'])->assertSessionHasErrors();
    $answer(['decision' => 'another_date', 'date' => '2027-01-25', 'time' => '03:00', 'reason' => 'Away.'])->assertSessionHasErrors('time');
    expect($visit->refresh()->response)->toBeNull();

    $answer(['decision' => 'another_date', 'date' => '2027-01-25', 'time' => '10:00', 'reason' => 'We are out of town.'])->assertSessionHasNoErrors()->assertRedirect(route('client.calendar'));
    expect($visit->refresh()->state())->toBe(SiteVisitState::AnotherDate)
        ->and($visit->response?->preferred_at?->equalTo(CarbonImmutable::parse('2027-01-25 10:00', 'Asia/Manila')))->toBeTrue()
        ->and($visit->response?->reason)->toBe('We are out of town.')
        ->and($visit->response?->recorded_by)->toBeNull();
    $this->get($page)->assertInertia(fn (Assert $page) => $page->where('visits', [])->where('visit.answer.confirmed', false));

    // Sales reads it, and the form starts on that date.
    $this->actingAs($this->paolo)->get(route('sales.visits', ['site' => $visit->id]))->assertInertia(fn (Assert $page) => $page
        ->where('site.reason', 'We are out of town.')
        ->where('site.prefers', fn (?string $prefers): bool => str_contains((string) $prefers, 'Jan 25') && str_contains((string) $prefers, '10:00 AM'))
        ->where('site.date', '2027-01-25')
        ->where('site.time', '10:00'));

    // The new date is another visit, which they confirm.
    $visit = $visits->move($visit, $this->paolo, CarbonImmutable::parse('2027-01-25 10:00', 'Asia/Manila'), 90, 'As you asked.');
    $this->actingAs($client)->post(route('client.visits.store', $visit), ['decision' => 'confirmed'])->assertSessionHasNoErrors()->assertRedirect(route('client.calendar'));
    expect($visit->refresh()->state())->toBe(SiteVisitState::Confirmed);
});

test('a client with nothing scheduled at all is told so, whatever month they look at', function () {
    $isEmpty = fn (User $user): bool => $this->actingAs($user)->get(route('client.calendar', ['day' => '2027-06-01']))->assertOk()->inertiaProps('is_empty');
    $new = User::factory()->create();
    expect($isEmpty($this->client))->toBeTrue()->and($isEmpty($new))->toBeTrue();

    $visit = $this->inquiry->lead->bookings()->create([
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'status' => BookingStatus::Cancelled, 'booked_by' => $this->client->id,
    ]);
    expect($isEmpty($this->client))->toBeTrue();
    $visit->update(['status' => BookingStatus::Pending]);
    expect($isEmpty($this->client))->toBeFalse();
    $visit->delete();

    $this->inquiry->update(['target_date' => '2027-02-01']);
    expect($isEmpty($this->client))->toBeFalse();
    $this->inquiry->update(['target_date' => null]);

    ($this->sent)($this->inquiry);
    expect($isEmpty($this->client))->toBeFalse()->and($isEmpty($new))->toBeTrue();
});

test('the bell of a client holds only their own notices, which open and are marked as read', function () {
    $url = route('client.calendar', absolute: false);
    $this->client->notify(new WorkNotice('schedule.set', 'Approve your schedule', 'Your dates are ready.', $url));
    $this->paolo->notify(new WorkNotice('inquiry.assigned', 'New inquiry', 'For Paolo.', null));

    $this->actingAs($this->client)->get(route('client.calendar'))->assertInertia(fn (Assert $page) => $page
        ->where('client.unread_notices', 1)
        ->has('client.notices', 1)
        ->where('client.notices.0.title', 'Approve your schedule'));

    $this->get(route('notifications.open', $this->paolo->notifications()->firstOrFail()->id))->assertNotFound();
    $this->get(route('notifications.open', $this->client->notifications()->sole()->id))->assertRedirect($url);
    expect($this->client->unreadNotifications()->count())->toBe(0);

    $this->client->notify(new WorkNotice('schedule.changed', 'Approve your new schedule', 'They changed.', $url));
    $this->from($url)->post(route('notifications.read'))->assertRedirect($url);
    expect($this->client->unreadNotifications()->count())->toBe(0)
        ->and($this->paolo->unreadNotifications()->count())->toBeGreaterThan(0);
});
