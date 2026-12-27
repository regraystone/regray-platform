<?php

use App\Enums\Fulfillment;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Enums\RefundDecision;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Http\Presenters\InstallationPresenter;
use App\Http\Presenters\InstallerPresenter;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\Service;
use App\Models\User;
use App\Services\InquiryService;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\OrderVerificationService;
use App\Services\QuotationService;
use App\Services\RefundService;
use App\Services\StockService;
use App\Services\WaitingWorkReminder;
use Database\Seeders\InstallationDemoSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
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
    $this->adhesive = Product::create(['type' => ProductType::Supply, 'name' => 'Stone adhesive, 20 kg bag', 'slug' => 'stone-adhesive'])->refresh();

    // Paid, checked, and its job order out.
    $this->ready = function (): void {
        acceptedFor($this->inquiry, $this->paolo);
        paidBy($this->inquiry, $this->carla);
        app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, null);
        app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO.pdf', 40, 'application/pdf'), true);
        $this->inquiry->refresh();
    };
    // Its materials list went out with this installer.
    $this->submitted = function (Installer $installer): void {
        $service = app(InstallerService::class);
        $service->assign($this->inquiry, $installer, $this->joy);
        $service->addSupply($this->inquiry, $this->project, $this->adhesive, '6', $this->joy);
        $service->check($this->inquiry, $this->project, true, $this->joy);
        $service->submit($this->inquiry, $this->joy);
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
        ->and($notice->data['title'])->toBe("{$this->inquiry->reference} is ready for its installer")
        ->and($notice->data['body'])->toStartWith("Job order {$number} for Carlo Domingo")
        ->and($notice->data['url'])->toBe(route('installation.assignments.show', $this->inquiry, absolute: false));

    // The list opens on the order that has waited longest.
    $this->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->component('installation/assignments')
        ->has('waiting', 1)
        ->where('waiting.0.heading', $this->inquiry->reference)
        ->where('waiting.0.kind', 'New')
        ->where('order.job_order.number', $number)
        ->where('order.projects.0.name', 'Staircase')
        ->where('order.installer', null)
        ->where('order.chat_id', null)
        ->where('order.listed', null)
        ->where('order.locked', null)
        ->where('order.blocker', 'Assign the installer first.')
        ->where('installers', fn ($rows) => collect($rows)->pluck('free.label')->unique()->all() === ['Free'])
        ->where('staff.counts.assignments', 1));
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

test('one installer does the inquiry, and can be changed until the materials are released', function () {
    ($this->ready)();
    $this->actingAs($this->joy);

    $this->post(route('installation.assignments.assign', $this->inquiry))->assertSessionHasErrors(['installer_id' => 'Choose an installer.']);
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->ramon->id])->assertRedirect();
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->ramon->id])
        ->assertInertiaFlash('toast.message', "Ramon Cruz is already on {$this->inquiry->reference}.");
    $this->post(route('installation.assignments.check', $this->inquiry), ['project_id' => $this->project->id, 'checked' => true]);
    expect($this->project->refresh()->checked_assignment_id)->toBe(($this->assigned)($this->ramon)->id);

    // Another one takes the place, and has to check the stone and furniture again.
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->rico->id]);

    expect(InstallerAssignment::query()->sole()->installer_id)->toBe($this->rico->id)
        ->and($this->project->refresh()->checked_assignment_id)->toBeNull()
        ->and(AuditLog::query()->where('event', 'like', 'installer.%')->orderBy('id')->pluck('event')->all())
        ->toBe(['installer.assigned', 'installer.checked', 'installer.reassigned']);
});

test('the database keeps one current installer per inquiry', function () {
    $values = ['inquiry_id' => $this->inquiry->id, 'assigned_by' => $this->joy->id];
    InstallerAssignment::create([...$values, 'installer_id' => $this->ramon->id, 'removed_at' => now()]);
    InstallerAssignment::create([...$values, 'installer_id' => $this->ramon->id]);

    expect(fn () => InstallerAssignment::create([...$values, 'installer_id' => $this->rico->id]))->toThrow(UniqueConstraintViolationException::class);
});

