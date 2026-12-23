<?php

use App\Enums\Fulfillment;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Http\Presenters\InstallationPresenter;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\Service;
use App\Models\User;
use App\Services\InquiryService;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\OrderVerificationService;
use App\Services\QuotationService;
use App\Services\WaitingWorkReminder;
use Database\Seeders\InstallationDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->carla = staff(Role::Accounting, 'Carla Mendoza');
    $this->tess = staff(Role::RecordsCoordinator, 'Tess Aquino');
    $this->dennis = staff(Role::OperationsCoordinator, 'Dennis Ocampo');
    $this->joy = staff(Role::InstallationCoordinator, 'Joy Ramirez');
    $this->inquiry = withAddress(qualifiedFor($this->paolo, 'Carlo Domingo'));
    $this->inquiry->update(['target_date' => now()->addDays(30)->toDateString()]);
    $this->project = $this->inquiry->projects->first();
    $this->project->update(['service_id' => Service::query()->where('fulfillment', Fulfillment::Installed)->value('id')]);

    $this->ramon = Installer::create(['name' => 'Ramon Cruz', 'phone' => '09175550181']);
    $this->rico = Installer::create(['name' => 'Rico Manalo', 'phone' => '09175550185']);
    $this->allan = Installer::create(['name' => 'Allan Torres', 'phone' => '09175550186']);
    $this->adhesive = Product::create(['type' => ProductType::Supply, 'name' => 'Stone adhesive, 20 kg bag', 'slug' => 'stone-adhesive']);

    // Paid, checked, and its job order out.
    $this->ready = function (): void {
        acceptedFor($this->inquiry, $this->paolo);
        paidBy($this->inquiry, $this->carla);
        app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, null);
        app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
        $this->inquiry->refresh();
    };
    $this->assigned = fn (Installer $installer): InstallerAssignment => InstallerAssignment::query()->current()->where('installer_id', $installer->id)->sole();
});

$pages = ['installation.assignments', 'installation.installers', 'installation.inquiries'];

test('only the Installation Coordinator opens their pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman, Role::Owner, Role::Accounting, Role::RecordsCoordinator, Role::OperationsCoordinator] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs($this->joy)->get(route($page))->assertOk();
})->with($pages);

test('the Installation Coordinator starts at the assignments and can do what the documentation lists', function () {
    $this->actingAs($this->joy)->get(route('dashboard'))->assertRedirect(route('installation.assignments'));
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $this->joy->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::InstallersManage, Permission::InstallersAssign, Permission::MaterialsRequest,
        Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
});

test('a job order that goes out reaches the Installation Coordinator', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, null);
    $this->actingAs($this->joy)->get(route('installation.assignments.show', $this->inquiry))->assertForbidden();

    app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
    $number = $this->inquiry->refresh()->jobOrder->number;
    $notice = $this->joy->notifications()->sole();

    expect($this->inquiry->status)->toBe(InquiryStatus::AssigningInstallers)
        ->and($notice->data['title'])->toBe("{$this->inquiry->reference} is ready for its installers")
        ->and($notice->data['body'])->toStartWith("Job order {$number} for Carlo Domingo")
        ->and($notice->data['url'])->toBe(route('installation.assignments.show', $this->inquiry, absolute: false));

    $this->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->component('installation/assignments')
        ->where('tabs.0.count', 1)
        ->where('assignments.0.reference', $this->inquiry->reference)
        ->where('assignments.0.state.label', 'Not started')
        ->where('assignments.0.action', 'Assign')
        ->where('staff.counts.assignments', 1));

    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('installation/assign')
        ->where('order.job_order.number', $number)
        ->where('order.projects.0.name', 'Staircase')
        ->where('order.projects.0.installers', [])
        ->where('order.listed', false)
        ->where('order.locked', null)
        ->where('order.blocker', 'Assign installers to Staircase first.')
        ->where('installers', fn ($rows) => collect($rows)->pluck('free.label')->unique()->all() === ['Free']));
});

test('an order with nothing installed skips the Installation Coordinator', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, null);
    $this->project->update(['service_id' => Service::query()->where('fulfillment', '!=', Fulfillment::Installed)->value('id')]);

    app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and($this->joy->notifications()->count())->toBe(0);
    $this->actingAs($this->joy)->get(route('installation.assignments.show', $this->inquiry))->assertForbidden();
});

