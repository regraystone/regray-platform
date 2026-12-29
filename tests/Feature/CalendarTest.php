<?php

use App\Enums\BookingStatus;
use App\Enums\Fulfillment;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use App\Models\Inquiry;
use App\Models\Installer;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PaymentLedger;
use Illuminate\Support\Facades\Storage;

/*
 * Who sees what on the calendar, as docs/system-documentation.md lists it.
 * Everything is checked in what the server sends, not in what the page shows.
 */
beforeEach(function () {
    // Tuesday, 9 AM in Manila.
    $this->travelTo(LocalTime::parse('2027-01-12', '09:00'));
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->lea = staff(Role::Draftsman, 'Lea Gomez');

    // An inquiry with one schedule of every kind in the week of January 11.
    $this->full = function (string $client, User $marketing, User $sales, User $draftsman, string $installer): Inquiry {
        $inquiry = withAddress(qualifiedFor($sales, $client, draftsman: $draftsman, marketing: $marketing));
        $inquiry->update(['target_date' => '2027-01-16']);
        $inquiry->projects->first()->update(['service_id' => Service::query()->where('fulfillment', Fulfillment::Installed)->value('id')]);
        $inquiry->lead->bookings()->create(['starts_at' => LocalTime::parse('2027-01-15', '10:00')->utc(), 'ends_at' => LocalTime::parse('2027-01-15', '11:00')->utc(), 'status' => BookingStatus::Confirmed, 'sales_id' => $sales->id, 'booked_by' => $marketing->id]);
        SiteVisit::query()->create(['inquiry_id' => $inquiry->id, 'starts_at' => LocalTime::parse('2027-01-14', '09:00')->utc(), 'ends_at' => LocalTime::parse('2027-01-14', '11:00')->utc(), 'booked_by' => $sales->id]);
        $inquiry->installerAssignments()->create(['installer_id' => Installer::create(['name' => $installer, 'phone' => '0917'.fake()->unique()->numerify('#######')])->id, 'starts_on' => '2027-01-13', 'ends_on' => '2027-01-15', 'assigned_by' => $marketing->id]);
        ($this->dated)($inquiry, '2027-01-12', '2027-01-13', '2027-01-15');

        return $inquiry->refresh();
    };
    $this->dated = function (Inquiry $inquiry, string $delivery, string $starts, string $ends, bool $isApproved = true): Schedule {
        $schedule = $inquiry->schedules()->create([
            'version' => $inquiry->schedules()->count() + 1, 'created_by' => $this->bea->id, 'sent_at' => now(),
            'delivery_starts_at' => LocalTime::parse($delivery, '13:00')->utc(), 'delivery_ends_at' => LocalTime::parse($delivery, '15:00')->utc(),
        ]);
        $schedule->projects()->create(['inquiry_project_id' => $inquiry->projects->first()->id, 'starts_on' => $starts, 'ends_on' => $ends]);

        if ($isApproved) {
            $schedule->response()->create(['decision' => ScheduleDecision::Approved, 'responded_at' => now()]);
        }

        return $schedule;
    };
    $this->calendar = fn (User $user, array $query = []): array => $this->actingAs($user)
        ->get(route($user->isStaff() ? 'staff.calendar' : 'client.calendar', ['day' => '2027-01-12', ...$query]))->assertOk()->inertiaProps('calendar');
    // Its kinds, by whose they are.
    $this->seen = function (User $user): array {
        $calendar = ($this->calendar)($user);

        return collect($calendar['visits'])->groupBy(fn (array $visit): string => $user->isStaff() ? $calendar['windows'][$visit['bar']]['title'] : 'own')
            ->map(fn ($visits) => $visits->pluck('kind')->unique()->sort()->values()->all())->sortKeys()->all();
    };
    $this->ours = ($this->full)('Ana Reyes', $this->bea, $this->paolo, $this->lea, 'Rico Manalo');
    $this->theirs = ($this->full)('Ben Cruz', staff(Role::Marketing), staff(Role::Sales), staff(Role::Draftsman), 'Ramon Cruz');
    $this->unclaimed = ($this->full)('Cara Lim', staff(Role::Marketing), staff(Role::Sales), staff(Role::Draftsman), 'Leo Garcia');
    $this->unclaimed->lead->update(['owner_id' => null]);
});

$all = ['completion', 'delivery', 'installer', 'project', 'showroom', 'site', 'target'];
$back = ['completion', 'delivery', 'installer', 'project', 'site', 'target'];

