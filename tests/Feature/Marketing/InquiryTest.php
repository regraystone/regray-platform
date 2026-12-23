<?php

use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\Service;
use App\Services\LeadService;
use Database\Seeders\ServiceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    (new ServiceSeeder)->run();

    DB::table('ph_regions')->insert(['code' => '130000000', 'name' => 'National Capital Region', 'designation' => 'NCR', 'search_name' => 'national capital region']);
    DB::table('ph_cities')->insert([
        ['code' => '137602000', 'name' => 'City of Makati', 'search_name' => 'makati', 'region_code' => '130000000', 'province_code' => null, 'is_city' => true],
        ['code' => '137403000', 'name' => 'City of Pasig', 'search_name' => 'pasig', 'region_code' => '130000000', 'province_code' => null, 'is_city' => true],
    ]);
    DB::table('ph_barangays')->insert([
        ['code' => '137602002', 'name' => 'Bel-Air', 'search_name' => 'bel air', 'city_code' => '137602000'],
        ['code' => '137602003', 'name' => 'Poblacion', 'search_name' => '', 'city_code' => '137602000'],
    ]);
    DB::table('ph_postal_codes')->insert([['postal_code' => '1209', 'city_code' => '137602000']]);

    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->service = fn (string $slug): int => (int) Service::query()->where('slug', $slug)->value('id');
    $this->form = fn (array $changes = []): array => [
        'client_id' => leadOf($this->bea, 'Ramil Ong', phone: '09175550126')->client_id,
        'source' => 'phone',
        'property_type' => 'commercial',
        'delivery_method' => 'delivery',
        'target_date' => now()->addWeek()->format('Y-m-d'),
        'address' => ['barangay_code' => '137602002', 'postal_code' => '1209', 'street' => 'Jupiter Street', 'contact_name' => 'Ramil Ong', 'contact_phone' => '0917 555 0126'],
        'projects' => [[
            'name' => 'Office pantry counter',
            'service_id' => ($this->service)('slab-supply-only'),
            'brand_no_preference' => '1',
            'wants_stone_advice' => '1',
            'notes' => 'Easy to clean.',
        ]],
        ...$changes,
    ];
});

test('an inquiry is recorded for a client, with its files kept private', function () {
    Storage::fake('local');
    $form = ($this->form)();
    $form['projects'][0]['files'] = [UploadedFile::fake()->create('plan.pdf', 200, 'application/pdf')];

    $this->actingAs($this->bea)->post(route('marketing.inquiries.store'), $form)->assertSessionHasNoErrors();

    $inquiry = Inquiry::query()->with(['projects.files', 'address.barangay'])->sole();
    $file = $inquiry->projects->first()->files->first();

    expect($inquiry)->status->toBe(InquiryStatus::Pending)->created_by->toBe($this->bea->id)
        ->and($inquiry->address->barangay->name)->toBe('Bel-Air')
        ->and($inquiry->title())->toBe('Office pantry counter')
        ->and($file->original_name)->toBe('plan.pdf');
    Storage::disk('local')->assertExists($file->path);

    // The page shows it, and its link opens only for staff who may see the inquiry.
    $url = '';
    $this->get(route('marketing.inquiries.show', $inquiry))->assertInertia(function (Assert $page) use (&$url) {
        $page->where('inquiry.can_qualify', true)->where('mine', true);
        $url = $page->toArray()['props']['inquiry']['projects'][0]['files'][0]['url'];
    });

    $this->get($url)->assertOk();
    $this->get(strtok($url, '?'))->assertForbidden();
    $this->actingAs(staff(Role::Marketing))->get($url)->assertForbidden();
});

test('a delivery needs an address, and a pickup does not', function () {
    $this->actingAs($this->bea)->post(route('marketing.inquiries.store'), ($this->form)(['address' => ['barangay_code' => '', 'street' => '']]))
        ->assertSessionHasErrors(['address.barangay_code', 'address.street']);

    $this->post(route('marketing.inquiries.store'), [...($this->form)(), 'delivery_method' => 'pickup', 'address' => ['barangay_code' => '', 'street' => '']])
        ->assertSessionHasNoErrors();

    expect(Inquiry::query()->sole())->delivery_method->toBe(DeliveryMethod::Pickup)->address->toBeNull();
});

test('a project needs what its service asks for', function () {
    $form = ($this->form)(['projects' => [
        ['name' => 'Counter', 'service_id' => ($this->service)('slab-supply-only')],
        ['name' => 'Lobby', 'service_id' => Service::query()->where('has_applications', true)->value('id'), 'wants_stone_advice' => '1'],
    ]]);

    $this->actingAs($this->bea)->post(route('marketing.inquiries.store'), $form)
        ->assertSessionHasErrors(['projects.0.items', 'projects.1.application_id']);
});

test('an inquiry has one to five projects, and only drawings, photos and PDFs', function () {
    $project = ($this->form)()['projects'][0];

    $this->actingAs($this->bea)->post(route('marketing.inquiries.store'), ($this->form)(['projects' => []]))->assertSessionHasErrors('projects');
    $this->post(route('marketing.inquiries.store'), ($this->form)(['projects' => array_fill(0, 6, $project)]))->assertSessionHasErrors('projects');
    $this->post(route('marketing.inquiries.store'), ($this->form)(['projects' => [[...$project, 'files' => [UploadedFile::fake()->create('run.exe', 10)]]]]))
        ->assertSessionHasErrors('projects.0.files.0');
});

