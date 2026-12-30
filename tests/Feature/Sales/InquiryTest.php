<?php

use App\Enums\InquiryStatus;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Models\Brand;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\EdgeProfile;
use App\Models\File;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Service;
use App\Models\Size;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Services\InquiryService;
use App\Services\QuotationService;
use App\Support\LocalTime;
use Database\Seeders\QuestionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->inquiry = qualifiedFor($this->paolo);
    $this->status = fn (string $action, ?string $reason = null) => $this->actingAs($this->paolo)
        ->post(route('sales.inquiries.status', $this->inquiry), ['action' => $action, 'reason' => $reason]);
    $this->form = fn (array $project = [], array $changes = []): array => [
        'property_type' => 'commercial',
        'delivery_method' => 'pickup',
        'target_date' => now()->addWeek()->format('Y-m-d'),
        // As the edit page sends it: the details as they are now.
        'version' => app(InquiryService::class)->version(Inquiry::query()->findOrFail($this->inquiry->id)),
        'projects' => [[
            'id' => $this->inquiry->projects->sole()->id,
            'name' => 'Main staircase',
            'service_id' => Service::query()->where('slug', 'slab-supply-only')->value('id'),
            'brand_no_preference' => '1',
            'wants_stone_advice' => '1',
            ...$project,
        ]],
        ...$changes,
    ];
});

test('work is put on hold and goes back to the status it had', function () {
    ($this->status)('hold')->assertSessionHasErrors('reason');
    ($this->status)('hold', 'The client is away.')->assertSessionHasNoErrors();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::OnHold);

    $this->post(route('sales.quotations.store', $this->inquiry));
    expect($this->inquiry->quotations()->count())->toBe(0);

    ($this->status)('resume');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Negotiation);
    $this->assertDatabaseHas('audit_logs', ['event' => 'inquiry.status_changed', 'reason' => 'The client is away.', 'user_id' => $this->paolo->id]);
});

test('Sales cancels only between the client’s approval and the payment', function () {
    ($this->status)('cancel', 'They never paid.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Negotiation);

    $quotations = app(QuotationService::class);
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $quotations->decide($quotation, staff(Role::Owner), QuotationDecision::Approved);
    $quotations->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved);
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Quoted);

    ($this->status)('cancel', 'They never paid.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);

    // The client hears that it was cancelled, but not why.
    $notice = $this->inquiry->client->user->notifications()->where('type', 'inquiry.cancelled')->sole();
    expect($notice->data['body'])->not->toContain('They never paid.');
});

test('for a client with no account, Sales cancels at any time before payment, but not while the owner decides', function () {
    $offline = qualifiedFor($this->paolo, 'Ernesto Pineda', account: false);
    $cancel = fn () => $this->actingAs($this->paolo)->post(route('sales.inquiries.status', $offline), ['action' => 'cancel', 'reason' => 'They found another supplier.']);

    $this->actingAs($this->paolo)->get(route('sales.inquiries.show', $offline))->assertInertia(fn (Assert $page) => $page
        ->where('sales.update.actions', fn ($actions) => collect($actions)->contains('action', 'cancel')));

    $quotation = submittedFor($offline, $this->paolo);
    $cancel();
    expect($offline->refresh()->status)->toBe(InquiryStatus::ForApproval);

    app(QuotationService::class)->withdraw($quotation, $this->paolo);
    $cancel()->assertSessionHasNoErrors();
    expect($offline->refresh()->status)->toBe(InquiryStatus::Cancelled);
    $this->assertDatabaseHas('audit_logs', ['event' => 'inquiry.status_changed', 'reason' => 'They found another supplier.', 'user_id' => $this->paolo->id]);

    // Nobody else on the inquiry cancels it for them.
    $this->actingAs(staff(Role::Sales))->post(route('sales.inquiries.status', qualifiedFor($this->paolo, 'Lito Cruz', account: false)), ['action' => 'cancel', 'reason' => 'No.'])->assertForbidden();
});