test('the materials can be added later, and the order waits until they are', function () {
    ($this->ready)();
    $this->actingAs($this->joy);
    $submit = fn () => $this->post(route('installation.materials.submit', $this->inquiry));
    $check = fn (bool $isChecked) => $this->post(route('installation.assignments.check', $this->inquiry), ['project_id' => $this->project->id, 'checked' => $isChecked]);
    $missing = 'Add the materials needed first. Until then, this order does not go to Supply Operations.';

    $check(true)->assertInertiaFlash('toast.message', 'Assign the installer first.');
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);
    $check(true);

    $this->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.kind', 'Materials needed')
        ->where('order.blocker', $missing));
    $submit()->assertInertiaFlash('toast.message', $missing);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AssigningInstallers);

    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '6']);
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '2']);
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '0'])
        ->assertSessionHasErrors(['quantity' => 'Say how many.']);
    $this->delete(route('installation.supplies.destroy', ['inquiry' => $this->inquiry, 'supply' => ProjectSupply::query()->where('quantity', 2)->sole()]));

    // The installer has to check the job order too.
    $check(false);
    $submit()->assertInertiaFlash('toast.message', 'Tick the installer’s check on Staircase first.');
    $check(true);

    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.state.label', 'Materials started')
        ->where('order.projects.0.checked', true)
        ->where('order.projects.0.supplies.0.name', 'Stone adhesive, 20 kg bag')
        ->where('order.projects.0.supplies.0.quantity', '6')
        ->where('order.blocker', null)
        ->where('materials.0.label', 'Stone adhesive, 20 kg bag'));

    $submit()->assertRedirect(route('installation.assignments'));

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and(AuditLog::query()->where('event', 'materials.submitted')->sole()->reason)->toBe('The installer checked the stone and furniture on the job order.');

    $this->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)
        ->where('order', null)
        ->where('staff.counts.assignments', 0));

    // The Owner reads it in the inquiry's history.
    $owner = staff(Role::Owner, 'Rafael Lim');
    $this->actingAs($owner)->get(route('owner.inquiries.show', [$this->inquiry, 'tab' => 'activity']))->assertOk();
});

test('until the materials are released, the installer and the materials change without a reason', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    ($this->assigned)($this->ramon)->update(['starts_on' => '2027-02-01', 'ends_on' => '2027-02-04']);
    $this->actingAs($this->joy);
    $supply = ProjectSupply::query()->sole();
    $grout = Product::create(['type' => ProductType::Supply, 'name' => 'Grout, 5 kg bag', 'slug' => 'grout'])->refresh();

    $this->patch(route('installation.supplies.update', ['inquiry' => $this->inquiry, 'supply' => $supply]), ['product_id' => $grout->id, 'quantity' => '0'])
        ->assertSessionHasErrors(['quantity' => 'Say how many.']);
    $this->patch(route('installation.supplies.update', ['inquiry' => $this->inquiry, 'supply' => $supply]), ['product_id' => $grout->id, 'quantity' => '4']);
    expect($supply->refresh()->product_id)->toBe($grout->id)
        ->and((float) $supply->quantity)->toBe(4.0)
        ->and(AuditLog::query()->where('event', 'supply.changed')->count())->toBe(1);

    // Supply Operations never has an empty list.
    $this->delete(route('installation.supplies.destroy', ['inquiry' => $this->inquiry, 'supply' => $supply]))
        ->assertInertiaFlash('toast.message', 'The materials list is submitted, so it needs at least one material. Change this one, or add another first.');
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '3']);
    $this->delete(route('installation.supplies.destroy', ['inquiry' => $this->inquiry, 'supply' => $supply]));
    expect(ProjectSupply::query()->sole()->product_id)->toBe($this->adhesive->id);

    // The new installer takes over the dates, and checks the projects again.
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->rico->id])->assertSessionHasNoErrors();
    $rico = InstallerAssignment::query()->sole();
    expect($rico->installer_id)->toBe($this->rico->id)
        ->and($rico->starts_on?->toDateString())->toBe('2027-02-01')
        ->and($rico->ends_on?->toDateString())->toBe('2027-02-04');
    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.state.label', 'Check again')
        ->where('order.released', false)
        ->where('order.projects.0.checked', false));

    $this->post(route('installation.assignments.check', $this->inquiry), ['project_id' => $this->project->id, 'checked' => true]);
    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.state.label', 'List submitted')
        ->where('order.projects.0.checked_by', 'Rico Manalo'));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);
});

