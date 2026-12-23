<?php

use App\Enums\InquiryStatus;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Notifications\WorkNotice;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\QuotationTotals;
use Database\Seeders\QuotationTermSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->inquiry = qualifiedFor($this->paolo);
    $this->quotations = app(QuotationService::class);
    $this->save = fn (array $changes = [], int $revision = 1) => $this->actingAs($this->paolo)
        ->post(route('sales.quotations.update', [$this->inquiry, $revision]), pricingOf($this->inquiry, $changes));
});

test('a draft starts with every project and the usual terms, and opens again', function () {
    $this->actingAs($this->paolo)->post(route('sales.quotations.store', $this->inquiry))->assertRedirect(route('sales.quotations.edit', [$this->inquiry, 1]));
    $this->post(route('sales.quotations.store', $this->inquiry));

    $quotation = $this->inquiry->quotations()->with(['items', 'terms'])->sole();
    expect($quotation->state())->toBe(QuotationState::Draft)
        ->and($quotation->items->pluck('project_name')->all())->toBe(['Staircase'])
        ->and($quotation->terms)->not->toBeEmpty();
    $this->get(route('sales.quotations.edit', [$this->inquiry, 1]))->assertInertia(fn (Assert $page) => $page->where('quotation.editable', true));
});

test('a quotation adds up its items, discount, fees and VAT', function () {
    $this->quotations->open($this->inquiry, $this->paolo);
    ($this->save)(['discount' => '5', 'delivery' => '6500', 'installation' => '0', 'other_fees' => [['description' => 'Crane', 'amount' => '1000.50']]])->assertSessionHasNoErrors();

    // 1.92 × 18,500 = 35,520, less 5% = 33,744, plus 7,500.50 = 41,244.50, plus 12% VAT.
    expect($this->inquiry->quotations()->sole()->total)->toBe('46193.84');
});

test('a draft may have gaps, but one sent to the owner is complete', function () {
    $this->quotations->open($this->inquiry, $this->paolo);
    $line = pricingOf($this->inquiry)['items'][0];

    $unset = [['name' => 'Initial payment', 'value_type' => 'percent', 'value' => ''], ['name' => 'After completion', 'value_type' => 'percent']];

    ($this->save)(['items' => [[...$line, 'unit_price' => '']], 'payment_steps' => $unset])->assertSessionHasNoErrors();
    ($this->save)(['submit' => '1', 'items' => [[...$line, 'unit_price' => '']], 'payment_steps' => $unset])->assertSessionHasErrors(['items.0.unit_price', 'payment_steps.0.value']);
    ($this->save)(['submit' => '1', 'items' => []])->assertSessionHasErrors('items');
    ($this->save)(['submit' => '1', 'items' => [[...$line, 'is_preorder' => '1']]])->assertSessionHasErrors('items.0.expected_on');
    ($this->save)(['payment_steps' => [['name' => 'Initial payment', 'value_type' => 'percent', 'value' => '100'], ['name' => 'After completion', 'value_type' => 'percent']]])->assertSessionHasErrors('payment_steps.0.value');
    ($this->save)(['payment_steps' => []])->assertSessionHasErrors('payment_steps');

    expect($this->inquiry->quotations()->sole()->submitted_at)->toBeNull();
});

test('the payment schedule is kept in order, and the last step is what is left', function () {
    $this->quotations->open($this->inquiry, $this->paolo);

    ($this->save)(['payment_steps' => [
        ['name' => 'Initial payment', 'value_type' => 'percent', 'value' => '50'],
        ['name' => 'Upon delivery', 'value_type' => 'amount', 'value' => '10000'],
        ['name' => 'After completion', 'value_type' => 'amount', 'value' => '99'],
    ]])->assertSessionHasNoErrors();

    $quotation = $this->inquiry->quotations()->with('paymentSteps')->sole();
    $total = Money::centavos($quotation->total);

    expect($quotation->paymentSteps->pluck('name')->all())->toBe(['Initial payment', 'Upon delivery', 'After completion'])
        ->and($quotation->paymentSteps->last()->value)->toBeNull()
        ->and(QuotationTotals::of($quotation->load('items', 'fees'))->steps)->toBe([(int) round($total / 2), 1000000, $total - (int) round($total / 2) - 1000000]);
});

