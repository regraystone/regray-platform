<?php

use App\Enums\BookingDecision;
use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\ShowroomBooking;
use App\Services\ShowroomBookingService;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Carbon::setTestNow(LocalTime::parse('2027-03-01', '09:00')->utc());
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->lead = leadOf($this->bea, 'Henry Sy');
    $this->visit = fn (string $date = '2027-03-03', string $time = '11:00', $lead = null): ShowroomBooking => app(ShowroomBookingService::class)
        ->book($lead ?? $this->lead, $this->bea, LocalTime::parse($date, $time), null);
});

test('Marketing books a visit for a client, also for today', function () {
    $this->actingAs($this->bea)->post(route('marketing.visits.store'), [
        'client_id' => $this->lead->client_id, 'date' => '2027-03-01', 'time' => '17:00', 'notes' => 'White marbles.',
    ])->assertSessionHasNoErrors();

    $visit = ShowroomBooking::query()->sole();

    expect($visit->status)->toBe(BookingStatus::Pending)
        ->and($visit->starts_at->toIso8601String())->toBe('2027-03-01T09:00:00+00:00')
        ->and((int) $visit->starts_at->diffInMinutes($visit->ends_at))->toBe(60);
});

test('a visit cannot be on a holiday, in the past or outside the opening hours', function () {
    Holiday::create(['holiday_date' => '2027-03-04', 'name' => 'Founding Day']);
    $book = fn (string $date, string $time) => $this->actingAs($this->bea)->post(route('marketing.visits.store'), [
        'client_id' => $this->lead->client_id, 'date' => $date, 'time' => $time,
    ]);

    $book('2027-03-04', '11:00')->assertSessionHasErrors(['date' => 'The showroom is closed that day, for Founding Day.']);
    $book('2027-02-28', '11:00')->assertSessionHasErrors('time');
    $book('2027-03-03', '17:30')->assertSessionHasErrors('time');
    $book('2027-03-03', '11:15')->assertSessionHasErrors('time');

    expect(ShowroomBooking::query()->count())->toBe(0);
});

test('only the lead owner books, assigns and changes', function () {
    $visit = ($this->visit)();
    $other = staff(Role::Marketing);

    $this->actingAs($other)->post(route('marketing.visits.store'), ['client_id' => $this->lead->client_id, 'date' => '2027-03-03', 'time' => '11:00'])->assertForbidden();
    $this->actingAs($other)->post(route('marketing.visits.assign', $visit), ['sales_id' => $this->paolo->id])->assertForbidden();
    $this->actingAs($other)->put(route('marketing.visits.update', $visit), ['date' => '2027-03-05', 'time' => '11:00', 'reason' => 'x'])->assertForbidden();
    $this->actingAs($other)->post(route('marketing.visits.cancel', $visit), ['reason' => 'x'])->assertForbidden();
});

test('assigning asks the sales person, who can be reminded', function () {
    $visit = ($this->visit)();

    $this->actingAs($this->bea)->post(route('marketing.visits.assign', $visit), ['sales_id' => $this->bea->id])->assertSessionHasErrors('sales_id');
    $this->post(route('marketing.visits.assign', $visit), ['sales_id' => $this->paolo->id])->assertSessionHasNoErrors();

    expect($visit->refresh())->status->toBe(BookingStatus::AwaitingSales)->sales_id->toBe($this->paolo->id);

    $this->post(route('marketing.visits.remind', $visit));
    expect($this->paolo->notifications()->where('type', 'visit.assigned')->count())->toBe(2);
});

test('the picker shows who is free, who is busy and who declined', function () {
    $kim = staff(Role::Sales, 'Kim Abad');
    $dino = staff(Role::Sales, 'Dino Reyes');
    $service = app(ShowroomBookingService::class);
    $busy = ($this->visit)('2027-03-03', '10:30', leadOf($this->bea, 'Karen Dizon', phone: '09175550140'));
    $service->assign($busy, $this->bea, $this->paolo);

    $visit = ($this->visit)();
    $visit->responses()->create(['sales_id' => $dino->id, 'decision' => BookingDecision::Declined, 'reason' => 'On leave that day', 'starts_at' => $visit->starts_at, 'responded_at' => now()]);

    $this->actingAs($this->bea)->get(route('marketing.visits', ['visit' => $visit->id]))->assertInertia(fn (Assert $page) => $page
        ->where('selected.declined', 'Dino Reyes declined. On leave that day. Choose someone else.')
        ->where('selected.people.0.name', $kim->name)->where('selected.people.0.free', true)
        ->where('selected.people.1.note', 'Has a visit at 10:30 AM, at about the same time')
        ->where('selected.people.2.declined', true));
});