test('after the materials are released, the installer is replaced only with a reason and stays on record', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    ($this->assigned)($this->ramon)->update(['starts_on' => '2027-02-01', 'ends_on' => '2027-02-04']);
    app(InquiryService::class)->changeStatus($this->inquiry, InquiryStatus::NotStarted, null);
    $this->actingAs($this->joy);

    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->allan->id])
        ->assertSessionHasErrors(['reason' => 'Say why they are replaced.']);
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->allan->id, 'reason' => 'Sick this week.']);

    $ramon = InstallerAssignment::query()->where('installer_id', $this->ramon->id)->sole();
    expect(InstallerAssignment::query()->current()->sole()->installer_id)->toBe($this->allan->id)
        ->and($ramon->removed_at)->not->toBeNull()
        ->and($ramon->removal_reason)->toBe('Sick this week.')
        ->and(($this->assigned)($this->allan)->starts_on?->toDateString())->toBe('2027-02-01')
        ->and(AuditLog::query()->where('event', 'installer.reassigned')->sole()->reason)->toBe('Sick this week.');

    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.state.label', 'List submitted')
        ->where('order.installer.name', 'Allan Torres')
        ->where('order.past.0.name', 'Ramon Cruz')
        ->where('order.past.0.reason', 'Sick this week.')
        ->where('order.projects.0.checked_by', 'Ramon Cruz'));

    // The materials still change too, each with a reason, and the status stays.
    $supply = ProjectSupply::query()->sole();
    $row = ['inquiry' => $this->inquiry, 'supply' => $supply];
    $material = ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => '3'];
    $why = ['reason' => 'Say why the released materials change.'];
    $this->post(route('installation.supplies.store', $this->inquiry), $material)->assertSessionHasErrors($why);
    $this->patch(route('installation.supplies.update', $row), $material)->assertSessionHasErrors($why);
    $this->delete(route('installation.supplies.destroy', $row), ['reason' => ' '])->assertSessionHasErrors($why);
    expect((float) $supply->refresh()->quantity)->toBe(6.0);

    $this->patch(route('installation.supplies.update', $row), [...$material, 'reason' => 'Fewer bags are enough.']);
    expect((float) $supply->refresh()->quantity)->toBe(3.0);
    $this->post(route('installation.supplies.store', $this->inquiry), [...$material, 'reason' => 'Some bags got wet.']);
    $this->delete(route('installation.supplies.destroy', $row), ['reason' => 'Not needed.']);

    expect(ProjectSupply::query()->sole()->id)->not->toBe($supply->id)
        ->and(AuditLog::query()->where('event', 'like', 'supply.%')->whereNotNull('reason')->orderBy('id')->pluck('reason', 'event')->all())
        ->toBe(['supply.changed' => 'Fewer bags are enough.', 'supply.added' => 'Some bags got wet.', 'supply.removed' => 'Not needed.'])
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('nothing is released until the installer checks a changed order again', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $release = app(MaterialReleaseService::class);
    $supply = ProjectSupply::query()->sole();
    app(StockService::class)->addQuantity($this->adhesive, $mario, ['quantity' => '20', 'location' => 'Shelf S-01']);
    app(InstallerService::class)->check($this->inquiry, $this->project, false, $this->joy);

    expect(fn () => $release->releaseSupply($this->inquiry, $supply, $mario))->toThrow(ActionBlocked::class, "The installer has to check {$this->project->name} again");
    $this->actingAs($mario)->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.blocker', fn (?string $blocker): bool => str_contains((string) $blocker, 'has to check')));

    app(InstallerService::class)->check($this->inquiry, $this->project, true, $this->joy);
    $release->releaseSupply($this->inquiry, $supply, $mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);

    // What is out can still come back meanwhile.
    app(InstallerService::class)->check($this->inquiry, $this->project, false, $this->joy);
    $release->takeBack($this->inquiry, $supply, 1, $mario);
    expect(MaterialReleaseService::suppliesReleased($this->inquiry->load(MaterialReleaseService::LOAD)))->toBe([$supply->id => 5.0]);
});

test('an order moves on when its last unreleased material is removed and every project is checked', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $service = app(InstallerService::class);
    $supply = ProjectSupply::query()->sole();
    $grout = Product::create(['type' => ProductType::Supply, 'name' => 'Grout, 5 kg bag', 'slug' => 'grout'])->refresh();
    $extra = $service->addSupply($this->inquiry, $this->project, $grout, '1', $this->joy);
    app(StockService::class)->addQuantity($this->adhesive, $mario, ['quantity' => '20', 'location' => 'Shelf S-01']);
    app(MaterialReleaseService::class)->releaseSupply($this->inquiry, $supply, $mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);

    $service->check($this->inquiry, $this->project, false, $this->joy);
    $service->removeSupply($this->inquiry, $extra, $this->joy, 'Not needed.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);

    $service->check($this->inquiry, $this->project, true, $this->joy);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::NotStarted);
});

test('a released supply can be lowered, switched or removed, and Supply Operations takes back the rest', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $service = app(InstallerService::class);
    $release = app(MaterialReleaseService::class);
    $supply = ProjectSupply::query()->sole();
    $grout = Product::create(['type' => ProductType::Supply, 'name' => 'Grout, 5 kg bag', 'slug' => 'grout'])->refresh();
    app(StockService::class)->addQuantity($this->adhesive, $mario, ['quantity' => '20', 'location' => 'Shelf S-01']);
    $release->releaseSupply($this->inquiry, $supply, $mario);

    $service->updateSupply($this->inquiry, $supply, $this->adhesive, '2', $this->joy, 'Fewer are enough.');
    $this->actingAs($mario)->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('order.projects.0.supplies.0.need', '2')
        ->where('order.projects.0.supplies.0.extra', 4));

    // The other material is a line of its own, and what went out stays on record until it is back.
    $service->updateSupply($this->inquiry, $supply, $grout, '3', $this->joy, 'Wrong one.');
    $this->actingAs($this->joy)->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->has('order.projects.0.supplies', 1)
        ->where('order.projects.0.supplies.0.name', 'Grout, 5 kg bag'));
    $this->actingAs($mario)->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->has('order.projects.0.supplies', 2)
        ->where('order.projects.0.supplies.0.extra', 6));

    $release->takeBack($this->inquiry, $supply, 6, $mario);
    $this->get(route('supply.releases.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->has('order.projects.0.supplies', 1));

    // The list still keeps one material, and one removed before does not count.
    $left = ProjectSupply::query()->where('product_id', $grout->id)->sole();
    expect(fn () => $service->removeSupply($this->inquiry, $left, $this->joy, 'Not needed.'))->toThrow(ActionBlocked::class, 'at least one material')
        ->and(fn () => $service->removeSupply($this->inquiry, $supply, $this->joy, 'Not needed.'))->toThrow(ActionBlocked::class, 'already removed');
});