test('notes are kept only for a client with no group chat', function () {
    $this->actingAs($this->paolo)->post(route('sales.inquiries.notes', $this->inquiry), ['body' => 'Called them.'])->assertForbidden();

    $offline = qualifiedFor($this->paolo, 'Ernesto Pineda', account: false);
    $this->post(route('sales.inquiries.notes', $offline), ['body' => 'Called. Wants a dark stone.'])->assertSessionHasNoErrors();
    $this->get(route('sales.inquiries.show', $offline))->assertInertia(fn (Assert $page) => $page
        ->where('can.note', true)->where('inquiry.notes.0.body', 'Called. Wants a dark stone.'));
});

test('editing keeps what each part was before, and its files', function () {
    $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['files' => [UploadedFile::fake()->create('plan.pdf', 50, 'application/pdf')]]))
        ->assertSessionHasNoErrors();

    $project = $this->inquiry->refresh()->load('projects.files')->projects->sole();
    expect($project->name)->toBe('Main staircase')->and($project->files)->toHaveCount(1);
    $this->assertDatabaseHas('audit_log_values', ['field' => 'property_type', 'old_value' => 'Residential', 'new_value' => 'Commercial']);

    // A file that is not kept is taken away, and the history says so.
    $this->post(route('staff.inquiries.update', $this->inquiry), ($this->form)());
    expect($project->files()->count())->toBe(0);

    $this->get(route('sales.inquiries.show', $this->inquiry))->assertInertia(function (Assert $page) {
        expect(collect($page->toArray()['props']['history'])->pluck('title')->all())->toContain('File added', 'File removed');
    });
});

test('an item of another inquiry cannot be taken over', function () {
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    $product = Product::query()->create(['type' => 'stone', 'name' => 'La Luz', 'slug' => 'la-luz', 'is_active' => true]);
    $type = StoneType::query()->create(['slug' => 'quartzite', 'name' => 'Quartzite', 'description' => 'Hard.']);
    $product->stone()->create(['stone_type_id' => $type->id, 'origin' => 'Brazil']);
    Service::query()->where('slug', 'slab-supply-only')->sole()->stoneTypes()->attach($type);
    $item = $other->projects->sole()->items()->create(['product_id' => $product->id, 'quantity' => 1]);

    $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)([
        'items' => [['id' => $item->id, 'product_id' => $product->id, 'quantity' => 5]],
    ]))->assertSessionHasNoErrors();

    expect($item->refresh())->quantity->toBe(1)->inquiry_project_id->toBe($other->projects->sole()->id)
        ->and($this->inquiry->projects->sole()->items()->sole()->product_id)->toBe($product->id);
});

test('details lock once the client approves', function () {
    $quotations = app(QuotationService::class);
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $this->actingAs($this->paolo)->get(route('staff.inquiries.edit', $this->inquiry))->assertOk();

    $quotations->decide($quotation, staff(Role::Owner), QuotationDecision::Approved);
    $quotations->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved);

    $this->get(route('staff.inquiries.edit', $this->inquiry))->assertForbidden();
    $this->post(route('staff.inquiries.update', $this->inquiry), ($this->form)())->assertForbidden();
});

test('a project answers what its service asks', function () {
    (new QuestionSeeder)->run();
    $question = DetailField::query()->where('slug', 'table_shape')->with('options.choice')->sole();
    $custom = $question->options->firstWhere('choice.slug', 'custom-shape');
    $table = Service::query()->where('slug', 'dining-tables')->with('questions')->sole();
    $send = fn (array $answers) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['service_id' => $table->id, 'answers' => $answers]));
    $key = fn (string $slug): string => 'projects.0.answers.'.$table->questions->firstWhere('slug', $slug)->id;

    $send([])->assertSessionHasErrors([$key('table_shape'), $key('table_base_design_dining'), $key('seaters')]);
    $send([$question->id => ['option_id' => $custom->id]])->assertSessionHasErrors([$key('table_shape')]);

    $base = DetailField::query()->where('slug', 'table_base_design_dining')->with('options')->sole();
    $send([
        $question->id => ['option_id' => $custom->id, 'value' => 'A long leaf'],
        $base->id => ['option_id' => $base->options->first()->id],
        $table->questions->firstWhere('slug', 'seaters')->id => ['value' => '8'],
    ])->assertSessionHasNoErrors();

    expect($this->inquiry->projects()->sole()->answers()->count())->toBe(3);
});

