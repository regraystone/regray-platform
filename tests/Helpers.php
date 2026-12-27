<?php

use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\LeadSource;
use App\Enums\PaymentMethod;
use App\Enums\PropertyType;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\User;
use App\Services\InquiryService;
use App\Services\LeadService;
use App\Services\PaymentService;
use App\Services\QuotationService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use Database\Factories\UserFactory;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ServiceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role as RoleModel;

/** A staff account with a role, and the roles themselves the first time. A role that needs two-factor has it on. */
function staff(Role $role, string $name = ''): User
{
    if (RoleModel::query()->doesntExist()) {
        (new RolePermissionSeeder)->run();
    }

    $user = User::factory()
        ->when($role->requiresTwoFactor(), fn (UserFactory $factory): UserFactory => $factory->withTwoFactor())
        ->create($name === '' ? [] : ['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** A client with a lead, claimed when an owner is given. */
function leadOf(?User $owner = null, string $name = 'Jonas Herrera', bool $account = true, string $phone = '09205550131', LeadSource $source = LeadSource::Chat): Lead
{
    $client = Client::create([
        'user_id' => $account ? User::factory()->create(['name' => $name])->id : null,
        'full_name' => $name,
    ]);
    $client->contacts()->create(['type' => ContactType::Phone, 'value' => ClientContact::normalize(ContactType::Phone, $phone)]);

    return $client->lead()->create([
        'owner_id' => $owner?->id,
        'source' => $source,
        'claimed_at' => $owner === null ? null : now(),
    ]);
}

/** An inquiry waiting for Marketing's decision, picked up by the client. */
function inquiryOf(Lead $lead, ?User $by = null): Inquiry
{
    if (Service::query()->doesntExist()) {
        (new ServiceSeeder)->run();
    }

    return app(InquiryService::class)->create($lead->client->load('lead.owner'), $by ?? $lead->owner ?? $lead->client->user, [
        'source' => LeadSource::Form->value,
        'property_type' => PropertyType::Residential->value,
        'delivery_method' => DeliveryMethod::Pickup->value,
        'projects' => [[
            'name' => 'Staircase',
            'service_id' => Service::query()->where('slug', 'slab-supply-only')->value('id'),
            'wants_stone_advice' => true,
        ]],
    ]);
}

/** An inquiry that Marketing has given to a sales person and a draftsman. */
function qualifiedFor(User $sales, string $name = 'Andrea Villanueva', bool $account = true, ?User $draftsman = null, ?User $marketing = null): Inquiry
{
    $marketing ??= staff(Role::Marketing, 'Bea Navarro');
    $phone = '0917'.fake()->unique()->numerify('#######');
    $inquiry = inquiryOf(leadOf($marketing, $name, $account, $phone));
    app(LeadService::class)->qualify($inquiry, $marketing, $sales, $draftsman ?? staff(Role::Draftsman, 'Lea Gomez'));

    return $inquiry->refresh();
}

/** Gives the inquiry a site in Pasig, so a visit can be booked. */
function withAddress(Inquiry $inquiry): Inquiry
{
    DB::table('ph_regions')->insertOrIgnore(['code' => '130000000', 'name' => 'National Capital Region', 'designation' => 'NCR', 'search_name' => 'national capital region']);
    DB::table('ph_cities')->insertOrIgnore(['code' => '137403000', 'name' => 'City of Pasig', 'search_name' => 'pasig', 'region_code' => '130000000', 'province_code' => null, 'is_city' => true]);
    DB::table('ph_barangays')->insertOrIgnore(['code' => '137403001', 'name' => 'Bagong Ilog', 'search_name' => 'bagong ilog', 'city_code' => '137403000']);
    $inquiry->update(['delivery_method' => DeliveryMethod::Delivery]);
    $inquiry->address()->create(['barangay_code' => '137403001', 'street' => 'Mabini Street']);

    return $inquiry->refresh();
}

/**
 * What the quotation page sends, with one priced line for each project.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function pricingOf(Inquiry $inquiry, array $changes = []): array
{
    return [
        'source' => 'form',
        'items' => $inquiry->projects->map(fn ($project): array => [
            'inquiry_project_id' => $project->id,
            'name' => 'Imperial Gold',
            'details' => '60 × 320 cm',
            'unit' => 'sqm',
            'quantity' => '1.92',
            'unit_price' => '18500',
        ])->all(),
        'payment_steps' => [
            ['name' => 'Initial payment', 'value_type' => 'percent', 'value' => '50'],
            ['name' => 'After completion', 'value_type' => 'percent', 'value' => null],
        ],
        'valid_days' => '30',
        'terms' => ['Delivery time is 30 to 45 days.'],
        ...$changes,
    ];
}

/** A quotation that waits for the owner. */
function submittedFor(Inquiry $inquiry, User $sales): Quotation
{
    $quotations = app(QuotationService::class);
    $quotation = $quotations->open($inquiry, $sales);
    $quotations->save($quotation, $sales, pricingOf($inquiry));
    $quotations->submit($quotation, $sales);

    return $quotation->refresh();
}

/**
 * A quotation that the owner and the client approved: ₱39,782.40, with half of
 * it as the initial payment. Changes make the next revision.
 *
 * @param  array<string, mixed>  $changes
 */
function acceptedFor(Inquiry $inquiry, User $sales, array $changes = []): Quotation
{
    $quotations = app(QuotationService::class);
    $quotation = offeredFor($inquiry, $sales, $changes);
    $quotations->respond($quotation, $inquiry->client->user ?? $sales, QuotationResponseDecision::Approved);
    $inquiry->refresh();

    return $quotation->refresh();
}

/**
 * One that the owner approved and the client has not answered.
 *
 * @param  array<string, mixed>  $changes
 */
function offeredFor(Inquiry $inquiry, User $sales, array $changes = []): Quotation
{
    $quotations = app(QuotationService::class);
    $quotation = $quotations->open($inquiry, $sales, 'The client changed the design.');
    $quotations->save($quotation, $sales, pricingOf($inquiry, $changes));
    $quotations->submit($quotation, $sales);
    $quotations->decide($quotation, User::role(Role::Owner->value)->first() ?? staff(Role::Owner), QuotationDecision::Approved);
    $inquiry->refresh();

    return $quotation->refresh();
}

/** One line at this price, before VAT. */
function lineAt(Inquiry $inquiry, string $price): array
{
    return [['inquiry_project_id' => $inquiry->projects->first()->id, 'name' => 'Imperial Gold', 'unit' => 'lot', 'quantity' => '1', 'unit_price' => $price]];
}

/** Money the client paid in person for what they were asked for. */
function paidBy(Inquiry $inquiry, User $accounting, ?int $amount = null, PaymentMethod $method = PaymentMethod::BankTransfer): Payment
{
    $payments = app(PaymentService::class);
    $ledger = PaymentLedger::of($inquiry->refresh());
    $request = $ledger->request ?? $payments->request($inquiry, $accounting);

    return $payments->record($request, $accounting, [
        'method' => $method,
        'amount' => $amount ?? Money::centavos($request->amount),
        'reference_number' => 'TRF-88213',
        'received_on' => LocalTime::now()->format('Y-m-d'),
        'invoice' => UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'),
        'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
    ]);
}

/**
 * The chats a staff member's inbox lists.
 *
 * @param  array<string, mixed>  $query
 * @return list<int>
 */
function inboxChats(User $user, array $query = []): array
{
    $groups = test()->actingAs($user)->get(route('staff.inbox', $query))->assertOk()->inertiaProps('groups');

    return collect($groups)->flatten(1)->pluck('id')->all();
}

/** The Supply Operations demo data puts copies of its photos on the real public disk. */
function clearStockPhotos(): void
{
    Storage::disk('public')->delete(File::query()->where('disk', 'public')->where('path', 'like', 'stock/%')->pluck('path')->all());
}
