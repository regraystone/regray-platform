<?php

use App\Enums\Fulfillment;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\RefundDecision;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\JobOrder;
use App\Models\Service;
use App\Models\User;
use App\Services\OrderVerificationService;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use App\Services\RefundService;
use Database\Seeders\OperationsDemoSeeder;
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
    $this->inquiry = withAddress(qualifiedFor($this->paolo, 'Marco Reyes'));
    $this->note = 'Deliveries only from 9 PM. Ask for the gate pass two days before.';

    // Paid, and checked by the Records Coordinator.
    $this->checked = function (): void {
        acceptedFor($this->inquiry, $this->paolo);
        paidBy($this->inquiry, $this->carla);
        app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, $this->note);
        $this->inquiry->refresh();
    };
    $this->line = fn (): int => $this->inquiry->refresh()->acceptedQuotation()->items->first()->id;
    $this->pdf = fn (string $name = 'JO lobby.pdf') => UploadedFile::fake()->create($name, 40, 'application/pdf');
});

$pages = ['operations.job-orders', 'operations.inquiries'];

test('only the Operations Coordinator opens their pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman, Role::Owner, Role::Accounting, Role::RecordsCoordinator] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertForbidden();
    }

    $this->actingAs($this->dennis)->get(route($page))->assertOk();
})->with($pages);

test('the Operations Coordinator starts at the job orders and can do what the documentation lists', function () {
    $this->actingAs($this->dennis)->get(route('dashboard'))->assertRedirect(route('operations.job-orders'));
    $can = array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $this->dennis->can($permission->value)));

    expect($can)->toEqualCanonicalizing([
        Permission::JobOrdersCreate, Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect,
    ]);
});

test('a checked order reaches the Operations Coordinator with the note', function () {
    acceptedFor($this->inquiry, $this->paolo);
    paidBy($this->inquiry, $this->carla);
    $this->actingAs($this->dennis)->get(route('operations.job-orders.show', $this->inquiry))->assertForbidden();

    app(OrderVerificationService::class)->approve($this->inquiry->refresh(), $this->tess, $this->note);
    $notice = $this->dennis->notifications()->sole();

    expect($notice->data['title'])->toBe("{$this->inquiry->reference} is ready for its job order")
        ->and($notice->data['body'])->toBe("Note from Tess Aquino: {$this->note}")
        ->and($notice->data['url'])->toBe(route('operations.job-orders.show', $this->inquiry, absolute: false));

    $this->get(route('operations.job-orders'))->assertInertia(fn (Assert $page) => $page
        ->component('operations/job-order')
        ->has('waiting', 1)
        ->where('waiting.0.heading', $this->inquiry->reference)
        ->where('waiting.0.kind', 'New')
        ->where('job_order.reference', $this->inquiry->reference)
        ->where('staff.counts.job_orders', 1));

    $this->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('operations/job-order')
        ->where('job_order.state', 'new')
        ->where('job_order.job_order', null)
        ->where('job_order.note', $this->note)
        ->where('job_order.approved_by', 'Tess Aquino')
        ->where('job_order.projects.0.name', 'Staircase')
        ->where('job_order.projects.0.lines.0.name', 'Imperial Gold')
        ->where('job_order.projects.0.lines.0.quantity', '1.92 sqm')
        ->where('job_order.projects.0.lines.0.stock.label', 'In stock')
        // A slab picked up by the client needs no installer.
        ->where('job_order.next.status', 'Preparing materials')
        ->where('job_order.blocker', null));
});