test('once any material went out, a change needs a reason and the replaced installer stays on record', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $service = app(InstallerService::class);
    $release = app(MaterialReleaseService::class);
    $supply = ProjectSupply::query()->sole();
    $grout = Product::create(['type' => ProductType::Supply, 'name' => 'Grout, 5 kg bag', 'slug' => 'grout'])->refresh();
    $service->addSupply($this->inquiry, $this->project, $grout, '1', $this->joy);
    app(StockService::class)->addQuantity($this->adhesive, $mario, ['quantity' => '20', 'location' => 'Shelf S-01']);
    $release->releaseSupply($this->inquiry, $supply, $mario);
    // It went out, so its coming back changes nothing.
    $release->takeBack($this->inquiry, $supply, 6, $mario);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);

    $this->actingAs($this->joy)->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('order.released', true));
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->allan->id])
        ->assertSessionHasErrors(['reason' => 'Say why they are replaced.']);
    $this->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $grout->id, 'quantity' => '1'])
        ->assertSessionHasErrors(['reason' => 'Say why the released materials change.']);
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->allan->id, 'reason' => 'Sick this week.'])->assertSessionHasNoErrors();

    // The rest is still to go out, so the new installer checks the order first.
    expect(InstallerAssignment::query()->where('installer_id', $this->ramon->id)->sole()->removal_reason)->toBe('Sick this week.')
        ->and($this->project->refresh()->checked_assignment_id)->toBeNull()
        ->and(fn () => $release->releaseSupply($this->inquiry, $supply, $mario))->toThrow(ActionBlocked::class, 'has to check');
});

test('Supply Operations hears every change to a submitted list', function () {
    ($this->ready)();
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    ($this->submitted)($this->ramon);
    $service = app(InstallerService::class);
    $supply = ProjectSupply::query()->sole();
    $grout = Product::create(['type' => ProductType::Supply, 'name' => 'Grout, 5 kg bag', 'slug' => 'grout'])->refresh();

    $service->updateSupply($this->inquiry, $supply, $this->adhesive, '6', $this->joy);
    expect($mario->notifications()->where('type', 'supplies.changed')->count())->toBe(0);
    $service->updateSupply($this->inquiry, $supply, $this->adhesive, '12', $this->joy);
    $service->addSupply($this->inquiry, $this->project, $grout, '4', $this->joy);
    $service->removeSupply($this->inquiry, $supply, $this->joy);

    expect($mario->notifications()->where('type', 'supplies.changed')->get()->map(fn ($notice) => $notice->data['body'])->all())->toEqualCanonicalizing([
        "{$this->project->name}: 6 × Stone adhesive, 20 kg bag is now 12 × Stone adhesive, 20 kg bag.",
        "{$this->project->name}: 4 × Grout, 5 kg bag added.",
        "{$this->project->name}: 12 × Stone adhesive, 20 kg bag removed.",
    ]);
});

test('a material needs a quantity the inventory can count', function (string $quantity, string $message) {
    ($this->ready)();
    $this->actingAs($this->joy)->post(route('installation.supplies.store', $this->inquiry), ['project_id' => $this->project->id, 'product_id' => $this->adhesive->id, 'quantity' => $quantity])
        ->assertSessionHasErrors(['quantity' => $message]);
    expect(ProjectSupply::query()->count())->toBe(0);
})->with([['0', 'Say how many.'], ['0.004', 'Use up to two decimals.']]);

test('the list keeps the day and name it was submitted with after a preorder arrives', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    $day = now()->timezone('Asia/Manila')->format('M j');
    $this->travel(20)->days();
    app(InquiryService::class)->changeStatus($this->inquiry, InquiryStatus::Sourcing, null);
    $this->travel(5)->days();
    app(InquiryService::class)->changeStatus($this->inquiry->refresh(), InquiryStatus::PreparingMaterials, null, 'Every preorder arrived.');

    expect(InstallationPresenter::summary($this->inquiry->refresh()->load(InstallationPresenter::LOAD))['listed'])
        ->toContain($day)->toEndWith('by Joy Ramirez');
});

test('an installer without a number can be deactivated, and a number belongs to one installer', function () {
    $old = Installer::create(['name' => 'Ben Lazaro', 'phone' => null]);
    Installer::create(['name' => 'Victor Tan', 'phone' => null]);
    $this->actingAs($this->joy)->patch(route('installation.installers.update', $old), ['name' => 'Ben Lazaro', 'phone' => null, 'active' => false])
        ->assertSessionHasNoErrors();
    expect($old->refresh()->is_active)->toBeFalse()->and($old->phone)->toBeNull();

    // One who has a number cannot lose it.
    $this->patch(route('installation.installers.update', $this->rico), ['name' => 'Rico Manalo', 'phone' => '', 'active' => true])->assertSessionHasErrors('phone');
    Installer::create(['name' => 'Ramon C.', 'phone' => '09175550181']);
})->throws(UniqueConstraintViolationException::class);

