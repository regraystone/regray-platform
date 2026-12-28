<?php

use App\Enums\Fulfillment;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use App\Http\Presenters\InstallerPresenter;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\InstallerChangeRequest;
use App\Models\Product;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\InquiryService;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\ScheduleReminder;
use App\Services\ScheduleService;
use App\Services\StockService;
use App\Support\LocalTime;
use App\Support\WorkingDays;
use Database\Seeders\ProjectDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    // A Monday, so the dates below fall on known working days.
    $this->travelTo(LocalTime::parse('2027-03-01', '09:00'));

    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    $this->dennis = staff(Role::OperationsCoordinator, 'Dennis Ocampo');
    $this->joy = staff(Role::InstallationCoordinator, 'Joy Ramirez');
    $this->mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $this->arnel = staff(Role::ProjectCoordinator, 'Arnel Castro');
    $this->rafael = staff(Role::Owner, 'Rafael Lim');

    $this->inquiry = withAddress(qualifiedFor($this->paolo, 'Carlo Domingo'));
    $this->inquiry->update(['target_date' => '2027-03-20']);
    $this->project = $this->inquiry->projects->first();
    $this->project->update(['service_id' => Service::query()->where('fulfillment', Fulfillment::Installed)->value('id')]);
    $this->client = $this->inquiry->client->user;

    $this->ramon = Installer::create(['name' => 'Ramon Cruz', 'phone' => '09175550181']);
    $this->rico = Installer::create(['name' => 'Rico Manalo', 'phone' => '09175550185']);

    // Paid, checked, its job order out, Ramon on it, and every material released.
    $this->released = function (): void {
        acceptedFor($this->inquiry, $this->paolo);
        paidBy($this->inquiry, $this->carla);
        app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, null);
        app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
        $installers = app(InstallerService::class);
        $adhesive = Product::create(['type' => ProductType::Supply, 'name' => 'Stone adhesive, 20 kg bag', 'slug' => 'stone-adhesive'])->refresh();
        app(StockService::class)->addQuantity($adhesive, $this->mario, ['quantity' => '20']);
        $installers->assign($this->inquiry->refresh(), $this->ramon, $this->joy);
        $supply = $installers->addSupply($this->inquiry, $this->project, $adhesive, '2', $this->joy);
        $installers->check($this->inquiry, $this->project, true, $this->joy);
        $installers->submit($this->inquiry, $this->joy);
        app(MaterialReleaseService::class)->releaseSupply($this->inquiry->refresh(), $supply, $this->mario);
        $this->inquiry->refresh();
    };
    $this->assignment = fn (): InstallerAssignment => InstallerAssignment::query()->current()->where('inquiry_id', $this->inquiry->id)->where('installer_id', $this->ramon->id)->sole();

    // Delivery on Wednesday, the work Thursday to Monday.
    $this->dates = fn (array $more = []): array => [
        'delivery_date' => '2027-03-03',
        'delivery_time' => '09:00',
        'delivery_hours' => '2',
        'projects' => [['id' => $this->project->id, 'starts_on' => '2027-03-04', 'days' => '3', 'extra' => []]],
        'installer' => ['starts_on' => '2027-03-04', 'days' => '3'],
        'reason' => null,
        ...$more,
    ];
    $this->send = fn (array $more = []) => $this->actingAs($this->arnel)->post(route('project.schedule.store', $this->inquiry), ($this->dates)($more));
    $this->approved = function (): Schedule {
        ($this->send)()->assertSessionHasNoErrors();
        $schedule = Schedule::query()->latest('id')->firstOrFail();
        app(ScheduleService::class)->respond($schedule, $this->client, ScheduleDecision::Approved);

        return $schedule->refresh();
    };
});

$pages = ['project.projects', 'project.inquiries'];

test('only the Project Coordinator opens their pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman, Role::Owner, Role::Accounting, Role::RecordsCoordinator, Role::OperationsCoordinator, Role::InstallationCoordinator, Role::SupplyOperations] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs($this->arnel)->get(route($page))->assertOk();
})->with($pages);

test('the Project Coordinator starts at the projects and can do what the documentation lists', function () {
    $this->actingAs($this->arnel)->get(route('dashboard'))->assertRedirect(route('project.projects'));
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $this->arnel->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::SchedulesManage, Permission::InquiriesStatusProject, Permission::InstallersRequestChange,
        Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
});

test('working days leave out Sundays and holidays, unless a day is added', function () {
    Holiday::create(['holiday_date' => '2027-03-05', 'name' => 'Founding Day']);
    $days = WorkingDays::from(LocalTime::now());
    $thursday = LocalTime::parse('2027-03-04');

    expect($days->end($thursday, 3)->format('Y-m-d'))->toBe('2027-03-08')
        ->and($days->end($thursday, 3, ['2027-03-07'])->format('Y-m-d'))->toBe('2027-03-07')
        ->and($days->count($thursday, LocalTime::parse('2027-03-08')))->toBe(3)
        ->and($days->isWorking(LocalTime::parse('2027-03-07')))->toBeFalse();
});