test('a draft keeps its number and notes, and submitting needs the file', function () {
    ($this->checked)();
    $line = ($this->line)();

    $this->actingAs($this->dennis)->post(route('operations.job-orders.store', $this->inquiry), [
        'submit' => false,
        'notes' => [$line => 'Bookmatch the two slabs.'],
    ])->assertRedirect(route('operations.job-orders.show', $this->inquiry));

    $jobOrder = JobOrder::query()->sole();
    expect($jobOrder->number)->toBe(JobOrder::numberFor($jobOrder->id))
        ->and($jobOrder->issued_at)->toBeNull()
        ->and($jobOrder->items->sole()->cutting_notes)->toBe('Bookmatch the two slabs.')
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForJobOrder)
        // Whoever starts it joins the group chat.
        ->and($this->inquiry->chatIdFor($this->dennis))->toBe($this->inquiry->conversation->id);
    $this->get(route('operations.inquiries.show', $this->inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry.group_chat_id', $this->inquiry->conversation->id));

    $this->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.state', 'draft')
        ->where('job_order.job_order.number', $jobOrder->number)
        ->where('job_order.projects.0.lines.0.note', 'Bookmatch the two slabs.'));

    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'notes' => [$line => 'Bookmatch the two slabs.']])
        ->assertSessionHasErrors(['file' => 'Upload the job order file first.']);

    // A file can come off a draft.
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => false, 'file' => ($this->pdf)('wrong.pdf')]);
    $this->delete(route('operations.job-orders.file.destroy', $this->inquiry))->assertRedirect();
    expect($jobOrder->refresh()->file_id)->toBeNull();

    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'notes' => [$line => 'Bookmatch the two slabs.'], 'file' => ($this->pdf)()])
        ->assertRedirect(route('operations.job-orders'));

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials)
        ->and($jobOrder->refresh()->issued_at)->not->toBeNull()
        ->and($jobOrder->file->original_name)->toBe('JO lobby.pdf')
        ->and(AuditLog::query()->where('event', 'job_order.issued')->sole()->role)->toBe('operations_coordinator')
        ->and(AuditLog::query()->where('event', 'file.removed')->count())->toBe(1);

    // Out, it no longer changes as a draft.
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => false])
        ->assertInertiaFlash('toast.message', "{$jobOrder->number} is out. Submit the update instead.");
    $this->delete(route('operations.job-orders.file.destroy', $this->inquiry))
        ->assertInertiaFlash('toast.message', "{$jobOrder->number} is out. Replace its file instead.");

    expect($this->inquiry->conversation->messages()->where('body', 'Dennis Ocampo (Operations) joined the chat.')->count())->toBe(1);

    // Nothing waits any more. Its page still opens, from the inquiry.
    $this->get(route('operations.job-orders'))->assertInertia(fn (Assert $page) => $page
        ->has('waiting', 0)
        ->where('job_order', null));
    $this->get(route('operations.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.url', route('operations.job-orders.show', $this->inquiry, absolute: false)));
    $this->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.state', 'issued')
        ->where('job_order.job_order.number', $jobOrder->number));

    // The rest of the staff read it among the documents, and see who made it.
    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('sales.documents', fn ($groups) => collect($groups)->contains(fn ($group) => $group['title'] === 'Job order' && $group['files'][0]['name'] === 'JO lobby.pdf'))
        ->where('sales.steps.5.who', "Job order {$jobOrder->number}, Dennis Ocampo")
        ->where('history', fn ($history) => collect($history)->contains('title', "Job order {$jobOrder->number} submitted")));
    $this->get(PrivateFiles::link($jobOrder->file))->assertOk();

    // Never the client.
    $this->actingAs($this->inquiry->client->user)->get(PrivateFiles::link($jobOrder->file))->assertForbidden();
});

test('the job order page lists the approved quotation and what the client sent, and they open', function () {
    $sent = app(PrivateFiles::class)->store(UploadedFile::fake()->image('Stairs.jpg'), 'inquiries', $this->inquiry->client->user);
    $this->inquiry->projects->first()->files()->attach($sent, ['type' => InquiryProject::CLIENT_FILE]);
    ($this->checked)();
    $quotations = app(QuotationService::class);
    // A revision that is not approved is not what to prepare.
    $revision = $quotations->open($this->inquiry, $this->paolo, 'A measurement was wrong.');
    $quotations->save($revision, $this->paolo, pricingOf($this->inquiry));
    $quotations->submit($revision, $this->paolo);

    $files = $this->actingAs($this->dennis)->get(route('operations.job-orders.show', $this->inquiry))->inertiaProps('job_order.files');

    expect($files)->toHaveCount(2)
        ->and($files[0]['id'])->toBe($this->inquiry->refresh()->acceptedQuotation()->letters->sole()->id)
        ->and($files[0]['about'])->toStartWith('Quotation R1, approved by Marco Reyes on ')
        ->and($files[1]['name'])->toBe('Stairs.jpg')
        ->and($files[1]['about'])->toBe('From the client, Staircase');

    foreach ($files as $file) {
        $this->get($file['url'])->assertOk();
    }
});