test('a schedule that comes to more than the total cannot be sent', function () {
    $this->quotations->open($this->inquiry, $this->paolo);

    ($this->save)(['payment_steps' => [
        ['name' => 'Initial payment', 'value_type' => 'amount', 'value' => '999999'],
        ['name' => 'After completion', 'value_type' => 'percent'],
    ]])->assertSessionHasNoErrors();

    expect(fn () => $this->quotations->submit($this->inquiry->quotations()->sole(), $this->paolo))->toThrow(ActionBlocked::class);

    expect($this->inquiry->quotations()->sole()->submitted_at)->toBeNull();
});

test('submitting makes the letter, tells the owner and hides it from the client', function () {
    $this->quotations->open($this->inquiry, $this->paolo);
    Notification::fake();

    ($this->save)(['submit' => '1'])->assertRedirect(route('sales.inquiries.show', $this->inquiry));

    $quotation = $this->inquiry->quotations()->with('letters')->sole();
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForApproval)
        ->and($quotation->state())->toBe(QuotationState::Waiting)
        ->and($quotation->valid_until->format('Y-m-d'))->toBe(LocalTime::now()->addDays(30)->format('Y-m-d'))
        ->and(Storage::disk('local')->get($quotation->letters->sole()->path))->toStartWith('%PDF');

    // Always by email too, even with the switch off.
    Notification::assertSentTo($this->rafael, fn (WorkNotice $notice, array $channels): bool => $notice->kind === 'quotation.submitted' && in_array('mail', $channels, true));
    Notification::assertNotSentTo($this->inquiry->client->user, WorkNotice::class);
    ($this->save)(['discount' => '50']);
    expect($quotation->refresh()->discount)->toBe('0.00');
});

test('a quotation is withdrawn before the owner decides, and sent again', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);

    $this->actingAs($this->paolo)->post(route('sales.quotations.withdraw', [$this->inquiry, 1]));
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Negotiation)
        ->and($quotation->refresh()->state())->toBe(QuotationState::Withdrawn);

    ($this->save)(['submit' => '1'])->assertSessionHasNoErrors();
    expect($quotation->refresh()->unsetRelations()->state())->toBe(QuotationState::Waiting)
        ->and($quotation->letters()->count())->toBe(1);
});

test('the owner returns it with a reason, and Sales corrects the same revision', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);

    expect(fn () => $this->quotations->decide($quotation, $this->rafael, QuotationDecision::Returned))->toThrow(ActionBlocked::class);
    $this->quotations->decide($quotation, $this->rafael, QuotationDecision::Returned, 'The discount is too high.');

    $this->actingAs($this->paolo)->get(route('sales.quotations.edit', [$this->inquiry, 1]))->assertInertia(fn (Assert $page) => $page
        ->where('quotation.editable', true)->where('quotation.returned.reason', 'The discount is too high.'));
    expect($this->paolo->notifications()->where('type', 'quotation.returned')->count())->toBe(1);
});

test('the client gets an approved quotation, and their changes start the next revision', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $this->quotations->decide($quotation, $this->rafael, QuotationDecision::Approved);

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Quoted)
        ->and($this->inquiry->conversation->messages()->whereHas('card')->count())->toBe(1)
        ->and($this->inquiry->client->user->notifications()->where('type', 'quotation.ready')->count())->toBe(1);

    $this->quotations->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Changes, 'Add a waterfall side.');
    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::ForRevision);

    $this->actingAs($this->paolo)->post(route('sales.quotations.store', $this->inquiry))->assertRedirect(route('sales.quotations.edit', [$this->inquiry, 2]));
    expect($this->inquiry->quotations()->firstWhere('revision', 2)->items()->sole()->unit_price)->toBe('18500.00')
        ->and($this->inquiry->quotations()->firstWhere('revision', 2)->paymentSteps()->pluck('value')->all())->toBe(['50.00', null]);

    // The first one stays with the client until the owner approves the second.
    $second = $this->inquiry->quotations()->firstWhere('revision', 2);
    $this->quotations->submit($second, $this->paolo);
    expect($quotation->refresh()->unsetRelations()->state())->toBe(QuotationState::ChangesAsked);
    $this->quotations->decide($second, $this->rafael, QuotationDecision::Approved);
    expect($quotation->refresh()->unsetRelations()->state())->toBe(QuotationState::Replaced);
});