test('only the lead owner records for a client', function () {
    $form = ($this->form)();

    $this->actingAs(staff(Role::Marketing))->post(route('marketing.inquiries.store'), $form)->assertForbidden();
    $this->get(route('marketing.inquiries.create', ['client' => $form['client_id']]))->assertForbidden();
});

test('a new inquiry opens a decided lead again for the same owner', function () {
    $form = ($this->form)();
    $this->actingAs($this->bea)->post(route('marketing.inquiries.store'), $form);
    $first = Inquiry::query()->sole();
    app(LeadService::class)->markLost($first, $this->bea, 'No reply.');

    $this->post(route('marketing.inquiries.store'), $form)->assertSessionHasNoErrors();

    expect($first->lead->refresh())->status()->toBe(LeadStatus::Claimed)->owner_id->toBe($this->bea->id);
});

test('the list shows the user’s own open inquiries, by search and status', function () {
    $mine = inquiryOf(leadOf($this->bea, 'Elena Cruz', phone: '09175550119'));
    $lost = inquiryOf(leadOf($this->bea, 'Pia Lorenzo', phone: '09175550120'));
    app(LeadService::class)->markLost($lost, $this->bea, 'No reply.');
    inquiryOf(leadOf(staff(Role::Marketing), 'Someone Else', phone: '09175550121'));
    $free = inquiryOf(leadOf(null, 'Mira Castillo', phone: '09175550122'));

    $open = fn (array $query) => $this->actingAs($this->bea)->get(route('marketing.inquiries', $query));

    $open([])->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)->where('inquiries.0.reference', $mine->reference)
        ->where('inquiries.0.can_qualify', true)->where('inquiries.0.can_edit', true)->where('inquiries.0.client_id', $mine->client_id)
        ->has('unclaimed', 1)->where('unclaimed.0.reference', $free->reference));
    $open(['status' => 'cancelled'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 1)->where('inquiries.0.reference', $lost->reference)
        ->where('inquiries.0.can_qualify', false)->where('inquiries.0.can_edit', false));
    $open(['q' => 'elena'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 1));
    $open(['q' => '100%'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));
    $open(['status' => 'quoted'])->assertInertia(fn (Assert $page) => $page->has('inquiries', 0));
});

test('the list opens one page at a time', function () {
    $lead = leadOf($this->bea, 'Elena Cruz', phone: '09175550119');
    $references = collect(range(1, 11))->map(fn () => inquiryOf($lead)->reference);

    $this->actingAs($this->bea)->get(route('marketing.inquiries', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)->where('inquiries.0.reference', $references->first())
        ->where('paging', ['page' => 2, 'last' => 2, 'from' => 11, 'to' => 11, 'total' => 11]));

    $this->get(route('marketing.inquiries', ['sort' => 'oldest']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.sort', 'oldest')->where('inquiries.0.reference', $references->first())
        ->missing('salesPeople'));
});

test('an inquiry of another owner does not open', function () {
    $inquiry = inquiryOf(leadOf(staff(Role::Marketing)));

    $this->actingAs($this->bea)->get(route('marketing.inquiries.show', $inquiry))->assertForbidden();
});

test('the map’s place names fill in the city and barangay', function () {
    $match = fn (array $names) => $this->actingAs($this->bea)->getJson(route('staff.places.match', ['names' => $names]))->assertOk();

    $match(['Bel-Air', 'Makati', 'Metro Manila'])
        ->assertJsonPath('city.code', '137602000')
        ->assertJsonPath('city.province', 'Metro Manila')
        ->assertJsonPath('barangay_code', '137602002')
        ->assertJsonPath('postal_codes', ['1209']);
    $match(['Somewhere', 'Makati'])->assertJsonPath('barangay_code', null);
    expect($match(['Tokyo'])->json())->toBeEmpty();

    $this->getJson(route('staff.places.cities', ['q' => 'city of mak']))->assertJsonCount(1)->assertJsonPath('0.name', 'City of Makati');
});

test('an inquiry opens with its progress, and what its windows need', function () {
    $inquiry = inquiryOf(leadOf($this->bea, 'Elena Cruz', phone: '09175550119'));
    $open = fn (array $query = []) => $this->actingAs($this->bea)->get(route('marketing.inquiries.show', [$inquiry, ...$query]));

    $open()->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'overview')->where('mine', true)->where('canEdit', true)->where('inquiry.can_qualify', true)
        ->has('progress.facts', 4)->has('booking.times')->has('booking.closed')
        ->where('progress.steps.0', ['label' => 'Qualified', 'who' => 'Bea Navarro, Marketing', 'when' => 'Now', 'state' => 'current']));
    $open(['tab' => 'projects'])->assertInertia(fn (Assert $page) => $page->where('tab', 'projects'));

    app(LeadService::class)->markLost($inquiry, $this->bea, 'No reply.');

    // A lost inquiry was never qualified.
    $open()->assertInertia(fn (Assert $page) => $page
        ->where('inquiry.can_qualify', false)->where('inquiry.lost_reason', 'No reply.')->where('canEdit', false)
        ->where('progress.steps.0.state', 'locked'));
});

test('an unclaimed inquiry opens for all Marketing, to claim only', function () {
    $inquiry = inquiryOf(leadOf(null, 'Mira Castillo', phone: '09175550122'));

    $this->actingAs($this->bea)->get(route('marketing.inquiries.show', $inquiry))->assertInertia(fn (Assert $page) => $page
        ->where('mine', false)->where('canEdit', false)->where('inquiry.lead.owner', null)
        ->where('progress.steps.0.who', 'Marketing'));
    $this->actingAs(staff(Role::Sales))->get(route('marketing.inquiries.show', $inquiry))->assertForbidden();
});