test('marketing, sales and the draftsman see only their own', function (string $who, array $kinds) {
    expect(($this->seen)($this->{$who}))->toBe(['Ana Reyes' => $kinds]);
})->with([['bea', $all], ['paolo', $all], ['lea', $back]]);

test('the owner and the Administrator see everything, unclaimed leads too', function (Role $role) use ($all) {
    expect(($this->seen)(staff($role)))->toBe(['Ana Reyes' => $all, 'Ben Cruz' => $all, 'Cara Lim' => $all]);
})->with([Role::Owner, Role::Administrator]);

test('the coordinators see every claimed inquiry, but no showroom visit', function (Role $role) use ($back) {
    $user = staff($role);
    expect(($this->seen)($user))->toBe(['Ana Reyes' => $back, 'Ben Cruz' => $back]);

    // Seeing the dates does not open an inquiry that has not reached their step.
    $calendar = ($this->calendar)($user);
    expect($calendar['kinds'])->toBe(['site', 'delivery', 'project', 'installer', 'completion', 'target'])
        ->and(collect($calendar['windows'])->pluck('url')->unique()->all())->toBe([null])
        ->and(collect($calendar['windows'])->every(fn (array $window): bool => str_contains((string) $window['note'], 'once it reaches your step')))->toBeTrue();
})->with([Role::RecordsCoordinator, Role::OperationsCoordinator, Role::InstallationCoordinator, Role::SupplyOperations, Role::ProjectCoordinator]);

test('accounting sees only deliveries and target completions of approved quotations, in the windows too', function () {
    $carla = staff(Role::Accounting);
    expect(($this->seen)($carla))->toBe([]);

    acceptedFor($this->ours, $this->paolo);
    expect(($this->seen)($carla))->toBe(['Ana Reyes' => ['completion', 'delivery']]);

    $sent = json_encode($this->actingAs($carla)->get(route('staff.calendar', ['day' => '2027-01-12']))->inertiaProps('calendar'));
    expect($sent)->not->toContain('Rico Manalo')->not->toContain('Project days')->not->toContain('Ben Cruz')->not->toContain('Installer');
});

test('a client sees only their own, never the installer or a reason', function () {
    $client = $this->ours->client->user;
    $this->ours->update(['status' => InquiryStatus::Delayed]);
    $this->ours->statusHistory()->create(['status' => InquiryStatus::Delayed, 'reason' => 'A slab broke.', 'changed_by' => $this->bea->id, 'changed_at' => now()]);
    $calendar = ($this->calendar)($client);

    expect(($this->seen)($client))->toBe(['own' => ['completion', 'delivery', 'project', 'showroom', 'site', 'target']])
        ->and($calendar['is_client'])->toBeTrue()
        ->and($calendar['kinds'])->not->toContain('installer')
        ->and(collect($calendar['visits'])->firstWhere('kind', 'project')['state'])->toBe('delayed')
        ->and(collect($calendar['windows'])->pluck('url')->unique()->all())->toBe([null]);

    foreach (['Rico Manalo', 'Installer', 'Installation', 'A slab broke', 'Ben Cruz', 'Cara Lim', $this->theirs->reference] as $hidden) {
        expect(json_encode($calendar))->not->toContain($hidden);
    }

    // The staff read the reason.
    expect(json_encode(($this->calendar)($this->paolo)))->toContain('A slab broke');
});

test('a lead that moves takes its schedules along', function () {
    $new = staff(Role::Marketing);
    $this->ours->lead->update(['owner_id' => $new->id]);

    expect(($this->seen)($this->bea))->toBe([])->and(array_keys(($this->seen)($new)))->toBe(['Ana Reyes']);
});

test('cancelled inquiries are left out, and one for refund has no planned work', function () {
    $owner = staff(Role::Owner);
    $this->ours->update(['status' => InquiryStatus::Cancelled]);
    $this->theirs->update(['status' => InquiryStatus::ForRefund]);
    $seen = ($this->seen)($owner);

    expect($seen['Ana Reyes'])->toBe(['showroom'])->and($seen['Ben Cruz'])->toBe(['showroom', 'site']);
});

