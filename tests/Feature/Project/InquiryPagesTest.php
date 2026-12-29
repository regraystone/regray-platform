<?php

use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use App\Models\ConversationMember;
use App\Models\Inquiry;
use App\Models\Schedule;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    // A Monday.
    $this->travelTo(LocalTime::parse('2027-03-01', '09:00'));

    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->arnel = staff(Role::ProjectCoordinator, 'Arnel Castro');

    // An order whose materials are all released.
    $this->ready = function (string $client): Inquiry {
        $inquiry = qualifiedFor($this->paolo, $client);
        $inquiry->update(['status' => InquiryStatus::NotStarted, 'target_date' => '2027-03-20', 'delivery_method' => DeliveryMethod::Delivery]);
        $inquiry->statusHistory()->create(['status' => InquiryStatus::NotStarted, 'changed_by' => $this->arnel->id, 'changed_at' => now()]);

        return $inquiry->refresh();
    };
    $this->inquiry = ($this->ready)('Carlo Domingo');

    // Sent directly, with a delivery of any length.
    $this->sent = function (string $date, string $time, int $hours): Schedule {
        $starts = LocalTime::parse($date, $time);
        $schedule = $this->inquiry->schedules()->create([
            'version' => 1, 'delivery_starts_at' => $starts->utc(), 'delivery_ends_at' => $starts->addHours($hours)->utc(),
            'created_by' => $this->arnel->id, 'sent_at' => now(),
        ]);
        $schedule->projects()->create(['inquiry_project_id' => $this->inquiry->projects->first()->id, 'starts_on' => '2027-03-17', 'ends_on' => '2027-03-19']);

        return $schedule;
    };
    $this->deliveries = fn (array $query) => collect($this->actingAs($this->arnel)->get(route('staff.calendar', $query))->assertOk()->inertiaProps('calendar.visits'))
        ->where('kind', 'delivery')->values();
});

test('the list opens the chat only for a member, and reads the same however many rows it has', function () {
    $chat = $this->inquiry->conversation()->firstOrFail();
    $page = fn () => $this->actingAs($this->arnel)->get(route('project.inquiries'))->assertOk();
    $queries = function () use ($page): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $page();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $page()->assertInertia(fn (Assert $page) => $page
        ->where('inquiries.0.chat_id', null)
        ->where('inquiries.0.job_order_url', null));
    $this->get(route('project.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('inquiry.group_chat_id', null));

    $chat->members()->create(['user_id' => $this->arnel->id, 'role' => ConversationMember::MEMBER]);
    $page()->assertInertia(fn (Assert $page) => $page->where('inquiries.0.chat_id', $chat->id));
    $this->get(route('project.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('inquiry.group_chat_id', $chat->id));

    ($this->ready)('Lorna Villanueva');
    $two = $queries();
    ($this->ready)('Irene Santos');
    expect($queries())->toBe($two);
});

test('the inquiry shows where its dates and each project stand', function () {
    $page = fn () => $this->actingAs($this->arnel)->get(route('project.inquiries.show', $this->inquiry))->assertOk();

    $page()->assertInertia(fn (Assert $page) => $page
        ->where('schedule.needs_dates', true)
        ->where('schedule.wanted', 'Mar 20, 2027')
        ->where('schedule.finish', null)
        ->where('schedule.state.label', 'Not sent')
        ->where('schedule.projects.0.dates', 'No dates yet'));

    $schedule = ($this->sent)('2027-03-03', '09:00', 2);
    $page()->assertInertia(fn (Assert $page) => $page
        ->where('schedule.needs_dates', false)
        ->where('schedule.finish', 'Mar 19, 2027')
        ->where('schedule.state.label', 'With the client')
        ->where('schedule.projects.0.dates', 'Mar 17 to 19')
        ->where('schedule.projects.0.state.label', 'Not started'));

    $answer = $schedule->response()->create(['decision' => ScheduleDecision::AnotherDate, 'reason' => 'Too soon.', 'responded_at' => now()]);
    $page()->assertInertia(fn (Assert $page) => $page
        ->where('schedule.needs_dates', true)
        ->where('schedule.state.label', 'Another date asked'));

    $answer->update(['decision' => ScheduleDecision::Approved, 'reason' => null]);
    $this->inquiry->projects->first()->update(['started_at' => now(), 'finished_at' => now()]);
    $page()->assertInertia(fn (Assert $page) => $page
        ->where('schedule.needs_dates', false)
        ->where('schedule.state.label', 'Approved')
        ->where('schedule.finished', 1)
        ->where('schedule.projects.0.dates', 'Finished Mar 1'));
});

test('a delivery over several days is one bar on each day, Sundays and days before the shown month included', function () {
    // Ten days, from Wednesday March 3 to Saturday March 13.
    $schedule = ($this->sent)('2027-03-03', '09:00', 240);

    $month = ($this->deliveries)(['day' => '2027-03-03']);
    expect($month->pluck('day')->all())->toBe(array_map(fn (int $day): string => sprintf('2027-03-%02d', $day), range(3, 13)))
        ->and($month->pluck('bar')->unique()->all())->toBe(["delivery-{$schedule->id}"])
        ->and($month->pluck('key')->unique()->count())->toBe(11)
        ->and($month->pluck('minutes')->unique()->all())->toBe([0])
        ->and($month->first()['name'])->toBe('Delivery')
        ->and($this->get(route('staff.calendar', ['day' => '2027-03-03']))->inertiaProps("calendar.windows.delivery-{$schedule->id}.when"))->toBe('Wed, Mar 3, 9:00 AM to Sat, Mar 13, 9:00 AM');

    // It left on March 26, before the first week that April shows.
    $schedule->update(['delivery_starts_at' => $schedule->delivery_starts_at->addDays(23), 'delivery_ends_at' => $schedule->delivery_ends_at->addDays(23)]);
    expect(($this->deliveries)(['day' => '2027-04-10'])->pluck('day')->first())->toBe('2027-03-29')
        ->and(($this->deliveries)(['day' => '2027-05-15']))->toBeEmpty();
});

test('a delivery that ends by midnight keeps its time in its own day', function (int $hours) {
    ($this->sent)('2027-03-03', '14:00', $hours);

    expect(($this->deliveries)(['day' => '2027-03-03'])->map(fn (array $visit): array => [$visit['day'], $visit['start'], $visit['minutes']])->all())
        ->toBe([['2027-03-03', 14 * 60, $hours * 60]]);
})->with([2, 10]);