test('a stone row answers what its service asks, from what the stone comes in', function () {
    (new QuestionSeeder)->run();
    $type = StoneType::query()->create(['slug' => 'onyx', 'name' => 'Onyx', 'description' => 'Glows.', 'is_backlit' => true]);
    $finish = Finish::query()->create(['name' => 'Polished']);
    $type->finishes()->attach($finish, ['sort_order' => 0]);
    $stone = Product::query()->create(['type' => 'stone', 'name' => 'Honey Onyx', 'slug' => 'honey-onyx', 'is_active' => true]);
    $stone->stone()->create(['stone_type_id' => $type->id, 'origin' => 'Iran']);
    $stone->variants()->create(['size_id' => Size::query()->create(['width' => 160, 'length' => 320, 'unit' => 'cm'])->id, 'thickness_id' => Thickness::query()->create(['value' => 20, 'unit' => 'mm'])->id, 'position' => 0]);
    $other = Product::query()->create(['type' => 'stone', 'name' => 'Nero', 'slug' => 'nero', 'is_active' => true]);
    $other->stone()->create(['stone_type_id' => StoneType::query()->create(['slug' => 'granite', 'name' => 'Granite', 'description' => 'Hard.'])->id, 'origin' => 'India']);
    Service::query()->where('slug', 'slab-supply-only')->sole()->stoneTypes()->attach($type);
    $row = ['product_id' => $stone->id, 'quantity' => 2, 'width' => 160, 'length' => 320, 'size_unit' => 'cm', 'thickness' => 20, 'thickness_unit' => 'mm', 'finish_id' => $finish->id, 'is_backlit' => '1'];
    $send = fn (array $items) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['wants_stone_advice' => '0', 'items' => $items]));

    $send([['product_id' => $other->id]])->assertSessionHasErrors(['projects.0.items.0.product_id' => 'That stone is not offered for this service.']);
    $send([[...$row, 'thickness' => 30]])->assertSessionHasErrors(['projects.0.items.0.thickness' => 'Pick one of the thicknesses this stone comes in.']);
    $send([[...$row, 'is_backlit' => null]])->assertSessionHasErrors(['projects.0.items.0.is_backlit' => 'Say whether it is backlit.']);
    $send([$row])->assertSessionHasNoErrors();

    expect($this->inquiry->projects()->sole()->items()->sole())
        ->size_unit->toBe('cm')->thickness_unit->toBe('mm')->is_backlit->toBeTrue()->position->toBe(0)->edge_profile_id->toBeNull();
});

test('the site questions follow the projects’ services', function () {
    // Dec 30 in the Philippines, still Dec 29 in UTC: the 5 days count from the Philippine date.
    $this->travelTo(LocalTime::parse('2026-12-30', '07:00'));
    withAddress($this->inquiry);
    $installed = ['service_id' => Service::query()->where('slug', 'slab-supply-and-installation')->value('id'), 'application_id' => Service::query()->where('slug', 'wall-cladding')->value('id')];
    $send = fn (array $project, array $changes) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)($project, $changes));

    $send(['brand_no_preference' => '0'], [])->assertSessionHasErrors(['projects.0.brand_ids' => 'Pick at least one brand, or No preference.']);
    $send([], ['delivery_method' => ''])->assertSessionHasErrors(['delivery_method' => 'Pick delivery or pickup.']);
    $send(['service_id' => Service::query()->where('slug', 'dining-tables')->value('id')], ['target_date' => now()->addDay()->format('Y-m-d')])
        ->assertSessionHasErrors(['target_date' => 'Pick 2027-01-04 or later, to give each service its lead time.']);
    $send($installed, ['delivery_method' => '', 'address' => null])->assertSessionHasErrors(['address.barangay_code', 'address.street'])->assertSessionDoesntHaveErrors('delivery_method');

    $send($installed, ['delivery_method' => 'pickup', 'address' => ['barangay_code' => '137403001', 'street' => 'Sampaguita Street']])->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->load('address'))->delivery_method->toBeNull()->address->street->toBe('Sampaguita Street');
});