test('once every material is released the order waits for its schedule', function () {
    $this->actingAs($this->arnel)->get(route('project.schedule', $this->inquiry))->assertForbidden();
    ($this->released)();

    $notice = $this->arnel->notifications()->sole();
    expect($this->inquiry->status)->toBe(InquiryStatus::NotStarted)
        ->and($notice->data['title'])->toBe("{$this->inquiry->reference} is ready for its schedule")
        ->and($notice->data['url'])->toBe(route('project.projects.show', $this->inquiry, absolute: false));

    $this->get(route('project.projects'))->assertInertia(fn (Assert $page) => $page
        ->component('project/projects')
        ->has('waiting', 1)
        ->where('waiting.0.url', route('project.projects.show', $this->inquiry, absolute: false))
        ->where('waiting.0.heading', $this->inquiry->reference)
        ->where('waiting.0.who', "Carlo Domingo, {$this->inquiry->title()}")
        ->where('waiting.0.kind', 'Schedule')
        ->where('waiting.0.amount', 'Set the dates')
        ->where('with_client', [])
        ->where('inquiry_url', route('project.inquiries.show', $this->inquiry, absolute: false))
        ->where('order.stage', 'schedule')
        ->where('order.badge', ['label' => 'To schedule', 'tone' => 'slate'])
        ->where('order.line', 'For Carlo Domingo · materials released Mar 1')
        ->where('order.note', null)
        ->where('order.timeline', null)
        ->where('order.schedule.locked', null)
        ->where('order.schedule.versions', [])
        ->where('order.schedule.installer.name', 'Ramon Cruz')
        ->where('order.schedule.site.map', fn (?string $map) => str_starts_with((string) $map, 'https://www.google.com/maps/search/'))
        ->where('staff.counts.projects', 1));

    // Links in old notifications still lead to the order.
    $this->get(route('project.schedule', $this->inquiry))->assertRedirect(route('project.projects.show', $this->inquiry));
});

test('an order moves between the two lists, and its page shows what comes next', function () {
    ($this->released)();
    $page = fn (): array => $this->actingAs($this->arnel)->get(route('project.projects'))->assertOk()->inertiaProps();
    $kinds = fn (array $props): array => [array_column($props['waiting'], 'kind'), array_column($props['with_client'], 'kind'), $props['staff']['counts']['projects']];

    Holiday::create(['holiday_date' => '2027-03-05', 'name' => 'Founding Day']);
    ($this->send)()->assertSessionHasNoErrors();
    $this->travelTo(LocalTime::parse('2027-03-03', '09:00'));
    $props = $page();
    expect($kinds($props))->toBe([[], ['Dates sent'], 1])
        ->and($props['with_client'][0]['waiting'])->toBe('2 days')
        ->and($props['order']['stage'])->toBe('sent')
        ->and($props['order']['line'])->toBe('For Carlo Domingo · sent Mar 1, waiting 2 days')
        ->and($props['order']['sent'])->toBe('Mar 1, 9:00 AM')
        ->and($props['order']['planned_finish'])->toBe('Mar 8, 2027')
        ->and($props['order']['progress']['projects'][0]['line'])->toBe('Planned Mar 4 to 8, not approved yet. Ramon Cruz.')
        ->and($props['order']['timeline'])->toBe([
            'delivery' => ['from' => '2027-03-03', 'to' => '2027-03-03', 'text' => 'Mar 3, 2 hours'],
            'projects' => [['name' => $this->project->name, 'from' => '2027-03-04', 'to' => '2027-03-08', 'days' => 3]],
            'installer' => ['name' => 'Ramon Cruz', 'from' => '2027-03-04', 'to' => '2027-03-08'],
            'holidays' => [['date' => '2027-03-05', 'name' => 'Founding Day']],
        ]);

    app(ScheduleService::class)->respond(Schedule::query()->sole(), $this->client, ScheduleDecision::AnotherDate, 'We are away that week.');
    $props = $page();
    expect($kinds($props))->toBe([['New dates'], [], 1])
        ->and($props['order']['stage'])->toBe('another')
        ->and($props['order']['badge'])->toBe(['label' => 'Another date asked', 'tone' => 'rose'])
        ->and($props['order']['line'])->toBe('For Carlo Domingo · asked today')
        ->and($props['order']['note'])->toBe(['title' => 'Carlo Domingo asked for another date', 'text' => 'We are away that week.']);

    ($this->approved)();
    $props = $page();
    expect($kinds($props))->toBe([['Not started'], [], 1])
        ->and($props['waiting'][0]['amount'])->toBe('0 of 1 finished')
        ->and($props['order']['stage'])->toBe('work')
        ->and($props['order']['line'])->toBe('For Carlo Domingo · client approved the dates Mar 3');

    // Changed dates go to the client, and the approved ones stay in force.
    ($this->send)(['delivery_time' => '14:00', 'reason' => 'The truck is free only after lunch.'])->assertSessionHasNoErrors();
    $props = $page();
    expect($kinds($props))->toBe([['Not started'], [], 1])->and($props['order']['stage'])->toBe('work')->and($props['order']['sent'])->not->toBeNull();

    // For refund waits for others, and still opens by its link.
    $this->inquiry->refresh()->update(['status' => InquiryStatus::ForRefund]);
    $props = $page();
    expect($kinds($props))->toBe([[], [], 0])->and($props['order'])->toBeNull()->and($props['inquiry_url'])->toBeNull();
    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.stage', 'closed')
        ->where('order.badge.label', 'For refund'));
});