test('an order with work on site goes on to the installers', function () {
    $installed = Service::query()->where('fulfillment', Fulfillment::Installed)->value('id');
    $this->inquiry->projects->first()->update(['service_id' => $installed]);
    ($this->checked)();

    $this->actingAs($this->dennis)->get(route('operations.job-orders.show', $this->inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('job_order.next.status', 'Assigning installers'));
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'file' => ($this->pdf)()]);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AssigningInstallers);
});

test('a job order waits while a revision is decided', function () {
    ($this->checked)();
    $quotations = app(QuotationService::class);
    $revision = $quotations->open($this->inquiry, $this->paolo, 'A measurement was wrong.');
    $quotations->save($revision, $this->paolo, pricingOf($this->inquiry, ['items' => lineAt($this->inquiry, '20000')]));
    $quotations->submit($revision, $this->paolo);

    $blocker = 'Revision R2 is being decided. Submit the job order once the client approves it.';
    $this->actingAs($this->dennis)->get(route('operations.job-orders.show', $this->inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('job_order.blocker', $blocker));
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'file' => ($this->pdf)()])
        ->assertInertiaFlash('toast.message', $blocker);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForJobOrder);
});

test('a revision that raises the initial payment holds the job order until it is paid', function () {
    ($this->checked)();
    acceptedFor($this->inquiry, $this->paolo, ['items' => [[...pricingOf($this->inquiry)['items'][0], 'quantity' => '3.84']]]);

    $this->actingAs($this->dennis)->get(route('operations.job-orders.show', $this->inquiry))
        ->assertInertia(fn (Assert $page) => $page->where('job_order.blocker', fn (string $blocker) => str_starts_with($blocker, 'Accounting has to confirm ₱')));
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'file' => ($this->pdf)()]);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForJobOrder);

    paidBy($this->inquiry, $this->carla);
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'file' => ($this->pdf)()]);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);
});

test('a revision that changes what to prepare asks for an update, and one that changes the price does not', function () {
    ($this->checked)();
    $this->actingAs($this->dennis)->post(route('operations.job-orders.store', $this->inquiry), [
        'submit' => true,
        'notes' => [($this->line)() => 'Mitre the inside corners.'],
        'file' => ($this->pdf)(),
    ]);
    $jobOrder = JobOrder::query()->sole();
    $notices = fn (): int => $this->dennis->notifications()->where('type', 'job_order.changed')->count();

    // The same slab at a new price.
    acceptedFor($this->inquiry, $this->paolo, ['items' => [[...pricingOf($this->inquiry)['items'][0], 'unit_price' => '18000']]]);
    expect($notices())->toBe(0)
        ->and($jobOrder->refresh()->items->sole()->quotationItem->quotation_id)->toBe($this->inquiry->refresh()->acceptedQuotation()->id)
        ->and($jobOrder->items->sole()->cutting_notes)->toBe('Mitre the inside corners.');

    // More of it.
    acceptedFor($this->inquiry, $this->paolo, ['items' => [[...pricingOf($this->inquiry)['items'][0], 'quantity' => '2.4']]]);
    $notice = $this->dennis->notifications()->where('type', 'job_order.changed')->sole();
    expect($notice->data['title'])->toBe("Update {$jobOrder->number}: Marco Reyes approved R3")
        ->and($notice->data['body'])->toBe('Imperial Gold: 1.92 sqm to 2.4 sqm.');

    $this->get(route('operations.job-orders'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.0.kind', 'Update')
        ->where('job_order.badge.label', 'Update needed'));
    $this->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.state', 'update')
        ->where('job_order.changes', ['Imperial Gold: 1.92 sqm to 2.4 sqm'])
        // The note stays with the slab.
        ->where('job_order.projects.0.lines.0.note', 'Mitre the inside corners.'));

    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true])
        ->assertSessionHasErrors(['file' => 'Upload the job order with what changed.']);
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true, 'file' => ($this->pdf)('JO lobby R3.pdf')])
        ->assertRedirect(route('operations.job-orders.show', $this->inquiry));

    expect(AuditLog::query()->where('event', 'job_order.updated')->sole()->reason)->toBe('Imperial Gold: 1.92 sqm to 2.4 sqm')
        ->and($jobOrder->refresh()->file->original_name)->toBe('JO lobby R3.pdf')
        ->and(AuditLog::query()->where('event', 'file.replaced')->count())->toBe(1)
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::PreparingMaterials);
    $this->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.state', 'issued')
        ->where('job_order.blocker', "{$jobOrder->number} is up to date with R3."));
});

