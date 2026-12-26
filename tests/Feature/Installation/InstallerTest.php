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

test('a supply that left the inventory stays on the list, and never goes below what is out', function () {
    ($this->ready)();
    ($this->submitted)($this->ramon);
    $mario = staff(Role::SupplyOperations, 'Mario Pascual');
    $service = app(InstallerService::class);
    $release = app(MaterialReleaseService::class);
    $supply = ProjectSupply::query()->sole();
    $supply->update(['quantity' => '10']);
    $grout = Product::create(['type' => ProductType::Supply, 'name' => 'Grout, 5 kg bag', 'slug' => 'grout'])->refresh();
    app(StockService::class)->addQuantity($this->adhesive, $mario, ['quantity' => '20', 'location' => 'Shelf S-01']);
    $release->releaseSupply($this->inquiry, $supply, $mario);
    $service->addSupply($this->inquiry, $this->project, $grout, '1', $this->joy, 'Also needed.');

    expect(fn () => $service->updateSupply($this->inquiry, $supply, $grout, '10', $this->joy, 'Wrong one.'))->toThrow(ActionBlocked::class, 'cannot become another material')
        ->and(fn () => $service->updateSupply($this->inquiry, $supply, $this->adhesive, '3', $this->joy, 'Too many.'))->toThrow(ActionBlocked::class, '10 of Stone adhesive, 20 kg bag are already released')
        ->and(fn () => $service->removeSupply($this->inquiry, $supply, $this->joy, 'Not needed.'))->toThrow(ActionBlocked::class, 'stays on the list');

    // Its stock record keeps the row even when all of it came back.
    $release->takeBack($this->inquiry, $supply, 10, $mario);
    expect(fn () => $service->removeSupply($this->inquiry, $supply, $this->joy, 'Not needed.'))->toThrow(ActionBlocked::class, 'stays on the list');
    $service->updateSupply($this->inquiry, $supply, $this->adhesive, '3', $this->joy, 'Too many.');
    expect((float) $supply->refresh()->quantity)->toBe(3.0);
});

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
        ->where('installer.schedule.weeks.0', 'Dec 21')
        ->where('installer.schedule.rows.0.label', 'Dec 21 to Jan 6')
        ->where('installer.schedule.rows.0.left', 0)
        // Seventeen of the forty-two days.
        ->where('installer.schedule.rows.0.width', 40.476)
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