test('installers are picked with a lead, and the materials list goes to Supply Operations once checked', function () {
    ($this->ready)();
    $this->actingAs($this->joy);

    $this->post(route('installation.assignments.assign', $this->inquiry), ['project_id' => $this->project->id, 'installer_id' => $this->ramon->id])->assertRedirect();
    $this->post(route('installation.assignments.assign', $this->inquiry), ['project_id' => $this->project->id, 'installer_id' => $this->rico->id]);
    $this->post(route('installation.assignments.assign', $this->inquiry), ['project_id' => $this->project->id, 'installer_id' => $this->allan->id, 'lead' => true]);
    // The same one twice is refused.
    $this->post(route('installation.assignments.assign', $this->inquiry), ['project_id' => $this->project->id, 'installer_id' => $this->ramon->id])
        ->assertInertiaFlash('toast.message', 'Ramon Cruz is already on Staircase.');

    expect(InstallerAssignment::query()->current()->where('is_lead', true)->sole()->installer_id)->toBe($this->allan->id);

    $this->post(route('installation.assignments.lead', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->ramon)]));
    expect(($this->assigned)($this->ramon)->is_lead)->toBeTrue()
        ->and(($this->assigned)($this->allan)->is_lead)->toBeFalse();

    // Before the list goes out, a pick simply comes off, and the lead passes on.
    $this->post(route('installation.assignments.remove', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->ramon)]));
    expect(InstallerAssignment::query()->where('installer_id', $this->ramon->id)->exists())->toBeFalse()
        ->and(InstallerAssignment::query()->current()->where('is_lead', true)->count())->toBe(1);

    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '6']);
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '2']);
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '0'])
        ->assertSessionHasErrors(['quantity' => 'Say how many.']);
    $this->delete(route('installation.supplies.destroy', ['inquiry' => $this->inquiry, 'supply' => ProjectSupply::query()->where('quantity', 2)->sole()]));
    expect(ProjectSupply::query()->sole()->quantity)->toBe('6.00');

    $this->get(route('installation.materials', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('installation/materials')
        ->where('order.projects.0.supplies.0.name', 'Stone adhesive, 20 kg bag')
        ->where('order.projects.0.supplies.0.quantity', '6')
        ->where('order.blocker', null)
        ->where('supplies.0.label', 'Stone adhesive, 20 kg bag'));

    // The installers have to check the job order first.
    $this->post(route('installation.materials.submit', $this->inquiry), ['checked' => []])
        ->assertInertiaFlash('toast.message', 'The installers have to check the stone and furniture for Staircase.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AssigningInstallers);

    $this->post(route('installation.materials.submit', $this->inquiry), ['checked' => [$this->project->id]])
        ->assertRedirect(route('installation.assignments'));

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and(AuditLog::query()->where('event', 'materials.submitted')->sole()->reason)->toBe('The installers checked the stone and furniture on the job order.')
        ->and(AuditLog::query()->where('event', 'like', 'installer.%')->pluck('event')->all())
        ->toBe(['installer.assigned', 'installer.assigned', 'installer.assigned', 'installer.lead', 'installer.removed']);

    $this->get(route('installation.assignments', ['tab' => 'listed']))->assertInertia(fn (Assert $page) => $page
        ->where('assignments.0.state.label', 'List submitted')
        ->where('staff.counts.assignments', 0));

    // The Owner reads it in the inquiry's history.
    $owner = staff(Role::Owner, 'Rafael Lim');
    $this->actingAs($owner)->get(route('owner.inquiries.show', [$this->inquiry, 'tab' => 'activity']))->assertOk();
});