test('a revision takes the file off a draft only when it changes what to prepare', function () {
    ($this->checked)();
    $this->actingAs($this->dennis)->post(route('operations.job-orders.store', $this->inquiry), [
        'submit' => false,
        'notes' => [($this->line)() => 'Mitre the inside corners.'],
        'file' => ($this->pdf)(),
    ]);
    $jobOrder = JobOrder::query()->sole();
    $notices = fn () => $this->dennis->notifications()->where('type', 'job_order.changed');

    // The same slab at a new price.
    acceptedFor($this->inquiry, $this->paolo, ['items' => [[...pricingOf($this->inquiry)['items'][0], 'unit_price' => '18000']]]);
    expect($jobOrder->refresh()->file_id)->not->toBeNull()
        ->and($notices()->count())->toBe(0);

    // More of it.
    acceptedFor($this->inquiry, $this->paolo, ['items' => [[...pricingOf($this->inquiry)['items'][0], 'quantity' => '2.4']]]);
    expect($jobOrder->refresh()->file_id)->toBeNull()
        ->and($notices()->sole()->data['body'])->toBe('Imperial Gold: 1.92 sqm to 2.4 sqm. The file was taken off the draft. Upload one with these changes.')
        ->and(AuditLog::query()->where('event', 'file.removed')->sole()->reason)->toBe('R3 changed what to prepare.');

    $this->get(route('operations.job-orders.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('job_order.state', 'draft')
        ->where('job_order.changes', ['Imperial Gold: 1.92 sqm to 2.4 sqm'])
        ->where('job_order.projects.0.lines.0.note', 'Mitre the inside corners.'));

    // More stone raised the initial payment, so it waits for that first.
    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true])
        ->assertInertiaFlash('toast.message', 'Accounting has to confirm ₱4,972.80 more of the initial payment first.');
    paidBy($this->inquiry, $this->carla);

    $this->post(route('operations.job-orders.store', $this->inquiry), ['submit' => true])
        ->assertSessionHasErrors(['file' => 'Upload the job order file first.']);
});

test('the Operations Coordinator hears that an order stops, goes on or is cancelled, once it reached them', function () {
    $refunds = app(RefundService::class);
    $owner = staff(Role::Owner);
    $heard = fn (): array => $this->dennis->notifications()->whereIn('type', ['refund.requested', 'refund.declined', 'inquiry.cancelled'])
        ->reorder('created_at')->pluck('type')->all();
    ($this->checked)();

    $refund = $refunds->request($this->inquiry, $this->paolo, 100000, 'The client is moving abroad.');
    expect($heard())->toBe(['refund.requested']);

    $this->travel(1)->minutes();
    $refunds->decide($refund, $owner, RefundDecision::Declined, 'The slab is already cut.');
    expect($heard())->toBe(['refund.requested', 'refund.declined']);

    // Nothing goes back, so approving it cancels the inquiry at once.
    $refund = $refunds->request($this->inquiry->refresh(), $this->paolo, 0, 'The client is moving abroad.');
    $this->travel(1)->minutes();
    $refunds->decide($refund, $owner, RefundDecision::Approved);
    expect($heard())->toHaveCount(4)
        ->and($heard()[3])->toBe('inquiry.cancelled')
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);

    // One that never reached them.
    $other = qualifiedFor($this->paolo, 'Ana Cruz');
    acceptedFor($other, $this->paolo);
    paidBy($other, $this->carla);
    $refunds->request($other->refresh(), $this->paolo, 0, 'Changed their mind.');
    expect($heard())->toHaveCount(4);
});