test('new dates show beside the approved ones, without drawing the same day twice', function () {
    $approved = $this->ours->approvedSchedule();
    $new = ($this->dated)($this->ours, '2027-01-12', '2027-01-13', '2027-01-16', false);
    $calendar = ($this->calendar)($this->paolo);
    $visits = collect($calendar['visits'])->groupBy('bar');

    expect($visits["project-{$approved->projects->first()->id}"]->pluck('day')->all())->toBe(['2027-01-13', '2027-01-14', '2027-01-15'])
        ->and($visits["project-{$new->projects->first()->id}"]->map(fn (array $one): array => [$one['day'], $one['state']])->all())->toBe([['2027-01-16', 'waiting']])
        ->and($visits["completion-{$approved->id}"]->pluck('day')->all())->toBe(['2027-01-15'])
        ->and($visits["completion-{$new->id}"]->pluck('state', 'day')->all())->toBe(['2027-01-16' => 'waiting'])
        // Its delivery did not move.
        ->and($visits)->not->toHaveKey("delivery-{$new->id}");

    // The client goes straight to where they answer.
    $own = collect(($this->calendar)($this->ours->client->user)['visits'])->firstWhere('bar', "completion-{$new->id}");
    expect($own['url'])->toBe(route('client.calendar', ['schedule' => $this->ours->reference, 'day' => '2027-01-12'], absolute: false));
});

test('finished work stays with its actual dates', function () {
    $this->ours->projects()->update(['started_at' => LocalTime::parse('2027-01-11', '08:00')->utc(), 'finished_at' => LocalTime::parse('2027-01-12', '08:30')->utc()]);
    $this->ours->update(['status' => InquiryStatus::Completed]);
    $visits = collect(($this->calendar)($this->paolo)['visits']);
    $days = fn (string $kind): array => $visits->where('kind', $kind)->map(fn (array $one): array => [$one['day'], $one['state']])->values()->all();

    expect($days('project'))->toBe([['2027-01-11', 'done'], ['2027-01-12', 'done']])
        ->and($days('completion'))->toBe([['2027-01-12', 'done']])
        ->and($visits->where('kind', 'installer')->pluck('state')->unique()->all())->toBe(['done']);
});

test('work on hold and a missed completion are marked, and only the staff read Overdue', function () {
    $arnel = staff(Role::ProjectCoordinator);
    $this->travelTo(LocalTime::parse('2027-01-17', '09:00'));
    $completion = fn (User $user): array => collect(($this->calendar)($user)['visits'])->firstWhere('bar', "completion-{$this->ours->approvedSchedule()->id}");

    expect($completion($arnel))->toMatchArray(['state' => 'attention', 'word' => 'Overdue', 'day' => '2027-01-15'])
        ->and($completion($this->ours->client->user))->toMatchArray(['state' => 'confirmed', 'word' => null])
        ->and(json_encode(($this->calendar)($this->ours->client->user)))->not->toContain('verdue');
    $action = fn (User $user): ?array => ($this->calendar)($user)['windows']["completion-{$this->ours->approvedSchedule()->id}"]['action'];
    expect($action($arnel)['label'])->toBe('Change the dates')->and($action(staff(Role::Owner)))->toBeNull();

    $this->ours->update(['status' => InquiryStatus::OnHold]);
    expect($completion($arnel))->toMatchArray(['state' => 'hold', 'word' => 'On hold']);
});

test('dates the client turned down stay until new ones are sent', function () {
    $schedule = $this->ours->approvedSchedule();
    $schedule->response->update(['decision' => ScheduleDecision::AnotherDate, 'reason' => 'We are away.', 'preferred_on' => '2027-01-25']);
    $calendar = ($this->calendar)($this->paolo);
    $visits = collect($calendar['visits']);

    foreach (['delivery', 'project', 'installer', 'completion'] as $kind) {
        expect($visits->firstWhere('kind', $kind))->toMatchArray(['state' => 'attention', 'word' => 'Another date asked']);
    }
    expect($calendar['windows']["delivery-{$schedule->id}"]['rows'])->toContain(['Client prefers', 'Mon, Jan 25'], ['Their reason', 'We are away.']);

    $own = collect(($this->calendar)($this->ours->client->user)['visits'])->whereIn('kind', ['delivery', 'project', 'completion']);
    expect($own->pluck('kind')->unique())->toHaveCount(3)
        ->and($own->pluck('state')->unique()->values()->all())->toBe(['waiting'])
        ->and($own->pluck('word')->unique()->values()->all())->toBe(['We will send you new dates'])
        ->and($own->pluck('url')->unique()->values()->all())->toBe([null]);
});