test('after the list goes out, installers change only with a reason and stay on record', function () {
    ($this->ready)();
    $service = app(InstallerService::class);
    $service->assign($this->inquiry, $this->project, $this->ramon, $this->joy);
    $service->assign($this->inquiry, $this->project, $this->rico, $this->joy);
    $service->submit($this->inquiry, $this->joy, [$this->project->id]);
    $this->actingAs($this->joy);

    $this->post(route('installation.assignments.remove', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->rico)]))
        ->assertSessionHasErrors(['reason' => 'Say why they come off the project.']);
    $this->post(route('installation.assignments.remove', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->rico)]), ['reason' => 'Needed at another site.']);

    $rico = InstallerAssignment::query()->where('installer_id', $this->rico->id)->sole();
    expect($rico->removed_at)->not->toBeNull()->and($rico->removal_reason)->toBe('Needed at another site.');

    // The last one is replaced, not taken off.
    $this->post(route('installation.assignments.remove', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->ramon)]), ['reason' => 'Sick.'])
        ->assertInertiaFlash('toast.message', 'Ramon Cruz is the only installer on Staircase. Replace them instead.');
    $this->post(route('installation.assignments.replace', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->ramon)]), ['installer_id' => $this->allan->id])
        ->assertSessionHasErrors(['reason' => 'Say why they are replaced.']);
    $this->post(route('installation.assignments.replace', ['inquiry' => $this->inquiry, 'assignment' => ($this->assigned)($this->ramon)]), ['installer_id' => $this->allan->id, 'reason' => 'Sick this week.']);

    expect(($this->assigned)($this->allan)->is_lead)->toBeTrue()
        ->and(InstallerAssignment::query()->current()->count())->toBe(1)
        ->and(InstallerAssignment::query()->count())->toBe(3)
        ->and(AuditLog::query()->where('event', 'installer.reassigned')->sole()->reason)->toBe('Sick this week.');

    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.listed', true)
        ->where('order.projects.0.installers.0.name', 'Allan Torres')
        ->where('order.projects.0.past', fn ($past) => collect($past)->pluck('reason')->sort()->values()->all() === ['Needed at another site.', 'Sick this week.']));

    // Supplies can still be added, but no longer taken off, and the status stays.
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '3']);
    $this->delete(route('installation.supplies.destroy', ['inquiry' => $this->inquiry, 'supply' => ProjectSupply::query()->sole()]))
        ->assertInertiaFlash('toast.message', 'The list is with Supply Operations, so its supplies stay. Message them if one is not needed.');

    expect(ProjectSupply::query()->count())->toBe(1)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);
});

test('the list waits while the job order is updated or a revision is decided', function () {
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->project, $this->ramon, $this->joy);
    $quotations = app(QuotationService::class);
    $revision = $quotations->open($this->inquiry, $this->paolo, 'A measurement was wrong.');
    $quotations->save($revision, $this->paolo, pricingOf($this->inquiry, ['items' => lineAt($this->inquiry, '20000')]));
    $this->inquiry->refresh()->load(InstallerService::LOAD);

    expect(InstallerService::blocker($this->inquiry, [$this->project->id]))->toBe("Revision {$revision->name()} is being decided. Submit the list once the client approves it.");

    $this->actingAs($this->joy)->post(route('installation.materials.submit', $this->inquiry), ['checked' => [$this->project->id]]);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AssigningInstallers);
});

test('the installer list: adding, editing, and stopping one who has no open work', function () {
    ($this->ready)();
    $this->actingAs($this->joy);

    $this->post(route('installation.installers.store'), ['name' => '', 'phone' => '123'])
        ->assertSessionHasErrors(['name' => 'Enter their full name.', 'phone' => 'Enter a Philippine phone number, such as 0917 555 0142.']);
    $this->post(route('installation.installers.store'), ['name' => 'Jun Dela Peña', 'phone' => '0917-555-0182'])->assertRedirect();

    $jun = Installer::query()->where('name', 'Jun Dela Peña')->sole();
    expect($jun->phone)->toBe('09175550182')
        ->and(AuditLog::query()->where('event', 'installer.added')->sole()->subject_id)->toBe($jun->id);

    app(InstallerService::class)->assign($this->inquiry, $this->project, $jun, $this->joy);
    $this->get(route('installation.installers'))->assertInertia(fn (Assert $page) => $page
        ->component('installation/installers')
        ->where('tabs.0.count', 4)
        ->where('installers', fn ($rows) => collect($rows)->firstWhere('name', 'Jun Dela Peña')['bookings'][0]['project'] === 'Staircase'
            && collect($rows)->firstWhere('name', 'Ramon Cruz')['next_free'] === 'Free now'));

    // One who is booked cannot be stopped.
    $this->patch(route('installation.installers.update', $jun), ['name' => 'Jun Dela Peña', 'phone' => '09175550182', 'active' => false])
        ->assertInertiaFlash('toast.message', 'Jun Dela Peña is still on open work. Give that work to someone else first.');
    expect($jun->refresh()->is_active)->toBeTrue();

    $this->patch(route('installation.installers.update', $this->allan), ['name' => 'Allan Torres', 'phone' => '09175550186', 'active' => false]);
    expect($this->allan->refresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('event', 'installer.updated')->sole()->values->pluck('field')->all())->toBe(['is_active']);

    // And cannot be assigned any more.
    $this->post(route('installation.assignments.assign', $this->inquiry), ['project_id' => $this->project->id, 'installer_id' => $this->allan->id])
        ->assertInertiaFlash('toast.message', 'Allan Torres no longer works with Regray.');

    // Another order shows Jun as busy around a target date near this one.
    $other = withAddress(qualifiedFor($this->paolo, 'Mia Reyes'));
    $other->update(['target_date' => now()->addDays(33)->toDateString()]);
    $other->load(InstallerService::LOAD);
    $jun = collect(InstallationPresenter::choices($other))->firstWhere('name', 'Jun Dela Peña');
    expect($jun['free']['tone'])->toBe('amber')
        ->and($jun['bookings'][0]['reference'])->toBe($this->inquiry->reference);
});

