<?php

use App\Enums\InquiryStatus;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Models\DetailField;
use App\Models\Product;
use App\Models\Service;
use App\Services\QuotationService;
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
        'projects' => [[
            'id' => $this->inquiry->projects->sole()->id,
            'name' => 'Main staircase',
            'service_id' => Service::query()->where('slug', 'slab-supply-only')->value('id'),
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
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::AwaitingPayment);

    ($this->status)('cancel', 'They never paid.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);

    // The client hears that it was cancelled, but not why.
    $notice = $this->inquiry->client->user->notifications()->where('type', 'inquiry.cancelled')->sole();
    expect($notice->data['body'])->not->toContain('They never paid.');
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
    $item = $other->projects->sole()->items()->create(['product_id' => $product->id, 'quantity' => 1]);

    $this->actingAs($this->paolo)->post(route('staff.inquiries.update', $this->inquiry), ($this->form)([
        'items' => [['id' => $item->id, 'product_id' => $product->id, 'quantity' => 5]],
    ]))->assertSessionHasNoErrors();

    expect($item->refresh())->quantity->toBe(1)->inquiry_project_id->toBe($other->projects->sole()->id)
        ->and($this->inquiry->projects->sole()->items()->sole()->quantity)->toBe(5);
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
    $question = DetailField::query()->where('slug', 'table_shape')->with('options')->sole();
    $custom = $question->options->firstWhere('slug', 'custom-shape');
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