test('no other role can assign, check, change materials or submit', function () {
    ($this->ready)();
    $supply = app(InstallerService::class)->addSupply($this->inquiry, $this->project, $this->adhesive, '6', $this->joy);

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman, Role::Owner, Role::Accounting, Role::RecordsCoordinator, Role::OperationsCoordinator] as $role) {
        $this->actingAs(staff($role));

        foreach (['installation.assignments.assign', 'installation.assignments.check', 'installation.supplies.store', 'installation.materials.submit'] as $action) {
            $this->post(route($action, $this->inquiry), ['installer_id' => $this->ramon->id])->assertForbidden();
        }

        $this->patch(route('installation.supplies.update', ['inquiry' => $this->inquiry, 'supply' => $supply]), ['product_id' => $this->adhesive->id, 'quantity' => '9'])->assertForbidden();

        $this->get(route('installation.installers.show', $this->ramon))->assertForbidden();
    }

    expect(InstallerAssignment::query()->count())->toBe(0);
});

test('who assigns the installer joins the group chat', function () {
    ($this->ready)();
    $chat = $this->inquiry->conversation()->firstOrFail();
    $this->actingAs($this->joy)->get(route('installation.inquiries.show', $this->inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry.group_chat_id', null));

    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);

    expect($chat->members()->where('user_id', $this->joy->id)->exists())->toBeTrue();
    $this->get(route('installation.assignments.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page->where('order.chat_id', $chat->id));
    $this->get(route('installation.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->where('inquiries.0.chat_id', $chat->id)
        ->where('inquiries.0.action.label', 'Continue assignment'));
});

test('the list waits while the job order is updated or a revision is decided', function () {
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);
    $quotations = app(QuotationService::class);
    $revision = $quotations->open($this->inquiry, $this->paolo, 'A measurement was wrong.');
    $quotations->save($revision, $this->paolo, pricingOf($this->inquiry, ['items' => lineAt($this->inquiry, '20000')]));
    $this->inquiry->refresh()->load(InstallerService::LOAD);

    expect(InstallerService::blocker($this->inquiry))->toBe("Revision {$revision->name()} is being decided. Submit the list once the client approves it.");

    $this->actingAs($this->joy)->post(route('installation.materials.submit', $this->inquiry));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AssigningInstallers);
});

test('a job order updated after the list went out is checked again, and the Installation Coordinator is told', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    acceptedFor($this->inquiry, $this->paolo, ['items' => [[...pricingOf($this->inquiry)['items'][0], 'quantity' => '2.4']]]);
    expect($this->joy->notifications()->where('type', 'job_order.updated')->count())->toBe(0);

    app(JobOrderService::class)->save($this->inquiry->refresh(), $this->dennis, [], UploadedFile::fake()->create('JO R2.pdf', 40, 'application/pdf'), true);

    $notice = $this->joy->notifications()->where('type', 'job_order.updated')->sole();
    expect($notice->data['title'])->toBe("{$this->inquiry->jobOrder()->sole()->number} for {$this->inquiry->reference} was updated")
        ->and($notice->data['body'])->toEndWith('to 2.4 sqm. Ask the installer to check it again.')
        ->and($this->project->refresh()->checked_assignment_id)->toBeNull();

    $this->actingAs($this->joy)->get(route('installation.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('progress.next.title', 'Ramon Cruz still has to check Staircase.'));

    // It waits for them again, until the project is ticked.
    $this->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 1)
        ->where('waiting.0.kind', 'Check again')
        ->where('order.reference', $this->inquiry->reference)
        ->where('staff.counts.assignments', 1));

    $reminders = fn () => $this->joy->notifications()->where('type', 'reminder.installers');
    app(WaitingWorkReminder::class)->send();
    expect($reminders()->count())->toBe(0);
    $this->travel(25)->hours();
    app(WaitingWorkReminder::class)->send();
    app(WaitingWorkReminder::class)->send();
    expect($reminders()->sole()->data['title'])->toBe("{$this->inquiry->reference} still has to be checked again by Ramon Cruz");

    $this->post(route('installation.assignments.check', $this->inquiry), ['project_id' => $this->project->id, 'checked' => true]);
    $this->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)
        ->where('staff.counts.assignments', 0));
});

