<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\PaymentStepType;
use App\Enums\PropertyType;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationSource;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\Ph\PhBarangay;
use App\Models\Ph\PhCity;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Service;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\ConversationService;
use App\Services\InquiryService;
use App\Services\LeadService;
use App\Services\QuotationService;
use App\Services\ShowroomBookingService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Quotations, site visits and group chats for Paolo Santiago (sales@example.com),
 * and what waits for the owner (owner@example.com), on top of the Marketing demo data. Everything goes through the real services,
 * on the day it would have happened, so the histories are complete. Only for a
 * local computer, where `--seed` adds it.
 */
class SalesDemoSeeder extends Seeder
{
    private User $bea;

    protected User $paolo;

    protected User $kim;

    private User $lea;

    protected User $owner;

    public function __construct(
        private readonly LeadService $leads,
        protected readonly InquiryService $inquiries,
        protected readonly QuotationService $quotations,
        private readonly SiteVisitService $siteVisits,
        private readonly ShowroomBookingService $showroom,
        private readonly ConversationService $chats,
    ) {}

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The demo data is only for a local computer.');
        }

        // Nothing leaves this computer, and nothing waits for a worker.
        config(['mail.default' => 'array', 'queue.default' => 'sync', 'broadcasting.default' => 'null']);

        $this->call([RolePermissionSeeder::class, QuestionSeeder::class, QuotationTermSeeder::class, MarketingDemoSeeder::class]);

        $staff = User::query()->whereIn('email', array_column(StaffSeeder::STAFF, 1))->get()->keyBy('name');
        $this->bea = $staff['Bea Navarro'];
        $this->paolo = $staff['Paolo Santiago'];
        $this->lea = $staff['Lea Gomez'];
        $this->kim = $staff['Kim Abad'];
        $this->owner = $staff['Rafael Lim'];

        // Not one transaction: each notice is sent when its own step commits, at the time of that step.
        if ($this->isNew('Hana Cordero')) {
            $this->fromMarketing();
            $this->negotiations();
            $this->showroomVisits();
        }

        if ($this->isNew('Lorna Aquino')) {
            $this->forTheOwner();
            $this->lostLeads();
        }

        DB::table('notifications')->whereNull('read_at')->where('created_at', '<', now()->subDays(2))->update(['read_at' => now()]);
    }

    /** Each part is added once, also to a computer that got the others earlier. */
    protected function isNew(string $client): bool
    {
        return Client::query()->where('full_name', $client)->doesntExist();
    }

    /** Quotations of another sales person that wait for the owner, on top of Paolo's. */
    private function forTheOwner(): void
    {
        $lorna = $this->qualified('Lorna Aquino', '09175550301', ['Clinic counter', 'Waiting area wall'], 9, PropertyType::Commercial, sales: $this->kim);
        $this->quote($lorna, 1, [[0, 'Glacier White', '70 × 300 cm, 20 mm', 'sqm', 2.1, 14900], [1, 'Glacier White', '240 × 300 cm, 12 mm', 'sqm', 7.2, 12600]], ['delivery' => 7500, 'installation' => 38000]);

        $rico = $this->qualified('Rico Valdez', '09185550302', ['Fireplace surround'], 13, sales: $this->kim);
        $first = $this->quote($rico, 6, [[0, 'Veymont Green', '150 × 240 cm, 20 mm', 'sqm', 3.6, 19800]], ['discount' => 12, 'delivery' => 5500]);
        $this->decide($first, QuotationDecision::Returned, 5, 'Please lower the discount and add the installation.');
        $this->quote($rico, 2, [[0, 'Veymont Green', '150 × 240 cm, 20 mm', 'sqm', 3.6, 19800, 30]], ['discount' => 5, 'delivery' => 5500, 'installation' => 18000, 'owner_note' => 'The discount is 5% now, and the installation is in.']);
    }

    /** Leads that went no further, for the reports. */
    private function lostLeads(): void
    {
        foreach ([
            ['Tina Go', '09175550311', 'Price', 48, true],
            ['Noel Ramirez', '09185550312', 'Price', 31, false],
            ['Carla Bueno', '09195550313', 'Chose another supplier', 27, true],
            ['Allan Cruz', '09205550314', 'Project postponed', 16, false],
            ['Mia Tan', '09175550315', 'No reply', 11, true],
        ] as [$name, $phone, $reason, $daysAgo, $account]) {
            $client = $this->client($name, $phone, $daysAgo, $account);
            $inquiry = $this->on($daysAgo, '10:00', fn (): Inquiry => $this->inquiries->create($client, $client->user ?? $this->bea, [
                'source' => ($account ? LeadSource::Form : LeadSource::Phone)->value,
                'property_type' => PropertyType::Residential->value,
                'delivery_method' => DeliveryMethod::Pickup->value,
                'projects' => [[
                    'name' => 'Kitchen counter',
                    'service_id' => Service::query()->where('slug', 'slab-supply-and-installation')->value('id'),
                    'application_id' => Service::query()->where('slug', 'wall-cladding')->value('id'),
                    'wants_stone_advice' => true,
                ]],
            ]));
            $this->on($daysAgo - 4, '15:00', fn () => $this->leads->markLost($inquiry, $this->bea, $reason));
        }
    }

    /** The inquiries Marketing's demo data already gave Paolo, now with what led to their status. */
    private function fromMarketing(): void
    {
        $andrea = $this->reopen('Andrea Villanueva', InquiryStatus::ForApproval, 14);

        if ($andrea !== null) {
            $this->stone($andrea, 'La Luz', 60, 320);
            $visit = $this->siteVisit($andrea, 12, '09:30', 10, SiteVisitDecision::Confirmed, visited: true);
            $this->say($andrea, $andrea->client->user, 'The white one, please. My husband liked it too.', 9, '14:05');
            $this->say($andrea, $this->lea, 'I measured the kitchen. The counter is 3.2 meters, and the island is 2.1 by 0.9.', 9, '15:20');

            $first = $this->quote($andrea, 8, [
                [0, 'La Luz', '60 × 320 cm, 20 mm', 'sqm', 1.92, 18500],
                [0, 'Undermount sink cut-out', null, 'pc', 1, 4500],
                [1, 'La Luz', '90 × 210 cm, 20 mm', 'sqm', 1.89, 18500],
                [2, 'La Luz', '60 × 320 cm, 12 mm', 'sqm', 1.92, 15800],
            ], ['discount' => 5, 'delivery' => 6500, 'installation' => 28000]);
            $this->decide($first, QuotationDecision::Approved, 7);
            $this->answer($first, QuotationResponseDecision::Changes, 6, 'Please add a waterfall side to the island.');

            $this->quote($andrea, 0, [
                [0, 'La Luz', '60 × 320 cm, 20 mm', 'sqm', 1.92, 18500],
                [0, 'Undermount sink cut-out', null, 'pc', 1, 4500],
                [1, 'La Luz', '90 × 210 cm, 20 mm, with a waterfall side', 'sqm', 2.7, 18500],
                [2, 'La Luz', '60 × 320 cm, 12 mm', 'sqm', 1.92, 15800, 21],
            ], ['discount' => 5, 'delivery' => 6500, 'installation' => 32000, 'owner_note' => 'The waterfall side is new. Everything else is the same as R1.']);
        }

        $nathan = $this->reopen('Nathan Vera', InquiryStatus::Quoted, 15);

        if ($nathan !== null) {
            $this->decide($this->quote($nathan, 5, [[0, 'Imperial Gold', '65 × 280 cm, 20 mm', 'sqm', 1.82, 24800]], ['delivery' => 5500, 'installation' => 15000]), QuotationDecision::Approved, 4);
            $this->say($nathan, $nathan->client->user, 'Thank you. I will read it tonight.', 3, '17:40');
        }

        $karen = $this->reopen('Karen Dizon', InquiryStatus::AwaitingPayment, 17);

        if ($karen !== null) {
            $this->siteVisit($karen, 14, '13:00', 12, SiteVisitDecision::Confirmed, visited: true);
            $this->accepted($karen, 9, [[0, 'Bellagio Amber', '240 × 120 cm, 20 mm', 'sqm', 2.88, 21500]], ['delivery' => 5500, 'installation' => 19500]);
        }

        // The statuses after the payment belong to later features, so they are set as those will.
        foreach ([
            ['Marco Reyes', InquiryStatus::PartiallyPaid, 33, 26, 'Palazza Bianco', 18.4, 12800],
            ['Victor Chua', InquiryStatus::Production, 39, 33, 'Veymont Green', 24, 9800],
            ['Joy Mendoza', InquiryStatus::ForDelivery, 42, 36, 'Arctic Pink', 1.2, 26500],
            ['Paula Santos', InquiryStatus::Sourcing, 45, 38, 'Salmon Pink', 8.6, 14200],
            ['Leo Bautista', InquiryStatus::Completed, 78, 70, 'Glacier White', 32, 8900],
            ['Rina Flores', InquiryStatus::Completed, 93, 85, 'Follaje Rosa II', 2.2, 28400],
        ] as [$name, $status, $qualified, $quoted, $stone, $area, $price]) {
            $inquiry = $this->reopen($name, $status, $qualified);

            if ($inquiry === null) {
                continue;
            }

            $lines = array_map(fn (int $index): array => [$index, $stone, null, 'sqm', $area, $price], range(0, $inquiry->projects->count() - 1));
            $this->accepted($inquiry, $quoted, $lines, ['delivery' => 8500]);
            $this->on($quoted - 4, '10:00', fn () => $this->inquiries->changeStatus($inquiry->refresh(), $status === InquiryStatus::Completed ? InquiryStatus::FullyPaid : InquiryStatus::PartiallyPaid, null));

            if ($status !== InquiryStatus::PartiallyPaid) {
                $this->on($quoted - 4, '11:00', fn () => $this->inquiries->changeStatus($inquiry->refresh(), $status, null));
            }
        }

        $tessa = $this->reopen('Tessa Lim', InquiryStatus::Negotiation, 36);

        if ($tessa !== null) {
            $this->siteVisit($tessa, -2, '10:00', 1);
            $asked = $this->say($tessa, $tessa->client->user, 'Is the marble safe for a bathroom that gets wet every day?', 1, '10:12');
            $this->say($tessa, $this->paolo, 'Yes, once it is sealed. We seal it again every two years.', 1, '10:30', $asked);
            $this->say($tessa, $tessa->client->user, 'Good. Friday morning works for the visit.', 0, '08:15');
        }
    }

    /** New inquiries, each at a step of the negotiation that waits for something else. */
    private function negotiations(): void
    {
        $hana = $this->qualified('Hana Cordero', '09175550201', ['Master bath vanity'], 12);
        $this->siteVisit($hana, 6, '14:00', 8, SiteVisitDecision::Confirmed, visited: true);
        $this->on(1, '16:00', function () use ($hana): void {
            $draft = $this->quotations->open($hana, $this->paolo);
            $this->quotations->save($draft, $this->paolo, $this->pricing($draft, [[0, 'Ora Luz', '55 × 180 cm, 20 mm', 'sqm', 0.99, 23400], [0, 'Basin cut-outs', null, 'pc', 2, 3500]]));
        });

        $miguel = $this->qualified('Miguel Torres', '09185550202', ['Reception counter', 'Feature wall'], 18, PropertyType::Commercial);
        $sent = $this->quote($miguel, 7, [[0, 'Piazza Royale', '80 × 360 cm, 20 mm', 'sqm', 2.88, 22600], [1, 'Piazza Royale', '300 × 270 cm, 12 mm', 'sqm', 8.1, 19200]], ['delivery' => 7500, 'installation' => 46000]);
        $this->decide($sent, QuotationDecision::Approved, 6);
        $this->answer($sent, QuotationResponseDecision::Changes, 2, 'The wall goes up to 3 meters now. Can you also quote a matte finish?');

        $bianca = $this->qualified('Bianca Salazar', '09195550203', ['Kitchen island'], 9);
        $returned = $this->quote($bianca, 2, [[0, 'Volere II', '100 × 240 cm, 20 mm', 'sqm', 2.4, 16800]], ['discount' => 15]);
        $this->decide($returned, QuotationDecision::Returned, 1, 'The discount is too high, and the delivery is missing.');

        $oscar = $this->qualified('Oscar Medina', '09205550204', ['Stair risers'], 25);
        $this->on(11, '09:00', fn () => $this->inquiries->hold($oscar, $this->paolo, 'The client is away until next month.'));

        $gina = $this->qualified('Gina Robles', '09175550205', ['Bar counter'], 8);
        $this->siteVisit($gina, 1, '15:00', 4, SiteVisitDecision::Confirmed);

        $ernesto = $this->qualified('Ernesto Pineda', '09185550206', ['Memorial wall'], 10, account: false);
        $this->on(8, '10:40', fn () => $this->inquiries->addNote($ernesto, $this->paolo, 'Called. Wants a dark stone with the names engraved. Will send the list of names.'));
        $this->siteVisit($ernesto, -4, '09:00', 2, SiteVisitDecision::AnotherDate, reason: 'We are out of town that week. The week after is fine.');
    }

    /** One visit to answer, and one that already started. */
    private function showroomVisits(): void
    {
        $lead = $this->client('Dana Ilagan', '09195550207', 3)->lead;

        if ($lead !== null) {
            $startsAt = $this->time(-5, '16:00');
            $visit = $this->on(2, '11:00', fn (): ShowroomBooking => $this->showroom->book($lead, $this->bea, $startsAt, 'Dark stones for a bar.'));
            $this->on(1, '09:20', fn () => $this->showroom->assign($visit, $this->bea, $this->paolo));
        }

        $lead = $this->client('Felix Arroyo', '09205550208', 6)->lead;

        if ($lead !== null) {
            $startsAt = $this->time(1, '13:30');
            $visit = $this->on(5, '11:00', fn (): ShowroomBooking => $this->showroom->book($lead, $this->bea, $startsAt, null));
            $this->on(4, '09:20', fn () => $this->showroom->assign($visit, $this->bea, $this->paolo));
            $this->on(4, '10:05', fn () => $this->showroom->approve($visit, $this->paolo));
            assert($visit->refresh()->status === BookingStatus::Confirmed);
        }
    }

    /**
     * Takes an inquiry of the Marketing demo data back to the day it was
     * qualified. Null when someone has already worked on it.
     */
    private function reopen(string $client, InquiryStatus $status, int $qualifiedDaysAgo): ?Inquiry
    {
        $inquiry = Inquiry::query()
            ->whereHas('client', fn ($query) => $query->where('full_name', $client))
            ->where('status', $status)
            ->whereHas('staff', fn ($row) => $row->where('user_id', $this->paolo->id))
            ->whereDoesntHave('quotations')
            ->with(['client.user', 'projects.service', 'projects.application'])
            ->first();

        if ($inquiry === null) {
            return null;
        }

        $inquiry->statusHistory()->whereNotIn('status', [InquiryStatus::Pending, InquiryStatus::Negotiation])->delete();
        $inquiry->update(['status' => InquiryStatus::Negotiation]);
        $this->on($qualifiedDaysAgo, '09:00', fn () => $this->chats->inquiryChat($inquiry, $this->bea, $this->paolo, $this->lea));

        return $inquiry->refresh();
    }

    /** @param  list<string>  $projects */
    protected function qualified(string $name, string $phone, array $projects, int $daysAgo, PropertyType $property = PropertyType::Residential, bool $account = true, ?User $sales = null): Inquiry
    {
        $client = $this->client($name, $phone, $daysAgo + 1, $account);
        $barangay = PhBarangay::query()->where('city_code', PhCity::query()->where('search_name', 'pasig')->value('code'))->orderBy('code')->first();

        $inquiry = $this->on($daysAgo + 1, '10:00', fn (): Inquiry => $this->inquiries->create($client, $client->user ?? $this->bea, [
            'source' => ($account ? LeadSource::Form : LeadSource::Phone)->value,
            'property_type' => $property->value,
            // Installed, so it asks no delivery method.
            'delivery_method' => null,
            'target_date' => now()->addDays(75)->format('Y-m-d'),
            'address' => $barangay === null ? null : [
                'barangay_code' => $barangay->code,
                'house_number' => '27',
                'street' => 'Sampaguita Street',
                'contact_name' => $name,
                'contact_phone' => $phone,
            ],
            'projects' => array_map(fn (string $project): array => [
                'name' => $project,
                'service_id' => Service::query()->where('slug', 'slab-supply-and-installation')->value('id'),
                'application_id' => Service::query()->where('slug', 'wall-cladding')->value('id'),
                'wants_stone_advice' => true,
            ], $projects),
        ]));
        $this->on($daysAgo, '09:00', fn () => $this->leads->qualify($inquiry, $this->bea, $sales ?? $this->paolo, $this->lea));

        return $inquiry->refresh();
    }

    /** A client with a lead that Bea owns. */
    private function client(string $name, string $phone, int $daysAgo, bool $account = true): Client
    {
        return $this->on($daysAgo, '08:30', function () use ($name, $phone, $account): Client {
            $user = $account ? User::factory()->create(['name' => $name, 'email' => str($name)->slug('.').'@example.com']) : null;
            $client = Client::create(['user_id' => $user?->id, 'full_name' => $name, 'created_by' => $account ? null : $this->bea->id]);
            $client->contacts()->create(['type' => ContactType::Phone, 'value' => $phone]);
            $client->lead()->create(['owner_id' => $this->bea->id, 'source' => $account ? LeadSource::Form : LeadSource::Phone, 'claimed_at' => now()]);

            return $client->load(['user', 'lead.client', 'lead.owner']);
        });
    }

    private function stone(Inquiry $inquiry, string $name, int $width, int $length): void
    {
        $product = Product::query()->firstWhere('name', $name);

        if ($product !== null) {
            $inquiry->projects->firstOrFail()->items()->create(['product_id' => $product->id, 'width' => $width, 'length' => $length, 'size_unit' => 'cm', 'thickness' => 20, 'thickness_unit' => 'mm', 'quantity' => 1]);
        }
    }

    /** Booked some days ago, for a day before today, or after it when negative. */
    private function siteVisit(Inquiry $inquiry, int $daysAgo, string $time, int $bookedDaysAgo, ?SiteVisitDecision $answer = null, bool $visited = false, ?string $reason = null): SiteVisit
    {
        $bookedDaysAgo = max($bookedDaysAgo, $daysAgo + 1);
        $startsAt = $this->time($daysAgo, $time);
        $visit = $this->on($bookedDaysAgo, '09:10', fn (): SiteVisit => $this->siteVisits->book($inquiry->refresh(), $this->paolo, $startsAt, 120));

        if ($answer !== null) {
            $this->on($bookedDaysAgo, '13:45', fn () => $this->siteVisits->respond($visit, $inquiry->client->user ?? $this->bea, $answer, $reason));
        }

        if ($visited) {
            $this->on($daysAgo, '17:30', fn () => $this->siteVisits->markVisited($visit, $this->paolo));
        }

        return $visit;
    }

    /**
     * @param  list<array{0: int, 1: string, 2: string|null, 3: string, 4: int|float, 5: int, 6?: int}>  $lines
     * @param  array<string, mixed>  $more
     */
    protected function quote(Inquiry $inquiry, int $daysAgo, array $lines, array $more = []): Quotation
    {
        return $this->on($daysAgo, $daysAgo === 0 ? null : '10:30', function () use ($inquiry, $lines, $more): Quotation {
            $sales = $inquiry->assigned(Role::Sales) ?? $this->paolo;
            $quotation = $this->quotations->open($inquiry->refresh(), $sales);
            $this->quotations->save($quotation, $sales, $this->pricing($quotation, $lines, $more));
            $this->quotations->submit($quotation, $sales);

            return $quotation->refresh();
        });
    }

    /**
     * What the quotation page sends. A line is its project, item, details,
     * unit, quantity, unit price and, for a preorder, the days until it arrives.
     *
     * @param  list<array{0: int, 1: string, 2: string|null, 3: string, 4: int|float, 5: int, 6?: int}>  $lines
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    protected function pricing(Quotation $quotation, array $lines, array $more = []): array
    {
        $projects = $quotation->inquiry->projects->values();

        return [
            'source' => QuotationSource::Form->value,
            'payment_steps' => [
                ['name' => 'Initial payment', 'value_type' => PaymentStepType::Percent->value, 'value' => '50'],
                ['name' => 'After completion', 'value_type' => PaymentStepType::Percent->value, 'value' => null],
            ],
            'valid_days' => $quotation->valid_days,
            'letter_subject' => $quotation->letter_subject,
            'opening_message' => $quotation->opening_message,
            'terms' => $quotation->terms->pluck('body')->all(),
            'items' => array_map(fn (array $line): array => [
                'inquiry_project_id' => $projects[$line[0]]->id ?? null,
                'inquiry_item_id' => $quotation->items->first(fn (QuotationItem $item): bool => $item->inquiry_project_id === $projects[$line[0]]->id && $item->name === $line[1])?->inquiry_item_id,
                'name' => $line[1],
                'details' => $line[2],
                'unit' => $line[3],
                'quantity' => $line[4],
                'unit_price' => $line[5],
                'is_preorder' => isset($line[6]),
                'expected_on' => isset($line[6]) ? now()->addDays($line[6])->format('Y-m-d') : null,
            ], $lines),
            ...$more,
        ];
    }

    protected function decide(Quotation $quotation, QuotationDecision $decision, int $daysAgo, ?string $reason = null): void
    {
        $this->on($daysAgo, '09:40', fn () => $this->quotations->decide($quotation, $this->owner, $decision, $reason));
    }

    private function answer(Quotation $quotation, QuotationResponseDecision $decision, int $daysAgo, ?string $reason = null): void
    {
        $this->on($daysAgo, '18:20', fn () => $this->quotations->respond($quotation, $quotation->inquiry->client->user ?? $this->bea, $decision, $reason));
    }

    /**
     * @param  list<array{0: int, 1: string, 2: string|null, 3: string, 4: int|float, 5: int, 6?: int}>  $lines
     * @param  array<string, mixed>  $more
     */
    protected function accepted(Inquiry $inquiry, int $daysAgo, array $lines, array $more): void
    {
        $quotation = $this->quote($inquiry, $daysAgo, $lines, $more);
        $this->decide($quotation, QuotationDecision::Approved, $daysAgo - 1);
        $this->answer($quotation, QuotationResponseDecision::Approved, $daysAgo - 2);
    }

    private function say(Inquiry $inquiry, ?User $sender, string $body, int $daysAgo, string $time, ?Message $replyTo = null): ?Message
    {
        $chat = $inquiry->refresh()->conversation;

        return $sender === null || $chat === null
            ? null
            : $this->on($daysAgo, $time, fn (): Message => $this->chats->send($chat, $sender, $body, replyTo: $replyTo?->id));
    }

    protected function time(int $daysAgo, string $time): CarbonImmutable
    {
        return LocalTime::parse(LocalTime::now()->subDays($daysAgo)->format('Y-m-d'), $time);
    }

    /**
     * Does something as if it were that day. With no time, it is an hour ago.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    protected function on(int $daysAgo, ?string $time, Closure $do): mixed
    {
        $then = $time === null ? now()->subHour() : $this->time($daysAgo, $time);
        // Today's hour may not have come yet.
        Date::setTestNow($then->min(now()->subMinutes(5)));

        try {
            return $do();
        } finally {
            Date::setTestNow();
        }
    }
}