test('orders to set dates for come first, then the delayed, those on hold and the longest waiting', function () {
    // Each reached its schedule on its own day: [status, day, has an approved schedule].
    $rows = [
        'Ongoing late' => [InquiryStatus::Ongoing, '2027-02-20', true],
        'Ongoing early' => [InquiryStatus::Ongoing, '2027-02-10', true],
        'Held' => [InquiryStatus::OnHold, '2027-02-11', true],
        'Delayed' => [InquiryStatus::Delayed, '2027-02-24', true],
        'New late' => [InquiryStatus::NotStarted, '2027-02-26', false],
        'New early' => [InquiryStatus::NotStarted, '2027-02-25', false],
    ];

    foreach ($rows as $name => [$status, $day, $approved]) {
        $at = LocalTime::parse($day)->utc();
        $inquiry = qualifiedFor($this->paolo, $name);
        $inquiry->update(['status' => $status]);
        $inquiry->statusHistory()->create(['status' => InquiryStatus::NotStarted, 'changed_at' => $at]);

        if ($status !== InquiryStatus::NotStarted) {
            $inquiry->statusHistory()->create(['status' => $status, 'changed_at' => $at]);
        }

        if ($approved) {
            $inquiry->schedules()->create(['version' => 1, 'delivery_starts_at' => $at, 'delivery_ends_at' => $at->addHours(2), 'created_by' => $this->arnel->id, 'sent_at' => $at])
                ->response()->create(['decision' => ScheduleDecision::Approved, 'responded_at' => $at]);
        }
    }

    $waiting = collect($this->actingAs($this->arnel)->get(route('project.projects'))->assertOk()->inertiaProps('waiting'));

    expect($waiting->map(fn (array $row): string => str($row['who'])->before(',')->toString())->all())
        ->toBe(['New early', 'New late', 'Delayed', 'Held', 'Ongoing early', 'Ongoing late'])
        ->and($waiting->pluck('waiting')->all())->toBe(['4 days', '3 days', '5 days', '2 weeks', '2 weeks', '1 week']);
});

test('sending the dates makes a version for the client, and only new dates make another', function () {
    ($this->released)();

    ($this->send)()->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Schedule 1 sent to Carlo Domingo for approval.');
    $schedule = Schedule::query()->with('projects')->sole();
    $assignment = ($this->assignment)();

    expect($schedule->version)->toBe(1)
        ->and(ScheduleService::deliveryText($schedule))->toBe('Wed, Mar 3, 9:00 AM, 2 hours')
        ->and($schedule->projects->sole()->ends_on->format('Y-m-d'))->toBe('2027-03-06')
        ->and($assignment->starts_on?->format('Y-m-d'))->toBe('2027-03-04')
        ->and($assignment->ends_on?->format('Y-m-d'))->toBe('2027-03-06')
        ->and($this->client->notifications()->where('type', 'schedule.set')->count())->toBe(1)
        ->and($this->paolo->notifications()->where('type', 'schedule.set')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'schedule.sent')->count())->toBe(1);

    // The same dates send nothing new.
    ($this->send)()->assertSessionHasNoErrors();
    expect(Schedule::query()->count())->toBe(1);

    // Only the installer's days changed: no approval needed.
    ($this->send)(['installer' => ['starts_on' => '2027-03-05', 'days' => '2']])->assertSessionHasNoErrors();
    expect(Schedule::query()->count())->toBe(1)->and(($this->assignment)()->starts_on?->format('Y-m-d'))->toBe('2027-03-05');

    // A new date goes back to the client.
    ($this->send)(['delivery_time' => '13:00'])->assertSessionHasNoErrors();
    expect(Schedule::query()->count())->toBe(2)
        ->and($this->client->notifications()->where('type', 'schedule.changed')->count())->toBe(1)
        // They joined the group chat with the first version, once.
        ->and($this->inquiry->refresh()->chatIdFor($this->arnel))->not->toBeNull()
        ->and($this->inquiry->conversation->messages()->where('body', 'Arnel Castro (Project) joined the chat.')->count())->toBe(1);
});

test('dates on a Sunday, in the past or outside the project are refused', function () {
    ($this->released)();

    ($this->send)(['projects' => [['id' => $this->project->id, 'starts_on' => '2027-03-07', 'days' => '3', 'extra' => []]]])
        ->assertSessionHasErrors(['projects.0.starts_on' => 'That is a Sunday or a holiday. Add it as a working day, or choose another.']);
    ($this->send)(['delivery_date' => '2027-02-26'])->assertSessionHasErrors(['delivery_date' => 'Choose a day from today on.']);
    ($this->send)(['installer' => ['starts_on' => '2027-03-09', 'days' => '2']])
        ->assertSessionHasErrors('installer.starts_on');

    expect(Schedule::query()->count())->toBe(0);
});

test('a delivery takes up to 90 days, and reads in days from 24 hours on', function () {
    ($this->released)();
    $later = ['projects' => [['id' => $this->project->id, 'starts_on' => '2027-06-01', 'days' => '3', 'extra' => []]], 'installer' => ['starts_on' => '2027-06-01', 'days' => '3']];

    ($this->send)(['delivery_hours' => '2161', ...$later])->assertSessionHasErrors(['delivery_hours' => 'Between 1 and 2160 hours.']);
    ($this->send)(['delivery_hours' => '2160', ...$later])->assertSessionHasNoErrors();

    $schedule = Schedule::query()->sole();
    $takes = function (int $hours) use ($schedule): string {
        $schedule->delivery_ends_at = $schedule->delivery_starts_at->copy()->addHours($hours);

        return ScheduleService::deliveryText($schedule);
    };
    expect(ScheduleService::deliveryText($schedule))->toBe('Wed, Mar 3, 9:00 AM, 90 days')
        ->and($takes(23))->toBe('Wed, Mar 3, 9:00 AM, 23 hours')
        ->and($takes(24))->toBe('Wed, Mar 3, 9:00 AM, 1 day')
        ->and($takes(53))->toBe('Wed, Mar 3, 9:00 AM, 2 days 5 hours');
});