test('a client who turned down a change sees only the dates in force', function () {
    $new = ($this->dated)($this->ours, '2027-01-19', '2027-01-20', '2027-01-21', false);
    $new->response()->create(['decision' => ScheduleDecision::AnotherDate, 'reason' => 'Too late.', 'responded_at' => now()]);
    $bars = fn (User $user): array => collect(($this->calendar)($user)['visits'])->pluck('bar')->unique()->values()->all();

    expect($bars($this->paolo))->toContain("delivery-{$new->id}")
        ->and($bars($this->ours->client->user))->toContain("delivery-{$this->ours->approvedSchedule()->id}")->not->toContain("delivery-{$new->id}");
});

test('Records records an answer, and the Project Coordinator sets new dates, from the window', function () {
    $this->ours->statusHistory()->create(['status' => InquiryStatus::NotStarted, 'changed_by' => $this->bea->id, 'changed_at' => now()]);
    $new = ($this->dated)($this->ours, '2027-01-19', '2027-01-20', '2027-01-21', false);
    $tess = staff(Role::RecordsCoordinator);
    $arnel = staff(Role::ProjectCoordinator);
    $others = [staff(Role::Owner), staff(Role::OperationsCoordinator), $this->bea];
    $action = fn (User $user, string $bar): ?array => ($this->calendar)($user)['windows'][$bar]['action'];
    $bar = "delivery-{$new->id}";
    $record = ['label' => 'Record the answer', 'url' => route('records.approvals', ['item' => "schedule-{$new->id}"], absolute: false)];
    $dates = ['label' => 'Set new dates', 'url' => route('project.projects.show', ['inquiry' => $this->ours, 'dates' => 1], absolute: false)];

    // A client with an account has a day to answer in it.
    expect($action($tess, $bar))->toBeNull()->and($action($arnel, $bar))->toBeNull();
    $this->travelTo(LocalTime::parse('2027-01-13', '10:00'));
    expect($action($tess, $bar))->toBe($record)->and($action($arnel, $bar))->toBeNull();

    // One without an account has the answer to their visit recorded too.
    $visit = $this->ours->siteVisits()->sole();
    expect($action($tess, "site-{$visit->id}"))->toBeNull();
    $this->ours->client->update(['user_id' => null]);
    expect($action($tess, "site-{$visit->id}"))->toBe(['label' => 'Record the answer', 'url' => route('records.approvals', ['item' => "visit-{$visit->id}"], absolute: false)]);

    $new->response()->create(['decision' => ScheduleDecision::AnotherDate, 'reason' => 'Too late.', 'responded_at' => now()]);
    expect($action($arnel, $bar))->toBe($dates)->and($action($tess, $bar))->toBeNull();

    // Dates that passed without an answer.
    $new->response()->delete();
    $this->travelTo(LocalTime::parse('2027-01-21', '09:00'));
    expect($action($arnel, $bar))->toBe($dates);

    foreach ($others as $user) {
        expect($action($user, $bar))->toBeNull();
    }
});

test('accounting reads what is due next', function () {
    Storage::fake('local');
    $carla = staff(Role::Accounting);
    acceptedFor($this->ours, $this->paolo);
    $schedule = $this->ours->approvedSchedule();
    $rows = fn (string $kind): array => ($this->calendar)($carla)['windows']["{$kind}-{$schedule->id}"]['rows'];

    expect($rows('delivery'))->toContain(['Next payment', 'Initial payment'], ['Amount due', '₱19,891.20']);
    paidBy($this->ours, $carla);
    expect($rows('completion'))->toContain(['Next payment', 'After completion'], ['Amount due', '₱19,891.20']);
    paidBy($this->ours, $carla, PaymentLedger::of($this->ours->refresh())->balance());
    expect($rows('delivery'))->toContain(['Next payment', 'Nothing due'])
        ->and(array_column($rows('delivery'), 0))->not->toContain('Amount due')
        // Nobody else reads the money.
        ->and(json_encode(($this->calendar)($this->lea)))->not->toContain('Next payment');
});

test('a client’s list on a phone reaches past the month', function () {
    ($this->dated)($this->ours, '2027-03-01', '2027-03-02', '2027-03-04');
    $calendar = ($this->calendar)($this->ours->client->user);

    expect(collect($calendar['coming'])->pluck('day'))->toContain('2027-03-04')
        ->and(collect($calendar['visits'])->pluck('day'))->not->toContain('2027-03-04')
        ->and(collect($calendar['coming'])->pluck('bar')->diff(array_keys($calendar['windows'])))->toBeEmpty()
        ->and(($this->calendar)($this->paolo)['coming'])->toBe([]);
});