test('the Installation Coordinator hears that an order stops, goes on or is cancelled, once it reached them', function () {
    $refunds = app(RefundService::class);
    $owner = staff(Role::Owner);
    $heard = fn (): array => $this->joy->notifications()->whereIn('type', ['refund.requested', 'refund.declined', 'inquiry.cancelled'])
        ->reorder('created_at')->pluck('type')->all();
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);

    $refund = $refunds->request($this->inquiry->refresh(), $this->paolo, 100000, 'The client is moving abroad.');
    expect($heard())->toBe(['refund.requested']);
    // The installer stays until the owner decides, since the work may go on.
    $this->actingAs($this->joy)->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->rico->id])
        ->assertInertiaFlash('toast.message', "{$this->inquiry->reference} waits for a refund decision, so its installer and materials cannot change now.");

    $this->travel(1)->minutes();
    $refunds->decide($refund, $owner, RefundDecision::Declined, 'The slab is already cut.');
    expect($heard())->toBe(['refund.requested', 'refund.declined'])
        ->and(($this->assigned)($this->ramon)->removed_at)->toBeNull();

    $refund = $refunds->request($this->inquiry->refresh(), $this->paolo, 0, 'The client is moving abroad.');
    $this->travel(1)->minutes();
    $refunds->decide($refund, $owner, RefundDecision::Approved);
    expect($heard())->toHaveCount(4)
        ->and($heard()[3])->toBe('inquiry.cancelled');

    // One that never reached them.
    $other = qualifiedFor($this->paolo, 'Ana Cruz');
    acceptedFor($other, $this->paolo);
    paidBy($other, $this->carla);
    $refunds->request($other->refresh(), $this->paolo, 0, 'Changed their mind.');
    expect($heard())->toHaveCount(4);
});

test('the installer list: adding, editing, and deactivating one who has no open work', function () {
    ($this->ready)();
    $this->actingAs($this->joy);

    $this->post(route('installation.installers.store'), ['name' => '', 'phone' => '123'])
        ->assertSessionHasErrors(['name' => 'Enter their full name.', 'phone' => 'Enter a Philippine phone number, such as 0917 555 0142.']);
    $this->post(route('installation.installers.store'), ['name' => 'Jun Dela Peña', 'phone' => '0917-555-0182'])->assertRedirect();

    $jun = Installer::query()->where('name', 'Jun Dela Peña')->sole();
    expect($jun->phone)->toBe('09175550182')
        ->and(AuditLog::query()->where('event', 'installer.added')->sole()->subject_id)->toBe($jun->id);

    app(InstallerService::class)->assign($this->inquiry, $jun, $this->joy);
    $this->get(route('installation.installers'))->assertInertia(fn (Assert $page) => $page
        ->component('installation/installers')
        ->has('installers', 4)
        ->where('installers', fn ($rows) => collect($rows)->firstWhere('name', 'Jun Dela Peña')['booked_on']['title'] === "{$this->inquiry->reference}, Staircase"
            && collect($rows)->firstWhere('name', 'Ramon Cruz')['next_free'] === 'Now'));

    // A number belongs to one installer, who can keep it.
    $this->post(route('installation.installers.store'), ['name' => 'Jun D.', 'phone' => '0917 555 0182'])
        ->assertSessionHasErrors(['phone' => 'Jun Dela Peña already has this number.']);
    $this->patch(route('installation.installers.update', $this->rico), ['name' => 'Rico Manalo', 'phone' => '09175550182', 'active' => true])
        ->assertSessionHasErrors(['phone' => 'Jun Dela Peña already has this number.']);
    $this->patch(route('installation.installers.update', $jun), ['name' => 'Jun Dela Peña', 'phone' => '09175550182', 'active' => true])->assertSessionHasNoErrors();

    // One who is booked cannot be deactivated.
    $this->patch(route('installation.installers.update', $jun), ['name' => 'Jun Dela Peña', 'phone' => '09175550182', 'active' => false])
        ->assertInertiaFlash('toast.message', 'Jun Dela Peña is still on open work. Give that work to someone else first.');
    expect($jun->refresh()->is_active)->toBeTrue();

    $this->patch(route('installation.installers.update', $this->allan), ['name' => 'Allan Torres', 'phone' => '09175550186', 'active' => false]);
    expect($this->allan->refresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('event', 'installer.updated')->sole()->values->pluck('field')->all())->toBe(['is_active']);
    $this->get(route('installation.installers', ['status' => 'inactive']))->assertInertia(fn (Assert $page) => $page
        ->has('installers', 1)
        ->where('installers.0.availability.label', 'Inactive'));

    // And cannot be assigned any more.
    $this->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->allan->id])
        ->assertInertiaFlash('toast.message', 'Allan Torres is inactive. Reactivate them first.');

    // Another order shows Jun as busy around a target date near this one.
    $other = withAddress(qualifiedFor($this->paolo, 'Mia Reyes'));
    $other->update(['target_date' => now()->addDays(33)->toDateString()]);
    $other->load(InstallerService::LOAD);
    $jun = collect(InstallationPresenter::choices($other))->firstWhere('name', 'Jun Dela Peña');
    expect($jun['free']['tone'])->toBe('amber')
        ->and($jun['bookings'][0])->toStartWith("{$this->inquiry->reference}, Staircase, target ");
});