test('a job order that waits a day reminds the Operations Coordinator once', function () {
    ($this->checked)();
    $sent = fn (): int => $this->dennis->notifications()->where('type', 'reminder.job_order')->count();

    $this->artisan('work:remind');
    expect($sent())->toBe(0);

    $this->travel(25)->hours();
    $this->artisan('work:remind');
    $this->artisan('work:remind');
    expect($sent())->toBe(1);
});

test('the inquiry page shows the job order and the note, and the list holds what reached them', function () {
    ($this->checked)();
    $other = qualifiedFor($this->paolo, 'Ana Cruz');

    $this->actingAs($this->dennis)->get(route('operations.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->component('operations/inquiries')
        ->has('inquiries', 1)
        ->where('inquiries.0.reference', $this->inquiry->reference));
    $this->get(route('operations.inquiries.show', $other))->assertForbidden();

    $this->get(route('operations.inquiries.show', $this->inquiry))->assertInertia(fn (Assert $page) => $page
        ->component('operations/inquiry')
        ->where('job_order.state.label', 'New')
        ->where('job_order.note', $this->note)
        ->where('inquiry.group_chat_id', null));

    expect(Inquiry::query()->count())->toBe(2);
});

test('the inquiries list has the shared columns, and offers the job order only while something is left to do', function () {
    ($this->checked)();
    $list = fn (array $query = []) => $this->actingAs($this->dennis)->get(route('operations.inquiries', $query))->assertOk();
    $toDo = fn (): ?string => $list()->inertiaProps('inquiries.0.job_order');
    $save = fn (array $data) => $this->post(route('operations.job-orders.store', $this->inquiry), $data)->assertSessionHasNoErrors();

    $list(['status' => 'partially_paid'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 1)->has('inquiries.0.badges', 2)->has('inquiries.0.due'));
    $list(['status' => 'fully_paid'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));
    expect($toDo())->toBe('Create');

    $save(['submit' => false]);
    expect($toDo())->toBe('Continue');

    $save(['submit' => true, 'file' => ($this->pdf)()]);
    expect($toDo())->toBeNull();
});

test('the demo data fills every Operations Coordinator page', function () {
    Http::preventStrayRequests();
    $this->seed();
    $this->seed(OperationsDemoSeeder::class);
    $dennis = User::query()->where('email', 'operations@example.com')->sole();

    $this->actingAs($dennis)->get(route('operations.job-orders'))->assertInertia(fn (Assert $page) => $page
        // The longest waiting first. An update waits since the client approved the revision.
        ->where('waiting', fn ($cards) => collect($cards)->pluck('kind')->all() === ['Draft', 'New', 'Update']));

    // Every order moved past the job order has one that is out.
    expect(Inquiry::query()->whereNotIn('status', [InquiryStatus::ForJobOrder, InquiryStatus::Cancelled, InquiryStatus::ForRefund])
        ->whereHas('orderVerification')
        ->whereDoesntHave('jobOrder', fn ($jobOrder) => $jobOrder->whereNotNull('issued_at'))->count())->toBe(0);

    // A second time adds nothing.
    $count = JobOrder::query()->count();
    $this->seed(OperationsDemoSeeder::class);
    expect(JobOrder::query()->count())->toBe($count);
});