test('a cancelled inquiry frees its installers', function () {
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->project, $this->ramon, $this->joy);

    app(InquiryService::class)->changeStatus($this->inquiry->refresh(), InquiryStatus::Cancelled, $this->paolo, 'The client changed their mind.');

    $assignment = InstallerAssignment::query()->sole();
    expect($assignment->removed_at)->not->toBeNull()
        ->and($assignment->removal_reason)->toBe('The inquiry was cancelled.')
        ->and(InstallerAssignment::query()->booked()->count())->toBe(0);

    $this->actingAs($this->joy)->post(route('installation.assignments.assign', $this->inquiry), ['project_id' => $this->project->id, 'installer_id' => $this->rico->id])
        ->assertInertiaFlash('toast.message', "{$this->inquiry->reference} is at Cancelled, so its installers and materials cannot change now.");
});

test('the Installation Coordinator is reminded once about an order waiting a day for installers', function () {
    ($this->ready)();
    $reminder = app(WaitingWorkReminder::class);
    $this->joy->notifications()->delete();

    $reminder->send();
    expect($this->joy->notifications()->count())->toBe(0);

    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();

    $notice = $this->joy->notifications()->sole();
    expect($notice->type)->toBe('reminder.installers')
        ->and($notice->data['title'])->toBe("{$this->inquiry->reference} still waits for its installers");
});

test('the inquiry page and list show the installers, and nothing before the job order', function () {
    $this->actingAs($this->joy)->get(route('installation.inquiries.show', $this->inquiry))->assertForbidden();
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->project, $this->ramon, $this->joy);

    $this->get(route('installation.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->component('installation/inquiries')
        ->where('inquiries.0.reference', $this->inquiry->reference));

    $this->get(route('installation.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('installation/inquiry')
        ->where('inquiry.group_chat_id', null)
        ->where('installation.projects.0.installers.0.name', 'Ramon Cruz')
        ->where('installation.projects.0.installers.0.lead', true)
        ->where('installation.listed', false));
});

test('the demo data fills every Installation Coordinator page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(InstallationDemoSeeder::class);
    $joy = User::query()->where('email', 'installation@example.com')->sole();

    $this->actingAs($joy)->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->where('tabs.0.count', 3)
        ->where('assignments', fn ($rows) => collect($rows)->pluck('state.label')->contains('Not started')
            && collect($rows)->pluck('state.label')->contains('1 of 2 projects')));

    // Every installed order past its installers has them.
    $past = Inquiry::query()->whereIn('status', [InquiryStatus::PreparingMaterials, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::Sourcing])
        ->whereHas('jobOrder')->with('projects.service', 'projects.assignments')->get()
        ->flatMap(fn (Inquiry $inquiry) => InstallerService::projects($inquiry))
        ->filter(fn (InquiryProject $project): bool => $project->assignments->isEmpty());
    expect($past)->toHaveCount(0);

    foreach (['installation.installers', 'installation.inquiries'] as $page) {
        $this->get(route($page))->assertOk();
    }

    $noel = Inquiry::query()->whereHas('client', fn ($client) => $client->where('full_name', 'Noel Garcia'))->sole();
    $this->get(route('installation.assignments.show', $noel))->assertOk();
    $this->get(route('installation.materials', $noel))->assertOk();

    // A second time adds nothing.
    $count = InstallerAssignment::query()->count();
    $this->seed(InstallationDemoSeeder::class);
    expect(InstallerAssignment::query()->count())->toBe($count)
        ->and(Installer::query()->count())->toBe(8);
});