test('a table’s answers come from the choices its service offers, and its size from its shape', function () {
    (new QuestionSeeder)->run();
    $center = Service::query()->where('slug', 'center-tables')->with('questions.options.choice')->sole();
    $question = fn (string $slug): DetailField => $center->questions->firstWhere('slug', $slug);
    $option = fn (string $slug, string $choice): int => $question($slug)->options->firstWhere('choice.slug', $choice)->id;
    $answers = [
        $question('table_shape')->id => ['option_id' => $option('table_shape', 'round')],
        $question('table_base_design_center')->id => ['option_id' => $option('table_base_design_center', 'u-base')],
        $question('size')->id => ['value' => '120 x 80 cm'],
        $question('seaters')->id => ['value' => '6'],
    ];
    $send = fn (array $answers) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['service_id' => $center->id, 'answers' => $answers]));
    $key = fn (string $slug): string => 'projects.0.answers.'.$question($slug)->id;

    $send($answers)->assertSessionHasErrors([$key('size') => 'Enter the diameter and a unit, like Ø 120 cm.']);

    Choice::query()->where('slug', 'u-base')->sole()->services()->attach(Service::query()->where('slug', 'side-tables')->value('id'));
    $send($answers)->assertSessionHasErrors([$key('table_base_design_center') => 'Pick one of the choices listed.']);

    $answers[$question('table_base_design_center')->id] = ['option_id' => $option('table_base_design_center', 'half-moon')];
    $answers[$question('size')->id] = ['value' => 'Ø 120 cm'];
    $send($answers)->assertSessionHasNoErrors();
});

test('a save made over someone else’s newer one is refused, so neither is lost unseen', function () {
    $opened = app(InquiryService::class)->version($this->inquiry->fresh());
    $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['name' => 'Lobby wall']))->assertSessionHasNoErrors();

    // The same edit, opened earlier in another tab or by another editor.
    $this->from(route('staff.inquiries.edit', $this->inquiry))
        ->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['name' => 'Office wall'], ['version' => $opened]))
        ->assertRedirect(route('staff.inquiries.edit', $this->inquiry));

    expect($this->inquiry->projects()->sole()->name)->toBe('Lobby wall');
});

test('an edit keeps the answers to questions no longer asked, and a choice no longer offered', function () {
    (new QuestionSeeder)->run();
    $table = Service::query()->where('slug', 'dining-tables')->with('questions.options')->sole();
    $question = fn (string $slug): DetailField => $table->questions->firstWhere('slug', $slug);
    $shape = $question('table_shape')->options->first();
    $base = $question('table_base_design_dining')->options->first();
    $answers = [
        $question('table_shape')->id => ['option_id' => $shape->id, 'value' => 'As drawn'],
        $question('table_base_design_dining')->id => ['option_id' => $base->id, 'value' => 'As drawn'],
        $question('seaters')->id => ['value' => '8'],
    ];
    $send = fn (array $project) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['service_id' => $table->id, 'answers' => $answers, ...$project]));
    $send([])->assertSessionHasNoErrors();

    $question('seaters')->update(['archived_at' => now()]);
    $question('seaters')->services()->detach();
    $base->update(['archived_at' => now()]);
    unset($answers[$question('seaters')->id]);

    $this->get(route('staff.inquiries.edit', $this->inquiry))->assertInertia(function (Assert $page) use ($base, $table) {
        $option = collect($page->toArray()['props']['questions'])->firstWhere('id', $base->detail_field_id)['options'];
        expect(collect($option)->firstWhere('id', $base->id)['service_ids'])->toBe([$table->id]);
    });
    $send(['name' => 'Garden table'])->assertSessionHasNoErrors();

    expect($this->inquiry->projects()->sole())->name->toBe('Garden table')
        ->answers->toHaveCount(3)
        ->answers->pluck('value', 'detail_field_id')->toArray()->toHaveKey($question('seaters')->id, '8');

    // A project that did not have the choice cannot pick it, and another service drops the answers.
    $send(['id' => null])->assertSessionHasErrors(["projects.0.answers.{$base->detail_field_id}" => 'Pick one of the choices listed.']);
    $send(['service_id' => Service::query()->where('slug', 'slab-supply-only')->value('id')])->assertSessionHasNoErrors();
    expect($this->inquiry->projects()->sole()->answers)->toBeEmpty();
});