test('a project starts on the day the delivery arrives or later', function () {
    ($this->released)();

    // It leaves on Wednesday at 9 AM and arrives on Friday at 1 AM.
    ($this->send)(['delivery_hours' => '40'])->assertSessionHasErrors(['projects.0.starts_on' => 'The delivery arrives Mar 5. Start on that day or later.']);
    ($this->send)(['delivery_hours' => '39'])->assertSessionHasErrors('projects.0.starts_on');
    ($this->send)(['delivery_hours' => '38'])->assertSessionHasNoErrors();
});

test('approved dates can change once the delivery is done and a project is finished, and those keep theirs', function () {
    ($this->released)();
    $second = $this->inquiry->projects()->create(['position' => 2, 'name' => 'Backsplash', 'service_id' => $this->project->refresh()->service_id]);
    $first = ['id' => $this->project->id, 'starts_on' => '2027-03-04', 'days' => '3', 'extra' => []];
    $both = fn (string $starts, string $days): array => [
        'projects' => [$first, ['id' => $second->id, 'starts_on' => $starts, 'days' => $days, 'extra' => []]],
        'installer' => ['starts_on' => '2027-03-04', 'days' => '6'],
        'reason' => 'The wall is not ready.',
    ];
    ($this->send)($both('2027-03-08', '3'))->assertSessionHasNoErrors();
    $sent = Schedule::query()->sole();
    app(ScheduleService::class)->respond($sent, $this->client, ScheduleDecision::Approved);

    $this->travelTo(LocalTime::parse('2027-03-06', '15:00'));
    $this->post(route('project.projects.finish', ['inquiry' => $this->inquiry, 'project' => $this->project]), ['photos' => [UploadedFile::fake()->image('counter.jpg')]])->assertSessionHasNoErrors();
    $this->travelTo(LocalTime::parse('2027-03-09', '09:00'));

    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.schedule.delivery_settled', 'Done Mar 3')
        ->where('order.schedule.projects.0.settled', 'Finished Mar 6')
        ->where('order.schedule.projects.1.settled', null));

    // Two more days on the second one, with other dates typed over what is done.
    ($this->send)([
        ...$both('2027-03-08', '5'),
        'delivery_date' => '2027-03-20', 'delivery_time' => '13:00', 'delivery_hours' => '9',
        'projects' => [[...$first, 'starts_on' => '2027-03-22', 'days' => '1'], ['id' => $second->id, 'starts_on' => '2027-03-08', 'days' => '5', 'extra' => []]],
        'installer' => ['starts_on' => '2027-03-04', 'days' => '8'],
    ])->assertSessionHasNoErrors();

    $changed = Schedule::query()->with('projects')->latest('id')->firstOrFail();
    expect($changed->version)->toBe(2)
        ->and($changed->delivery_starts_at->equalTo($sent->delivery_starts_at))->toBeTrue()
        ->and($changed->delivery_ends_at->equalTo($sent->delivery_ends_at))->toBeTrue()
        ->and($changed->of($this->project)?->starts_on->format('Y-m-d'))->toBe('2027-03-04')
        ->and($changed->of($this->project)?->ends_on->format('Y-m-d'))->toBe('2027-03-06')
        ->and($changed->of($second)?->ends_on->format('Y-m-d'))->toBe('2027-03-12')
        ->and(($this->assignment)()->ends_on?->format('Y-m-d'))->toBe('2027-03-12');
});

test('a finished project keeps its approved dates, not later ones the client turned down', function () {
    ($this->released)();
    ($this->approved)();
    $later = ['projects' => [['id' => $this->project->id, 'starts_on' => '2027-03-08', 'days' => '3', 'extra' => []]], 'installer' => ['starts_on' => '2027-03-08', 'days' => '3'], 'reason' => 'The wall is not ready.'];
    ($this->send)($later)->assertSessionHasNoErrors();
    app(ScheduleService::class)->respond(Schedule::query()->latest('id')->firstOrFail(), $this->client, ScheduleDecision::AnotherDate, 'Keep the first dates.');

    $this->travelTo(LocalTime::parse('2027-03-08', '15:00'));
    $this->actingAs($this->arnel)->post(route('project.projects.finish', ['inquiry' => $this->inquiry, 'project' => $this->project]), ['photos' => [UploadedFile::fake()->image('counter.jpg')]])->assertSessionHasNoErrors();

    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.schedule.form.projects.0.starts_on', '2027-03-04'));
    $plan = ScheduleService::plan($this->inquiry->refresh(), ($this->dates)($later));
    expect($plan['projects'][$this->project->id]['starts_on']->format('Y-m-d'))->toBe('2027-03-04')
        // The installer still has the days the client turned down, but nothing is left to plan for them.
        ->and($plan['errors'])->toBe([]);
});

