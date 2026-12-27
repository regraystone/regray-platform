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
        app(StockService::class)->addQuantity($adhesive, $this->mario, ['quantity' => '20', 'location' => 'Shelf S-01']);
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
        ->and($notice->data['url'])->toBe(route('project.schedule', $this->inquiry, absolute: false));

    $this->get(route('project.projects'))->assertInertia(fn (Assert $page) => $page
        ->component('project/projects')
        ->where('projects.0.reference', $this->inquiry->reference)
        ->where('projects.0.action', 'Schedule')
        ->where('projects.0.finished', 0)
        ->where('projects.0.projects', 1)
        ->where('staff.counts.projects', 1));

    $this->get(route('project.schedule', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('project/schedule')
        ->where('schedule.locked', null)
        ->where('schedule.versions', [])
        ->where('schedule.installer.name', 'Ramon Cruz')
        ->where('schedule.site.map', fn (?string $map) => str_starts_with((string) $map, 'https://www.google.com/maps/search/')));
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
        ->and($this->client->notifications()->where('type', 'schedule.changed')->count())->toBe(1);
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
    $this->actingAs($this->arnel)->get(route('project.projects'))->assertInertia(fn (Assert $page) => $page->where('projects.0.action', 'Schedule'));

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
        ->component('project/project')
        ->where('project.reason', 'The slab cracked in cutting.')
        ->where('project.back_to', 'production'));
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
        ->where('project.projects.0.state.label', 'Finished')
        ->where('project.projects.0.photos', fn ($photos) => count($photos) === 1)
        ->where('project.can_complete', true));

    $this->post(route('project.projects.complete', $this->inquiry))->assertSessionHasNoErrors();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Completed);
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
    $arnel = User::query()->where('email', 'project@example.com')->sole();

    $this->actingAs($arnel)->get(route('project.projects'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('projects', fn ($rows) => collect($rows)->pluck('action')->unique()->sort()->values()->all() === ['Open', 'Schedule']));

    foreach (Inquiry::query()->whereHas('schedules')->get() as $inquiry) {
        $this->get(route('project.schedule', $inquiry))->assertOk();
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

test('the calendar filters by installer, coordinator and status, and only staff who see the work get the first two', function () {
    ($this->released)();
    ($this->approved)();
    $kinds = fn (User $user, array $query) => collect($this->actingAs($user)->get(route('staff.calendar', ['day' => '2027-03-03', ...$query]))->assertOk()->inertiaProps('calendar.visits'))
        ->pluck('kind')->unique()->sort()->values()->all();

    expect($kinds($this->joy, ['installer' => $this->ramon->id]))->toBe(['installer', 'project'])
        ->and($kinds($this->joy, ['installer' => $this->rico->id]))->toBe([])
        ->and($kinds($this->joy, ['coordinator' => $this->arnel->id]))->toBe(['delivery', 'installer', 'project'])
        ->and($kinds($this->joy, ['status' => InquiryStatus::NotStarted->value]))->toBe(['delivery', 'installer', 'project'])
        ->and($kinds($this->joy, ['status' => InquiryStatus::Delayed->value]))->toBe([])
        // A choice that is not offered is left out.
        ->and($kinds($this->paolo, ['installer' => $this->rico->id]))->toBe(['delivery', 'installer', 'project']);

    $this->actingAs($this->paolo)->get(route('staff.calendar'))->assertInertia(fn (Assert $page) => $page
        ->where('calendar.filters.installers', [])
        ->where('calendar.filters.coordinators', [])
        ->where('calendar.filters.statuses', fn ($statuses) => count($statuses) > 0));
    $this->actingAs($this->joy)->get(route('staff.calendar', ['installer' => $this->ramon->id]))->assertInertia(fn (Assert $page) => $page
        ->where('calendar.chosen.installer', (string) $this->ramon->id)
        ->where('calendar.filters.coordinators', [['value' => (string) $this->arnel->id, 'label' => 'Arnel Castro']]));
});