test('the page of an installer shows their schedule, work, past work and changes', function () {
    $this->travelTo('2026-12-23 04:00:00');
    ($this->ready)();
    ($this->submitted)($this->ramon);
    app(InquiryService::class)->changeStatus($this->inquiry, InquiryStatus::NotStarted, null);
    app(InstallerService::class)->assign($this->inquiry, $this->rico, $this->joy, 'Sick this week.');
    ($this->assigned)($this->rico)->update(['starts_on' => '2026-12-21', 'ends_on' => '2027-01-06']);
    $reference = $this->inquiry->reference;

    $this->actingAs($this->joy)->get(route('installation.installers.show', $this->rico))->assertInertia(fn (Assert $page) => $page
        ->component('installation/installer')
        ->where('installer.availability.label', 'Working')
        ->where('installer.next_free', 'Jan 7, 2027')
        ->where('installer.facts.0.value', "On {$reference}")
        ->where('installer.schedule.title', 'December 2026')
        ->where('installer.schedule.weeks.3.bars.0.label', 'Dec 21 to Jan 6')
        ->where('installer.schedule.list.1.when', 'From Jan 7')
        ->where('installer.assigned.0.quotation.name', 'Quotation R1')
        ->where('installer.changes.0.title', "Assigned to {$reference}"));

    // The approved quotation opens for them.
    $this->get(InstallerPresenter::of($this->rico)['assigned'][0]['quotation']['url'])->assertOk();

    $this->get(route('installation.installers.show', $this->ramon))->assertInertia(fn (Assert $page) => $page
        ->where('installer.availability.label', 'Free')
        ->has('installer.assigned', 0)
        ->where('installer.past.0.badge.label', 'Replaced')
        ->where('installer.past.0.text', 'Replaced on Dec 23 by Rico Manalo. Sick this week.'));
});

test('the schedule of an installer moves a month at a time and shows finished work', function () {
    $this->travelTo('2026-12-23 04:00:00');
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);
    ($this->assigned)($this->ramon)->update(['starts_on' => '2027-02-03', 'ends_on' => '2027-02-09']);
    $page = fn (?string $month = null) => $this->actingAs($this->joy)->get(route('installation.installers.show', array_filter(['installer' => $this->ramon->id, 'month' => $month])));

    $page()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('installer.schedule.title', 'December 2026')
        ->where('installer.schedule.note', 'Nothing is booked in December 2026.')
        ->where('installer.schedule.previous', '2026-11')
        ->where('installer.schedule.next', '2027-01')
        // From Monday, Nov 30 to Sunday, Jan 3.
        ->has('installer.schedule.weeks', 5)
        ->where('installer.schedule.weeks.0.days.0.date', '2026-11-30')
        ->where('installer.schedule.weeks.0.days.0.in_month', false)
        ->where('installer.schedule.weeks.3.days.2.today', true)
        ->where('installer.schedule.weeks.3.bars', []));

    // Wednesday to Tuesday, with a Sunday between. What is above the schedule stays about today.
    $page('2027-02')->assertInertia(fn (Assert $page) => $page
        ->where('installer.schedule.this_month', '2026-12')
        ->where('installer.schedule.note', '1 inquiry with dates set')
        ->has('installer.schedule.weeks', 4)
        ->where('installer.schedule.weeks.0.bars.0', fn ($bar) => collect($bar)->except('reference', 'title')->all() === [
            'label' => 'Feb 3 to 9', 'kind' => 'set', 'start' => 2, 'days' => 5, 'lane' => 0, 'starts' => true, 'ends' => false,
            'off' => [['at' => 4, 'label' => 'Day off']],
        ])
        ->where('installer.schedule.weeks.1.bars.0.start', 0)
        ->where('installer.schedule.weeks.1.bars.0.days', 2)
        ->where('installer.schedule.weeks.1.bars.0.ends', true)
        ->where('installer.schedule.weeks.2.bars', [])
        ->where('installer.next_free', 'Feb 10, 2027'));

    $this->inquiry->update(['status' => InquiryStatus::Completed]);
    $page('2027-02')->assertInertia(fn (Assert $page) => $page
        ->where('installer.schedule.weeks.0.bars.0.kind', 'done')
        ->has('installer.schedule.list', 1));

    $page('soon')->assertSessionHasErrors('month');
});

test('the schedule of an installer names holidays and gives work on the same days its own row', function () {
    $this->travelTo('2026-12-23 04:00:00');
    Holiday::query()->firstOrCreate(['holiday_date' => '2026-12-25'], ['name' => 'Christmas Day']);
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);
    ($this->assigned)($this->ramon)->update(['starts_on' => '2026-12-21', 'ends_on' => '2026-12-26']);
    // Another order with only a target date.
    $other = qualifiedFor($this->paolo, 'Miguel Torres');
    $other->update(['status' => InquiryStatus::AssigningInstallers, 'target_date' => '2026-12-24']);
    InstallerAssignment::create(['inquiry_id' => $other->id, 'installer_id' => $this->ramon->id, 'assigned_by' => $this->joy->id]);

    $this->actingAs($this->joy)->get(route('installation.installers.show', $this->ramon))->assertInertia(fn (Assert $page) => $page
        ->where('installer.schedule.note', '1 inquiry with dates set, 1 waiting for dates')
        ->where('installer.schedule.weeks.3.days.4.holiday', 'Christmas Day')
        ->where('installer.schedule.weeks.3.days.4.off', true)
        ->where('installer.schedule.weeks.3.bars.0.off', fn ($off) => collect($off)->contains(['at' => 4, 'label' => 'Holiday']))
        ->where('installer.schedule.weeks.3.bars.0.lane', 0)
        ->where('installer.schedule.weeks.3.bars.1.kind', 'target')
        ->where('installer.schedule.weeks.3.bars.1.label', 'Target Dec 24')
        ->where('installer.schedule.weeks.3.bars.1.lane', 1)
        // A week from its target date.
        ->where('installer.schedule.weeks.4.bars.0.days', 3)
        ->where('installer.schedule.weeks.4.bars.0.ends', true));
});