test('finished work goes back to its approved dates, so the rest goes to the client again', function () {
    ($this->released)();
    ($this->approved)();
    $this->actingAs($this->arnel)->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('order.schedule.must_send', false));

    // It finishes under the approved dates while the client checks later ones.
    ($this->send)(['projects' => [['id' => $this->project->id, 'starts_on' => '2027-03-08', 'days' => '3', 'extra' => []]], 'installer' => ['starts_on' => '2027-03-08', 'days' => '3'], 'reason' => 'The wall is not ready.'])->assertSessionHasNoErrors();
    $this->travelTo(LocalTime::parse('2027-03-08', '15:00'));
    $this->post(route('project.projects.finish', ['inquiry' => $this->inquiry, 'project' => $this->project]), ['photos' => [UploadedFile::fake()->image('counter.jpg')]])->assertSessionHasNoErrors();

    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('order.schedule.must_send', true));
});

test('an order delayed before work began has no status to go back to', function () {
    ($this->released)();
    ($this->approved)();
    $this->actingAs($this->arnel)->post(route('project.projects.status', $this->inquiry), ['status' => 'delayed', 'reason' => 'The truck broke down.'])->assertSessionHasNoErrors();

    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('order.progress.back_to', null));
});

test('after the client turns down a change, the approved dates can be sent again though they began', function () {
    ($this->released)();
    ($this->approved)();
    ($this->send)(['delivery_date' => '2027-03-12', 'projects' => [['id' => $this->project->id, 'starts_on' => '2027-03-15', 'days' => '3', 'extra' => []]], 'installer' => ['starts_on' => '2027-03-15', 'days' => '3'], 'reason' => 'The wall is not ready.'])->assertSessionHasNoErrors();
    app(ScheduleService::class)->respond(Schedule::query()->latest('id')->firstOrFail(), $this->client, ScheduleDecision::AnotherDate, 'Keep the first dates.');
    $this->travelTo(LocalTime::parse('2027-03-05', '09:00'));

    $form = $this->actingAs($this->arnel)->get(route('project.projects.show', $this->inquiry))->inertiaProps('order.schedule.form');
    expect([$form['delivery_date'], $form['projects'][0]['starts_on'], $form['installer']])
        ->toBe(['2027-03-03', '2027-03-04', ['starts_on' => '2027-03-04', 'days' => '3']]);

    $this->post(route('project.schedule.store', $this->inquiry), [...$form, 'reason' => 'As you asked.'])->assertSessionHasNoErrors();
    expect(Schedule::query()->latest('id')->firstOrFail()->version)->toBe(3)
        ->and(($this->assignment)()->starts_on?->format('Y-m-d'))->toBe('2027-03-04');
});

test('a date in the past can stay as it was, but not become another past date', function () {
    ($this->released)();
    ($this->approved)();
    // Nothing started, so nothing is settled yet.
    $this->travelTo(LocalTime::parse('2027-03-05', '09:00'));
    $project = fn (string $starts, string $days): array => ['projects' => [['id' => $this->project->id, 'starts_on' => $starts, 'days' => $days, 'extra' => []]], 'reason' => 'It takes longer.'];

    ($this->send)(['delivery_time' => '10:00', 'reason' => 'Late.'])->assertSessionHasErrors(['delivery_date' => 'Choose a day from today on.']);
    ($this->send)($project('2027-03-03', '3'))->assertSessionHasErrors(['projects.0.starts_on' => 'Choose a day from today on.']);
    ($this->send)([...$project('2027-03-04', '4'), 'installer' => ['starts_on' => '2027-03-04', 'days' => '4']])->assertSessionHasNoErrors();
    expect(Schedule::query()->with('projects')->latest('id')->firstOrFail()->endsOn()?->format('Y-m-d'))->toBe('2027-03-08');

    // The installer's start follows the same rule.
    ($this->send)([...$project('2027-03-04', '5'), 'installer' => ['starts_on' => '2027-03-05', 'days' => '4']])->assertSessionHasNoErrors();
    $this->travelTo(LocalTime::parse('2027-03-08', '09:00'));
    ($this->send)([...$project('2027-03-04', '5'), 'installer' => ['starts_on' => '2027-03-04', 'days' => '5']])
        ->assertSessionHasErrors(['installer.starts_on' => 'Choose a day from today on.']);
});

test('a holiday before today still counts in the dates', function () {
    Holiday::create(['holiday_date' => '2027-03-05', 'name' => 'Founding Day']);
    ($this->released)();
    ($this->approved)();
    $this->travelTo(LocalTime::parse('2027-03-08', '08:00'));

    // Thursday, Saturday and Monday.
    $form = $this->actingAs($this->arnel)->get(route('project.projects.show', $this->inquiry))->inertiaProps('order.schedule');
    expect($form['form']['projects'][0]['days'])->toBe('3')
        ->and($form['form']['installer']['days'])->toBe('3')
        ->and(collect($form['holidays'])->pluck('date')->all())->toBe(['2027-03-05']);

    ($this->send)()->assertSessionHasNoErrors();
    expect(Schedule::query()->count())->toBe(1);
});