test('an edit keeps the service, application, finish, edge and stone an inquiry has once they are no longer offered', function () {
    (new QuestionSeeder)->run();
    $brand = Brand::query()->create(['name' => 'Stonehaus', 'slug' => 'stonehaus', 'is_active' => true, 'logo_file_id' => File::query()->create(['disk' => 'public', 'path' => 'logo.png', 'original_name' => 'logo.png', 'mime_type' => 'image/png', 'size_bytes' => 1])->id]);
    $type = StoneType::query()->create(['slug' => 'onyx', 'name' => 'Onyx', 'description' => 'Glows.']);
    $finish = Finish::query()->create(['name' => 'Polished']);
    $edge = EdgeProfile::query()->create(['name' => 'Bullnose']);
    $type->finishes()->attach($finish, ['sort_order' => 0]);
    $type->edgeProfiles()->attach($edge, ['sort_order' => 0]);
    [$held, $new] = array_map(function (string $slug) use ($brand, $type): Product {
        $stone = Product::query()->create(['type' => 'stone', 'name' => $slug, 'slug' => $slug, 'brand_id' => $brand->id, 'is_active' => true]);
        $stone->stone()->create(['stone_type_id' => $type->id, 'origin' => 'Iran']);

        return $stone;
    }, ['held-onyx', 'new-onyx']);
    $service = Service::query()->where('slug', 'slab-supply-and-installation')->sole();
    $application = Service::query()->where('slug', 'countertop-backsplash')->sole();
    $application->questions()->detach();
    $service->stoneTypes()->attach($type);
    withAddress($this->inquiry);
    $row = ['product_id' => $held->id, 'quantity' => 2, 'width' => 160, 'length' => 320, 'size_unit' => 'cm', 'finish_id' => $finish->id, 'edge_profile_id' => $edge->id];
    $send = fn (array $items, array $project = []) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(
        ['service_id' => $service->id, 'application_id' => $application->id, 'wants_stone_advice' => '0', 'items' => $items, ...$project],
        ['address' => ['barangay_code' => '137403001', 'street' => 'Sampaguita Street']],
    ));
    $send([$row])->assertSessionHasNoErrors();
    $row['id'] = $this->inquiry->projects()->sole()->items()->sole()->id;

    $service->update(['is_active' => false]);
    $service->serviceType->update(['is_active' => false]);
    $application->update(['is_active' => false, 'archived_at' => now()]);
    $finish->update(['is_active' => false]);
    $edge->update(['is_active' => false, 'archived_at' => now()]);
    $brand->update(['is_active' => false]);
    // The service stops asking how many pieces, too.
    $service->questions()->detach(DetailField::query()->where('slug', DetailField::QUANTITY)->sole());

    $this->get(route('staff.inquiries.edit', $this->inquiry))->assertInertia(function (Assert $page) use ($service, $application, $type, $finish, $edge, $held, $new) {
        $props = $page->toArray()['props'];
        $listed = collect($props['stoneTypes'])->firstWhere('id', $type->id);
        expect(collect($props['services'])->pluck('id'))->toContain($service->id, $application->id)
            ->and($listed['finish_ids'])->toBe([$finish->id])->and($listed['edge_ids'])->toBe([$edge->id])
            ->and(collect($props['products'])->pluck('id'))->toContain($held->id)->not->toContain($new->id);
    });
    unset($row['quantity']);
    $send([$row], ['name' => 'Bar top'])->assertSessionHasNoErrors();

    expect($this->inquiry->projects()->sole())->name->toBe('Bar top')->application_id->toBe($application->id)
        ->items->sole()->finish_id->toBe($finish->id)
        ->items->sole()->edge_profile_id->toBe($edge->id)
        ->items->sole()->quantity->toBe(2);

    $send([$row, ['product_id' => $new->id]])->assertSessionHasErrors(['projects.0.items.1.product_id' => 'That stone is no longer available.']);
    $send([$row], ['application_id' => Service::query()->where('slug', 'flooring')->tap(fn ($query) => $query->update(['is_active' => false]))->value('id')])->assertSessionHasErrors('projects.0.application_id');
});

test('a save whose files did not all arrive is refused', function () {
    $files = [UploadedFile::fake()->create('plan.pdf', 50, 'application/pdf')];
    $send = fn (int $sent) => $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)(['files' => $files, 'new_files' => $sent]));

    $send(2)->assertSessionHasErrors('projects.0.files');
    expect($this->inquiry->projects()->sole()->files()->count())->toBe(0);

    $send(1)->assertSessionHasNoErrors();
    expect($this->inquiry->projects()->sole()->files()->count())->toBe(1);
});