test('a cancelled inquiry frees its installer', function () {
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);

    app(InquiryService::class)->changeStatus($this->inquiry->refresh(), InquiryStatus::Cancelled, $this->paolo, 'The client changed their mind.');

    $assignment = InstallerAssignment::query()->sole();
    expect($assignment->removed_at)->not->toBeNull()
        ->and($assignment->removal_reason)->toBe('The inquiry was cancelled.')
        ->and(InstallerAssignment::query()->booked()->count())->toBe(0);

    $this->actingAs($this->joy)->post(route('installation.assignments.assign', $this->inquiry), ['installer_id' => $this->rico->id])
        ->assertInertiaFlash('toast.message', "{$this->inquiry->reference} is at Cancelled, so its installer and materials cannot change now.");
});

test('the Installation Coordinator is reminded once about an order waiting a day for its installer', function () {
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
        ->and($notice->data['title'])->toBe("{$this->inquiry->reference} still waits for its installer");

    // The materials list is a step of its own, from when the installer was assigned.
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);
    $reminder->send();
    expect($this->joy->notifications()->count())->toBe(1);
    $this->travel(25)->hours();
    $reminder->send();
    $reminder->send();
    expect($this->joy->notifications()->pluck('data')->pluck('title')->all())
        ->toHaveCount(2)->toContain("{$this->inquiry->reference} still needs its materials list");
});

test('the inquiry page and list show the installer, and nothing before the job order', function () {
    $this->actingAs($this->joy)->get(route('installation.inquiries.show', $this->inquiry))->assertForbidden();
    ($this->ready)();
    app(InstallerService::class)->assign($this->inquiry, $this->ramon, $this->joy);

    $this->get(route('installation.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->component('installation/inquiries')
        ->where('inquiries.0.reference', $this->inquiry->reference));

    $this->get(route('installation.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('installation/inquiry')
        ->where('progress.next.title', 'Ramon Cruz is assigned.')
        ->where('installation.installer.name', 'Ramon Cruz')
        ->where('installation.projects.0.checked', false));
});

test('every role that opens the inquiry reads its installer and materials, once the order reached them', function () {
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry.installation', null));

    ($this->ready)();
    ($this->submitted)($this->ramon);
    $marketing = $this->inquiry->lead->owner;

    foreach ([
        'sales' => $this->paolo, 'marketing' => $marketing, 'owner' => staff(Role::Owner), 'accounting' => $this->carla,
        'records' => $this->tess, 'operations' => $this->dennis, 'installation' => $this->joy,
    ] as $area => $user) {
        $this->actingAs($user)->get(route("{$area}.inquiries.show", [$this->inquiry, 'tab' => 'materials']))->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'materials')
            ->where('inquiry.installation.installer.name', 'Ramon Cruz')
            ->where('inquiry.installation.listed', fn (string $listed) => str_ends_with($listed, ' by Joy Ramirez'))
            ->where('inquiry.installation.projects.0.checked', true)
            ->where('inquiry.installation.projects.0.supplies.0.name', 'Stone adhesive, 20 kg bag')
            ->where('inquiry.installation.projects.0.supplies.0.quantity', '6'));
    }
});

test('the demo data fills every Installation Coordinator page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(InstallationDemoSeeder::class);
    $joy = User::query()->where('email', 'installation@example.com')->sole();

    $this->actingAs($joy)->get(route('installation.assignments'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 3)
        ->where('waiting', fn ($rows) => collect($rows)->pluck('kind')->contains('New')
            && collect($rows)->pluck('kind')->contains('Materials started')));

    // Every installed order past that step has its installer.
    $past = Inquiry::query()->whereIn('status', [InquiryStatus::PreparingMaterials, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::Sourcing])
        ->whereHas('jobOrder')->with('projects.service', 'installerAssignments')->get()
        ->filter(fn (Inquiry $inquiry): bool => InstallerService::projects($inquiry)->isNotEmpty() && InstallerService::current($inquiry) === null);
    expect($past)->toHaveCount(0);

    foreach (['installation.installers', 'installation.inquiries'] as $page) {
        $this->get(route($page))->assertOk();
    }

    $noel = Inquiry::query()->whereHas('client', fn ($client) => $client->where('full_name', 'Noel Garcia'))->sole();
    $this->get(route('installation.assignments.show', $noel))->assertOk();

    foreach (Installer::all() as $installer) {
        $this->get(route('installation.installers.show', $installer))->assertOk();
    }

    // A second time adds nothing.
    $count = InstallerAssignment::query()->count();
    $this->seed(InstallationDemoSeeder::class);
    expect(InstallerAssignment::query()->count())->toBe($count)
        ->and(Installer::query()->count())->toBe(8);
});