test('an installer booked elsewhere on the same days blocks the schedule, and the Installation Coordinator is asked for another', function () {
    ($this->released)();
    $other = qualifiedFor($this->paolo, 'Lia Torres');
    $other->installerAssignments()->create([
        'installer_id' => $this->ramon->id, 'assigned_by' => $this->joy->id,
        'starts_on' => '2027-03-05', 'ends_on' => '2027-03-08',
    ]);

    ($this->send)()->assertInertiaFlash('toast.message', "Ramon Cruz is already booked on Mar 5 and 6 for {$other->reference}. Ask for another installer, or move the dates.");
    expect(Schedule::query()->count())->toBe(0);

    $assignment = ($this->assignment)();
    $this->post(route('project.installers.change', ['inquiry' => $this->inquiry, 'assignment' => $assignment]), ['reason' => 'Booked on another site that week.'])
        ->assertSessionHasNoErrors();
    expect(InstallerChangeRequest::query()->open()->count())->toBe(1)
        ->and($this->joy->notifications()->where('type', 'installer.change_requested')->exists())->toBeTrue();

    // Asked once is enough.
    $this->post(route('project.installers.change', ['inquiry' => $this->inquiry, 'assignment' => $assignment]), ['reason' => 'Again.'])
        ->assertInertiaFlash('toast.type', 'error');

    $this->actingAs($this->joy)->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.heading', $this->inquiry->reference)
        ->where('waiting.0.kind', 'Reassign asked')
        ->where('order.change_asked.reason', 'Booked on another site that week.')
        ->where('staff.counts.assignments', 1));

    // Nobody can be replaced while a refund waits, so it is not asked then.
    $waiting = $this->inquiry->refresh()->load(InstallerService::LOAD);
    expect(InstallerService::changeAsked($waiting))->not->toBeNull()
        ->and(InstallerService::changeAsked($waiting->setAttribute('status', InquiryStatus::ForRefund)))->toBeNull();

    app(InstallerService::class)->assign($this->inquiry->refresh(), $this->rico, $this->joy, 'Ramon is booked that week.');
    expect(InstallerChangeRequest::query()->open()->count())->toBe(0);
});

test('the page of an installer shows a Sunday they work, and when their dates were set', function () {
    ($this->released)();
    ($this->send)([
        'projects' => [['id' => $this->project->id, 'starts_on' => '2027-03-04', 'days' => '4', 'extra' => ['2027-03-07']]],
        'installer' => ['starts_on' => '2027-03-04', 'days' => '4'],
    ])->assertSessionHasNoErrors();

    $page = InstallerPresenter::of($this->ramon, '2027-03');
    $bar = $page['schedule']['weeks'][0]['bars'][0];

    // Thursday to Sunday, with no day off in it.
    expect([$bar['start'], $bar['days'], $bar['off']])->toBe([3, 4, []])
        ->and(array_column($page['changes'], 'title'))->toContain("Dates set on {$this->inquiry->reference}")
        ->and(array_column(InstallerPresenter::of($this->rico)['changes'], 'title'))->toBe([]);
});

test('the one installer covers every project installed on site, with the Sundays worked on them', function () {
    $second = $this->inquiry->projects()->create(['position' => 2, 'name' => 'Backsplash', 'service_id' => $this->project->refresh()->service_id]);
    $this->inquiry->refresh()->load(ScheduleService::LOAD);
    $this->inquiry->installerAssignments()->create(['installer_id' => $this->ramon->id, 'assigned_by' => $this->joy->id]);
    $this->inquiry->load(ScheduleService::LOAD);
    $plan = fn (string $starts, string $days): array => ScheduleService::plan($this->inquiry, [
        'delivery_date' => '2027-03-03', 'delivery_time' => '09:00', 'delivery_hours' => '2',
        'projects' => [
            ['id' => $this->project->id, 'starts_on' => '2027-03-04', 'days' => '3', 'extra' => []],
            ['id' => $second->id, 'starts_on' => '2027-03-07', 'days' => '2', 'extra' => ['2027-03-07']],
        ],
        'installer' => ['starts_on' => $starts, 'days' => $days],
    ]);

    // Thursday to Monday, with the Sunday added to the second project.
    expect($plan('2027-03-04', '5'))->errors->toBe([])
        ->and($plan('2027-03-04', '5')['installer']['ends_on']->format('Y-m-d'))->toBe('2027-03-08')
        ->and($plan('2027-03-04', '6')['errors'])->toHaveKey('installer.starts_on')
        ->and($plan('2027-03-03', '2')['errors'])->toHaveKey('installer.starts_on');
});

test('the client answers the latest version, and a change after approval needs a reason', function () {
    ($this->released)();
    ($this->send)();
    $first = Schedule::query()->sole();

    expect(fn () => app(ScheduleService::class)->respond($first, $this->client, ScheduleDecision::AnotherDate))->toThrow(ValidationException::class);
    app(ScheduleService::class)->respond($first, $this->client, ScheduleDecision::AnotherDate, 'We are away that week.');
    expect($this->arnel->notifications()->where('type', 'schedule.another_date')->exists())->toBeTrue();

    // It waits for new dates again.
    $this->actingAs($this->arnel)->get(route('project.projects'))->assertInertia(fn (Assert $page) => $page->where('waiting.0.kind', 'New dates'));

    // The same dates can go again after another date was asked.
    ($this->send)()->assertSessionHasNoErrors();
    $second = Schedule::query()->latest('id')->firstOrFail();
    expect($second->version)->toBe(2);

    app(ScheduleService::class)->respond($second, $this->client, ScheduleDecision::Approved);
    expect($this->inquiry->refresh()->approvedSchedule()?->id)->toBe($second->id)
        ->and(fn () => app(ScheduleService::class)->respond($second->refresh(), $this->client, ScheduleDecision::Approved))->toThrow(Exception::class);

    ($this->send)(['delivery_time' => '14:00'])->assertSessionHasErrors('reason');
    ($this->send)(['delivery_time' => '14:00', 'reason' => 'The truck is free only after lunch.'])->assertSessionHasNoErrors();
    expect(Schedule::query()->count())->toBe(3);
});