test('visits that need action say how soon they are and what to do next', function () {
    $unclaimed = ($this->visit)('2027-03-02', '11:00', leadOf(null, 'Mira Castillo', phone: '09175550141'));
    $declined = ($this->visit)();
    $declined->responses()->create(['sales_id' => $this->paolo->id, 'decision' => BookingDecision::Declined, 'reason' => 'On leave', 'starts_at' => $declined->starts_at, 'responded_at' => now()]);
    $open = ($this->visit)('2027-03-05', '11:00', leadOf($this->bea, 'Sofia Tan', phone: '09175550142'));

    $this->actingAs($this->bea)->get(route('marketing.visits'))->assertInertia(fn (Assert $page) => $page
        ->missing('closed')
        ->where('needsAction.0.id', $unclaimed->id)->where('needsAction.0.soon', 'tomorrow')->where('needsAction.0.hint', 'Claim the lead first.')
        ->where('needsAction.1.id', $declined->id)->where('needsAction.1.soon', 'in 2 days')->where('needsAction.1.hint', 'Choose another sales person.')
        ->where('needsAction.2.id', $open->id)->where('needsAction.2.soon', 'in 4 days')->where('needsAction.2.hint', null));
});

test('a visit in the tables has what its view window shows', function () {
    $visit = ($this->visit)();
    $visit->responses()->create(['sales_id' => staff(Role::Sales, 'Dino Reyes')->id, 'decision' => BookingDecision::Declined, 'reason' => 'On leave', 'starts_at' => $visit->starts_at, 'responded_at' => now()]);
    $visit->update(['notes' => 'White quartz.']);
    app(ShowroomBookingService::class)->assign($visit, $this->bea, $this->paolo);

    $this->actingAs($this->bea)->get(route('marketing.visits'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.client_id', $this->lead->client_id)
        ->where('waiting.0.full_day', 'Wednesday, Mar 3, 2027')->where('waiting.0.ends', '12:00 PM')
        ->where('waiting.0.date', '2027-03-03')->where('waiting.0.starts', '11:00')
        ->where('waiting.0.notes', 'White quartz.')->where('waiting.0.owner', 'Bea Navarro')
        ->where('waiting.0.booked', 'Bea Navarro, Mar 1, 2027')
        ->where('waiting.0.answers.0.name', 'Dino Reyes')->where('waiting.0.answers.0.declined', true)->where('waiting.0.answers.0.reason', 'On leave'));

    $this->actingAs(staff(Role::Marketing))->get(route('marketing.visits'))->assertInertia(fn (Assert $page) => $page->has('waiting', 0));
});

test('moving a visit asks Sales again and tells the client why', function () {
    $visit = ($this->visit)();
    app(ShowroomBookingService::class)->assign($visit, $this->bea, $this->paolo);
    $visit->refresh()->update(['status' => BookingStatus::Confirmed]);

    $this->actingAs($this->bea)->put(route('marketing.visits.update', $visit), ['date' => '2027-03-05', 'time' => '14:00'])->assertSessionHasErrors('reason');
    $this->put(route('marketing.visits.update', $visit), ['date' => '2027-03-05', 'time' => '14:00', 'reason' => 'The slab arrives later.'])->assertSessionHasNoErrors()->assertRedirect(route('marketing.visits'));

    expect($visit->refresh()->status)->toBe(BookingStatus::AwaitingSales)
        ->and(LocalTime::from($visit->starts_at)->format('Y-m-d H:i'))->toBe('2027-03-05 14:00')
        ->and($this->lead->client->user->notifications()->where('type', 'visit.changed')->value('data')['body'])->toContain('The slab arrives later.')
        ->and($this->paolo->notifications()->where('type', 'visit.changed')->count())->toBe(1);
});

test('a cancelled visit stays cancelled', function () {
    $visit = ($this->visit)();

    $this->actingAs($this->bea)->post(route('marketing.visits.cancel', $visit), ['reason' => 'The client is abroad.'])->assertRedirect(route('marketing.visits'));
    $this->post(route('marketing.visits.assign', $visit), ['sales_id' => $this->paolo->id])->assertInertiaFlash('toast.type', 'error');

    expect($visit->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and(AuditLog::query()->where('event', 'booking.cancelled')->value('reason'))->toBe('The client is abroad.');
});

test('a holiday added on a booked day tells the lead owner', function () {
    ($this->visit)();
    Holiday::create(['holiday_date' => '2027-03-03', 'name' => 'Founding Day']);

    expect($this->bea->notifications()->where('type', 'visit.holiday')->count())->toBe(1);
});

test('a holiday restored after its day tells nobody', function () {
    ($this->visit)();
    $holiday = Holiday::create(['holiday_date' => '2027-03-03', 'name' => 'Founding Day', 'archived_at' => now()]);
    $this->bea->notifications()->delete();
    $this->travelTo(LocalTime::parse('2027-03-04')->utc());
    $holiday->update(['archived_at' => null]);

    expect($this->bea->notifications()->where('type', 'visit.holiday')->count())->toBe(0);
});

test('a visit whose time passed before Sales approved it expires', function () {
    $visit = ($this->visit)();
    $confirmed = ($this->visit)('2027-03-03', '15:00');
    $confirmed->update(['status' => BookingStatus::Confirmed]);

    $this->travelTo(LocalTime::parse('2027-03-04')->utc());
    $this->artisan('visits:expire')->assertSuccessful();

    expect($visit->refresh()->status)->toBe(BookingStatus::Expired)
        ->and($confirmed->refresh()->status)->toBe(BookingStatus::Confirmed);
});