test('declining the quotation cancels the inquiry and tells everyone on it', function () {
    $marketing = $this->inquiry->client->lead->owner;
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $quotations = app(QuotationService::class);
    $quotations->decide($quotation, $this->rafael, QuotationDecision::Approved);
    $quotations->respond($quotation->refresh(), $this->inquiry->client->user, QuotationResponseDecision::Declined, 'Over our budget');

    expect($this->inquiry->refresh()->status)->toBe(InquiryStatus::Cancelled);

    foreach ([$marketing, $this->paolo, $this->inquiry->assigned(Role::Draftsman), $this->inquiry->client->user] as $person) {
        expect($person->notifications()->where('type', 'inquiry.cancelled')->count())->toBe(1);
    }

    expect($this->paolo->notifications()->where('type', 'quotation.client_declined')->count())->toBe(1);
});

test('a revision after the client approved needs a reason', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $this->quotations->decide($quotation, $this->rafael, QuotationDecision::Approved);
    $this->quotations->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved);

    $this->actingAs($this->paolo)->post(route('sales.quotations.store', $this->inquiry));
    expect($this->inquiry->quotations()->count())->toBe(1);

    $this->post(route('sales.quotations.store', $this->inquiry), ['reason' => 'The client wants a thicker slab.']);
    expect($this->inquiry->quotations()->count())->toBe(2);
});

test('an expired quotation can no longer be accepted', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);
    $this->quotations->decide($quotation, $this->rafael, QuotationDecision::Approved);
    $this->travel(31)->days();

    expect($quotation->refresh()->state())->toBe(QuotationState::Expired)
        ->and(fn () => $this->quotations->respond($quotation, $this->inquiry->client->user, QuotationResponseDecision::Approved))->toThrow(ActionBlocked::class);
});

test('a finished file can be sent instead, with its total', function () {
    $this->quotations->open($this->inquiry, $this->paolo);
    $upload = ['source' => 'upload', 'submit' => '1', 'items' => []];

    ($this->save)($upload)->assertSessionHasErrors('total');
    ($this->save)([...$upload, 'total' => '98000'])->assertSessionHasErrors('letter');
    ($this->save)([...$upload, 'total' => '98000', 'letter' => UploadedFile::fake()->create('final.pdf', 80, 'application/pdf')])->assertSessionHasNoErrors();

    $quotation = $this->inquiry->quotations()->with('letters')->sole();
    expect($quotation->total)->toBe('98000.00')->and($quotation->letters->sole()->original_name)->toBe('final.pdf');
});

test('drawings and letters open only for those on the inquiry', function () {
    $quotation = $this->quotations->open($this->inquiry, $this->paolo);
    $this->actingAs($this->paolo)->post(route('sales.quotations.drawings.store', [$this->inquiry, 1]), ['files' => [UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
    $drawing = $quotation->drawings()->sole();
    $url = PrivateFiles::present($drawing)['url'];

    $this->get($url)->assertOk();
    $this->get(route('sales.quotations.letter', [$this->inquiry, 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $stranger = staff(Role::Sales);
    $this->actingAs($stranger)->get($url)->assertForbidden();
    $this->get(route('sales.quotations.letter', [$this->inquiry, 1]))->assertForbidden();
    $this->get(route('sales.quotations.edit', [$this->inquiry, 1]))->assertForbidden();
    $this->delete(route('sales.quotations.drawings.destroy', [$this->inquiry, 1, $drawing]))->assertForbidden();

    $this->actingAs($this->paolo)->delete(route('sales.quotations.drawings.destroy', [$this->inquiry, 1, $drawing]));
    expect($quotation->drawings()->count())->toBe(0);
});

test('a line cannot point to a project of another inquiry', function () {
    $other = qualifiedFor($this->paolo, 'Marco Reyes');
    $this->quotations->open($this->inquiry, $this->paolo);

    ($this->save)(['items' => pricingOf($other)['items']])->assertSessionHasErrors('items.0.inquiry_project_id');
});