test('the client is reminded each day, and everyone the day before the delivery', function () {
    ($this->released)();
    ($this->send)();
    $reminder = app(ScheduleReminder::class);

    expect($reminder->send())->toBe(0);
    $this->travelTo(LocalTime::parse('2027-03-02', '10:00'));
    $reminder->send();
    $reminder->send();
    expect($this->client->notifications()->where('type', 'schedule.reminder')->count())->toBe(1);

    app(ScheduleService::class)->respond(Schedule::query()->sole(), $this->client, ScheduleDecision::Approved);
    $reminder->send();
    expect($this->arnel->notifications()->where('type', 'reminder.schedule')->count())->toBe(1)
        ->and($this->client->notifications()->where('type', 'reminder.schedule')->count())->toBe(1);
});

test('the Records Coordinator records a schedule approved by phone', function () {
    ($this->released)();
    ($this->send)();
    $schedule = Schedule::query()->sole();

    $this->travelTo(LocalTime::parse('2027-03-02', '11:00'));
    $this->actingAs($this->tess)->get(route('records.approvals'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.kind', 'Schedule')
        ->where('open.key', "schedule-{$schedule->id}"));

    $this->post(route('records.approvals.store'), [
        'item' => "schedule-{$schedule->id}",
        'date' => '2027-03-02',
        'time' => '10:30',
        'proof' => UploadedFile::fake()->image('text.jpg'),
        'checks' => ['0', '1'],
    ])->assertSessionHasNoErrors();

    $response = $schedule->refresh()->response;
    expect($response?->decision)->toBe(ScheduleDecision::Approved)
        ->and($response?->recorded_by)->toBe($this->tess->id)
        ->and($response?->proof_file_id)->not->toBeNull();
});

test('work moves on only after approval, Delayed needs a reason and tells the client', function () {
    ($this->released)();
    $status = fn (string $to, ?string $reason = null) => $this->actingAs($this->arnel)->post(route('project.projects.status', $this->inquiry), ['status' => $to, 'reason' => $reason]);

    $status('production')->assertInertiaFlash('toast.message', 'Work starts once the client approves the schedule.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    ($this->approved)();
    $status('production')->assertSessionHasNoErrors();
    $status('delayed')->assertSessionHasErrors(['reason' => 'Say why a target date will be missed.']);
    $status('delayed', 'The slab cracked in cutting.')->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Delayed)
        ->and($this->client->notifications()->where('type', 'inquiry.delayed')->exists())->toBeTrue()
        ->and($this->rafael->notifications()->where('type', 'inquiry.delayed')->exists())->toBeTrue();

    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('project/projects')
        ->where('waiting.0.kind', 'Delayed')
        ->where('order.line', 'For Carlo Domingo · delayed since Mar 1')
        ->where('order.note', ['title' => 'Why it is delayed', 'text' => 'The slab cracked in cutting.'])
        ->where('order.note.text', 'The slab cracked in cutting.')
        ->where('order.progress.back_to', 'production'));
});

test('a project finishes only with photos, and the inquiry completes once all are finished', function () {
    ($this->released)();
    ($this->approved)();
    $finish = fn (array $photos) => $this->actingAs($this->arnel)->post(route('project.projects.finish', ['inquiry' => $this->inquiry, 'project' => $this->project]), ['photos' => $photos]);

    $this->post(route('project.projects.complete', $this->inquiry))->assertInertiaFlash('toast.type', 'error');
    $finish([])->assertInertiaFlash('toast.type', 'error');
    $finish([UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')])->assertSessionHasErrors('photos.0');

    $this->post(route('project.projects.start', ['inquiry' => $this->inquiry, 'project' => $this->project]))->assertSessionHasNoErrors();
    $finish([UploadedFile::fake()->image('counter.jpg')])->assertSessionHasNoErrors();

    $this->project->refresh();
    expect($this->project->started_at)->not->toBeNull()
        ->and($this->project->finished_at)->not->toBeNull()
        ->and($this->project->photos()->count())->toBe(1)
        ->and($this->project->files()->count())->toBe(0);

    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.progress.projects.0.state.label', 'Finished')
        ->where('order.progress.projects.0.photos', fn ($photos) => count($photos) === 1)
        ->where('order.progress.can_complete', true));

    $this->post(route('project.projects.complete', $this->inquiry))->assertSessionHasNoErrors();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Completed);

    // It leaves the lists and still opens by its link.
    $this->get(route('project.projects.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('waiting', [])
        ->where('with_client', [])
        ->where('order.stage', 'closed')
        ->where('order.badge.label', 'Completed')
        ->where('order.line', 'For Carlo Domingo · completed Mar 1'));
});

test('approved dates show on the calendar', function () {
    ($this->released)();
    ($this->approved)();

    $visits = collect($this->actingAs($this->arnel)->get(route('staff.calendar', ['day' => '2027-03-03']))->assertOk()->inertiaProps('calendar.visits'));

    expect($visits->where('kind', 'delivery')->pluck('day')->all())->toBe(['2027-03-03'])
        ->and($visits->where('kind', 'project')->pluck('day')->all())->toBe(['2027-03-04', '2027-03-05', '2027-03-06']);
});

test('a cancelled inquiry closes its open requests and is no longer scheduled', function () {
    ($this->released)();
    app(ScheduleService::class)->requestChange(($this->assignment)(), $this->arnel, 'Too far away.');

    app(InquiryService::class)->changeStatus($this->inquiry->refresh(), InquiryStatus::Cancelled, $this->rafael, 'The client moved.');

    expect(InstallerChangeRequest::query()->open()->count())->toBe(0)
        ->and(ScheduleService::locked($this->inquiry->refresh()))->not->toBeNull();
});

test('the demo data fills every Project Coordinator page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(ProjectDemoSeeder::class);
    clearStockPhotos();
    $arnel = User::query()->where('email', 'project@example.com')->sole();

    $this->actingAs($arnel)->get(route('project.projects'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('waiting', fn ($rows) => collect($rows)->pluck('kind')->intersect(['Schedule', 'Ongoing', 'Delayed'])->unique()->count() === 3)
        ->where('with_client.0.kind', 'Dates sent'));

    foreach (Inquiry::query()->whereHas('schedules')->get() as $inquiry) {
        $this->get(route('project.projects.show', $inquiry))->assertOk();
    }
});

test('the reports count projects finished on time or late, and the inquiries completed', function (string $day, int $onTime, int $late) {
    ($this->released)();
    ($this->approved)();
    $this->travelTo(LocalTime::parse($day, '15:00'));
    $this->actingAs($this->arnel)->post(route('project.projects.start', ['inquiry' => $this->inquiry, 'project' => $this->project]))->assertSessionHasNoErrors();
    $this->post(route('project.projects.finish', ['inquiry' => $this->inquiry, 'project' => $this->project]), ['photos' => [UploadedFile::fake()->image('counter.jpg')]])->assertSessionHasNoErrors();
    $this->post(route('project.projects.complete', $this->inquiry))->assertSessionHasNoErrors();

    $this->actingAs($this->rafael)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('projects.finished', 1)
        ->where('projects.on_time', $onTime)
        ->where('projects.late', $late)
        ->where('projects.percent', $onTime * 100)
        ->where('projects.completed', 1)
        ->where('projects.delayed', 0)
        ->where('projects.rows', []));
})->with([
    'on the target date' => ['2027-03-06', 1, 0],
    'after it' => ['2027-03-09', 0, 1],
]);

test('the reports list the inquiries delayed now, with the reason', function () {
    ($this->released)();
    ($this->approved)();
    $this->actingAs($this->arnel)->post(route('project.projects.status', $this->inquiry), ['status' => 'production'])->assertSessionHasNoErrors();
    $this->post(route('project.projects.status', $this->inquiry), ['status' => 'delayed', 'reason' => 'The slab cracked in cutting.'])->assertSessionHasNoErrors();
    $this->travel(2)->days();

    $this->actingAs($this->rafael)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('projects.delayed', 1)
        ->where('projects.rows.0.reference', $this->inquiry->reference)
        ->where('projects.rows.0.reason', 'The slab cracked in cutting.')
        ->where('projects.rows.0.since', 'Mar 1')
        ->where('projects.rows.0.days', '2 days')
        ->where('projects.rows.0.url', route('owner.inquiries.show', $this->inquiry, absolute: false)));
});

test('the calendar shows a day, a week or a month, with each installer’s days as one bar', function () {
    ($this->released)();
    ($this->approved)();
    $calendar = fn (array $query) => $this->actingAs($this->joy)->get(route('staff.calendar', $query))->assertOk()->inertiaProps('calendar');

    $month = $calendar(['day' => '2027-03-17', 'view' => 'month']);
    $installer = collect($month['visits'])->where('kind', 'installer');

    expect($month['title'])->toBe('March 2027')
        ->and($month['days'][0]['date'])->toBe('2027-03-01')
        ->and(count($month['days']))->toBe(35)
        ->and($month['previous'])->toBe('2027-02-01')
        ->and($month['next'])->toBe('2027-04-01')
        ->and($installer->pluck('day')->all())->toBe(['2027-03-04', '2027-03-05', '2027-03-06'])
        ->and($installer->pluck('bar')->unique()->all())->toBe(['installer-'.($this->assignment)()->id])
        ->and($installer->first()['client'])->toBe('Ramon Cruz')
        ->and($installer->first()['time'])->toBe('Installer');

    $day = $calendar(['day' => '2027-03-05', 'view' => 'day']);
    expect($day['title'])->toBe('Friday, March 5, 2027')
        ->and(collect($day['days'])->pluck('date')->all())->toBe(['2027-03-05'])
        ->and(collect($day['visits'])->pluck('day')->unique()->all())->toBe(['2027-03-05'])
        ->and(collect($day['visits'])->pluck('kind')->sort()->values()->all())->toBe(['installer', 'project']);

    expect($calendar(['day' => '2027-03-05', 'view' => 'year'])['view'])->toBe('week');
});

test('the calendar carries no filters', function (Role $role, string $page) {
    $this->actingAs($role === Role::Sales ? $this->paolo : $this->arnel)->get(route($page))->assertInertia(fn (Assert $page) => $page
        ->has('calendar.days', 7)
        ->missing('calendar.filters')
        ->missing('calendar.chosen'));
})->with([[Role::ProjectCoordinator, 'staff.calendar'], [Role::Sales, 'sales.visits']]);
