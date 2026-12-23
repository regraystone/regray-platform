<?php

namespace Database\Seeders;

use App\Enums\BookingDecision;
use App\Enums\BookingStatus;
use App\Enums\ContactType;
use App\Enums\ConversationType;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryDecisionType;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\Ph\PhBarangay;
use App\Models\Ph\PhCity;
use App\Models\Service;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The people in the Marketing design, to try the pages with. Dates follow the
 * day it is run. Only for a local computer, where `--seed` adds it through the
 * Sales demo data.
 */
class MarketingDemoSeeder extends Seeder
{
    private User $bea;

    private User $nina;

    private User $paolo;

    private User $kim;

    private User $dino;

    private User $lea;

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The demo data is only for a local computer.');
        }

        $this->call(StaffSeeder::class);

        if (Client::query()->where('full_name', 'Elena Cruz')->exists()) {
            $this->command->info('The demo data is already there.');

            return;
        }

        $staff = User::query()->whereIn('email', array_column(StaffSeeder::STAFF, 1))->get()->keyBy('name');
        $this->bea = $staff['Bea Navarro'];
        $this->nina = $staff['Nina Valdez'];
        $this->paolo = $staff['Paolo Santiago'];
        $this->kim = $staff['Kim Abad'];
        $this->dino = $staff['Dino Reyes'];
        $this->lea = $staff['Lea Gomez'];

        DB::transaction(function (): void {
            $this->unclaimed();
            $this->claimed();
            $this->qualified();
            $this->teamChats();
        });
    }

    private function unclaimed(): void
    {
        $jonas = $this->client('Jonas Herrera', '09205550131', LeadSource::Chat, now()->subMinutes(12));
        $this->chat($jonas, [
            [$jonas->user, 'Hello. Can onyx be used for a backlit bar counter? It is for our house in Alabang.', now()->subMinutes(12)],
            [$jonas->user, 'The counter is about 3 meters long. We already have the cabinet.', now()->subMinutes(12)],
        ]);

        $mira = $this->client('Mira Castillo', '09175550177', LeadSource::Form, now()->subMinutes(48));
        $this->inquiry($mira, ['Lobby floor', 'Reception counter'], now()->subMinutes(48), InquiryStatus::Pending, LeadSource::Form, PropertyType::Commercial);

        $nico = $this->client('Nico Alvarez', '09185550164', LeadSource::Showroom, now()->subHours(3));
        $this->visit($nico, $this->day(1), '14:00', BookingStatus::Pending, notes: 'Wants to see quartzite for a kitchen.', createdAt: now()->subHours(3));

        $sofia = $this->client('Sofia Tan', '09195550148', LeadSource::Chat, now()->subHours(5));
        $this->chat($sofia, [[$sofia->user, 'Looking for a travertine dining table for six.', now()->subHours(5)]]);

        foreach ([$jonas, $mira, $nico, $sofia] as $client) {
            $this->notice($this->bea, 'lead.unclaimed', "{$client->full_name} is waiting to be claimed", 'The first to claim becomes the lead owner.', route('marketing.leads', absolute: false), $client->created_at);
        }
    }

    private function claimed(): void
    {
        $elena = $this->client('Elena Cruz', '09175550119', LeadSource::Form, now()->subDay(), now()->subHours(2));
        $this->inquiry($elena, ['Staircase', 'Landing floor'], now()->subDay(), InquiryStatus::Pending, LeadSource::Form);
        $this->chat($elena, [
            [$elena->user, 'Good afternoon. I sent the inquiry for our stairs.', now()->subHours(2)],
            [$this->bea, 'Thank you, Elena. I have it here.', now()->subMinutes(100)],
            [$elena->user, 'The stairs are 14 steps, unfinished concrete.', now()->subMinutes(45)],
            [$elena->user, 'Can you call me after 5 PM?', now()->subMinutes(40)],
        ], readUpTo: 2);

        $ramil = $this->client('Ramil Ong', '09175550126', LeadSource::Phone, now()->subDay(), now()->subDay());
        $this->inquiry($ramil, ['Office pantry counter'], now()->subDay(), InquiryStatus::Pending, LeadSource::Phone, PropertyType::Commercial);
        $this->visit($ramil, $this->day(4), '15:30', BookingStatus::AwaitingSales, $this->paolo);

        $grace = $this->client('Grace Uy', '09205550155', LeadSource::Chat, now()->subDays(4), now()->subDays(4));
        $this->visit($grace, $this->day(3), '13:00', BookingStatus::Confirmed, $this->kim);
        $this->chat($grace, [
            [$grace->user, 'I would like to see marble for a bathroom.', now()->subDays(4)],
            [$this->bea, 'We can show you some at the showroom. Your visit is booked.', now()->subHours(3)],
            [$grace->user, 'Thank you, see you soon', now()->subMinutes(150)],
        ]);

        $henry = $this->client('Henry Sy', '09175550183', LeadSource::Showroom, now()->subDays(5), now()->subDays(5), account: false);
        $visit = $this->visit($henry, $this->day(2), '11:00', BookingStatus::Pending, notes: 'Wants to compare white marbles for a lobby.');
        $visit->responses()->create([
            'sales_id' => $this->dino->id,
            'decision' => BookingDecision::Declined,
            'reason' => 'On leave that day',
            'starts_at' => $visit->starts_at,
            'responded_at' => now()->subHour(),
        ]);
        $this->notice($this->bea, 'visit.declined', 'Dino Reyes declined Henry Sy’s visit', 'On leave that day. Choose someone else.', route('marketing.visits', ['visit' => $visit->id], absolute: false), now()->subHour());

        $pia = $this->client('Pia Lorenzo', '09195550172', LeadSource::SocialMedia, now()->subDays(7), now()->subDays(7));
        $this->inquiry($pia, ['Garden wall cladding'], now()->subDays(7), InquiryStatus::Pending, LeadSource::SocialMedia);
        $this->chat($pia, [
            [$this->bea, 'Hi Pia. Do you have photos of the wall?', now()->subDay()],
            [$pia->user, 'Photos of the garden wall', now()->subHours(6)],
        ], readUpTo: 1);
        $pia->lead?->notes()->create(['user_id' => $this->bea->id, 'body' => 'Asked for photos of the wall and its height.']);
    }

    private function qualified(): void
    {
        $rows = [
            ['Andrea Villanueva', '09175550142', ['Kitchen counter', 'Island', 'Backsplash'], 16, InquiryStatus::ForApproval, 21],
            ['Nathan Vera', '09185550129', ['Bar counter'], 17, InquiryStatus::Quoted, null],
            ['Karen Dizon', '09195550136', ['Fireplace wall'], 19, InquiryStatus::AwaitingPayment, null],
            ['Marco Reyes', '09205550118', ['Lobby wall', 'Lobby floor'], 35, InquiryStatus::PartiallyPaid, null],
            ['Tessa Lim', '09175550161', ['Vanity tops'], 38, InquiryStatus::Negotiation, null],
            ['Victor Chua', '09185550143', ['Patio floor'], 41, InquiryStatus::Production, null],
            ['Joy Mendoza', '09195550188', ['Coffee table'], 44, InquiryStatus::ForDelivery, null],
            ['Paula Santos', '09205550162', ['Feature wall'], 47, InquiryStatus::Sourcing, null],
            ['Leo Bautista', '09175550195', ['Pool deck'], 80, InquiryStatus::Completed, null],
            ['Rina Flores', '09185550171', ['Dining table'], 95, InquiryStatus::Completed, null],
        ];

        foreach ($rows as [$name, $phone, $projects, $daysAgo, $status, $accountDaysAgo]) {
            $client = $this->client($name, $phone, LeadSource::Form, now()->subDays($daysAgo + 1), now()->subDays($daysAgo));

            if ($accountDaysAgo !== null) {
                $client->user?->forceFill(['created_at' => now()->subDays($accountDaysAgo)])->save();
            }

            $inquiry = $this->inquiry($client, $projects, now()->subDays($daysAgo), $status, LeadSource::Form);
            $this->decide($inquiry, InquiryDecisionType::Qualified, now()->subDays($daysAgo - 1));
        }

        $lost = [
            ['Carla Ramos', '09195550107', ['Office floor'], 6, 'Chose another supplier.'],
            ['Dennis Yap', '09205550103', ['Memorial wall'], 10, 'The budget is too small.'],
            ['Iris Gomez', '09175550108', ['Balcony floor'], 13, 'No reply after three calls.'],
        ];

        foreach ($lost as [$name, $phone, $projects, $daysAgo, $reason]) {
            $client = $this->client($name, $phone, LeadSource::Phone, now()->subDays($daysAgo + 1), now()->subDays($daysAgo), account: false);
            $inquiry = $this->inquiry($client, $projects, now()->subDays($daysAgo), InquiryStatus::Cancelled, LeadSource::Phone);
            $this->decide($inquiry, InquiryDecisionType::Lost, now()->subDays($daysAgo - 1), $reason);
        }

        $andrea = $this->clientNamed('Andrea Villanueva');
        $this->visit($andrea, $this->day(3), '11:00', BookingStatus::Confirmed, $this->paolo);
        $this->chat($andrea, [
            [$andrea->user, 'My husband will come with me.', now()->subMinutes(70)],
            [$this->bea, 'See you both at the showroom', now()->subMinutes(55)],
        ]);

        $this->visit($this->clientNamed('Karen Dizon'), $this->day(2), '10:30', BookingStatus::Confirmed, $this->paolo);
        $this->visit($this->clientNamed('Marco Reyes'), LocalTime::now()->subDays(9), '14:00', BookingStatus::Attended, $this->kim);
    }

    private function teamChats(): void
    {
        foreach ([
            [$this->kim, $this->bea, 'Can you take Henry’s visit? Dino is on leave.', 30],
            [$this->nina, $this->nina, 'Grace Uy made an account today', 95],
        ] as [$person, $sender, $body, $minutes]) {
            $chat = Conversation::create(['type' => ConversationType::Staff]);
            $this->messages($chat, [$this->bea, $person], [[$sender, $body, now()->subMinutes($minutes)]]);
        }
    }

    private function client(string $name, string $phone, LeadSource $source, CarbonImmutable $since, ?CarbonImmutable $claimedAt = null, bool $account = true): Client
    {
        $user = null;

        if ($account) {
            $user = User::factory()->create([
                'name' => $name,
                'email' => Str::slug($name, '.').'@example.com',
                'created_at' => $since,
            ]);
        }

        $client = Client::create(['user_id' => $user?->id, 'full_name' => $name, 'created_by' => $account ? null : $this->bea->id]);
        $client->forceFill(['created_at' => $since])->save();
        $client->contacts()->create(['type' => ContactType::Phone, 'value' => $phone]);

        $lead = $client->lead()->make(['owner_id' => $claimedAt === null ? null : $this->bea->id, 'source' => $source, 'claimed_at' => $claimedAt]);
        $lead->forceFill(['created_at' => $since])->save();

        return $client->load('user', 'lead');
    }

    /** @param  list<string>  $projects */
    private function inquiry(Client $client, array $projects, CarbonImmutable $sentAt, InquiryStatus $status, LeadSource $source, PropertyType $property = PropertyType::Residential): Inquiry
    {
        $inquiry = new Inquiry([
            'reference' => 'INQ-D'.Str::upper(Str::random(8)),
            'client_id' => $client->id,
            'source' => $source,
            'property_type' => $property,
            'delivery_method' => DeliveryMethod::Delivery,
            'target_date' => now()->addDays(60),
            'status' => $status,
            'created_by' => $client->user_id ?? $this->bea->id,
        ]);
        $inquiry->forceFill(['created_at' => $sentAt])->save();
        $inquiry->update(['reference' => 'INQ-'.(1000 + $inquiry->id)]);

        // A barangay of Pasig.
        $barangay = PhBarangay::query()->where('city_code', PhCity::query()->where('search_name', 'pasig')->value('code'))->orderBy('code')->first();

        if ($barangay !== null) {
            $inquiry->address()->create([
                'barangay_code' => $barangay->code,
                'house_number' => '12',
                'street' => 'Mabini Street',
                'landmark' => 'Beside the church',
                'contact_name' => $client->full_name,
                'contact_phone' => $client->contact(ContactType::Phone),
            ]);
        }

        $service = Service::query()->firstWhere('slug', 'slab-supply-and-installation');
        $application = Service::query()->firstWhere('slug', 'countertop-backsplash');

        foreach ($projects as $index => $name) {
            $inquiry->projects()->create([
                'position' => $index + 1,
                'name' => $name,
                'service_id' => $service?->id,
                'application_id' => $application?->id,
                'wants_stone_advice' => true,
                'notes' => $index === 0 ? 'Please recommend a stone that is easy to clean.' : null,
            ]);
        }

        $inquiry->statusHistory()->create(['status' => InquiryStatus::Pending, 'changed_by' => $inquiry->created_by, 'changed_at' => $sentAt]);

        return $inquiry;
    }

    private function decide(Inquiry $inquiry, InquiryDecisionType $decision, CarbonImmutable $at, ?string $reason = null): void
    {
        $inquiry->decision()->create(['decision' => $decision, 'reason' => $reason, 'decided_by' => $this->bea->id, 'decided_at' => $at]);

        if ($decision === InquiryDecisionType::Qualified) {
            foreach ([[Role::Sales, $this->paolo], [Role::Draftsman, $this->lea]] as [$role, $user]) {
                $inquiry->staff()->create(['user_id' => $user->id, 'role' => $role, 'assigned_by' => $this->bea->id, 'assigned_at' => $at]);
            }

            $inquiry->statusHistory()->create(['status' => InquiryStatus::Negotiation, 'changed_by' => $this->bea->id, 'changed_at' => $at]);
        }

        if ($inquiry->status !== InquiryStatus::Negotiation) {
            $inquiry->statusHistory()->create([
                'status' => $inquiry->status,
                'reason' => $reason,
                'changed_by' => $decision === InquiryDecisionType::Lost ? $this->bea->id : $this->paolo->id,
                'changed_at' => $at->addHours(3),
            ]);
        }
    }

    private function visit(Client $client, CarbonImmutable $day, string $time, BookingStatus $status, ?User $sales = null, ?string $notes = null, ?CarbonImmutable $createdAt = null): ShowroomBooking
    {
        $startsAt = LocalTime::parse($day->format('Y-m-d'), $time)->utc();

        $visit = ShowroomBooking::query()->make([
            'lead_id' => $client->lead?->id,
            'booked_by' => $client->user_id ?? $this->bea->id,
            'sales_id' => $sales?->id,
            'assigned_at' => $sales === null ? null : now()->subDay(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addHour(),
            'status' => $status,
            'notes' => $notes,
        ]);
        $visit->forceFill(['created_at' => $createdAt ?? now()->subDays(2)])->save();

        return $visit;
    }

    /**
     * The client's team chat. Bea has read it all, or the first few messages.
     *
     * @param  list<array{User|null, string, CarbonImmutable}>  $messages
     */
    private function chat(Client $client, array $messages, ?int $readUpTo = null): void
    {
        $chat = Conversation::create(['type' => ConversationType::Team, 'client_id' => $client->id]);
        $members = array_filter([$client->user, $client->lead?->owner_id === null ? null : $this->bea]);

        $this->messages($chat, array_values($members), $messages, $readUpTo);
    }

    /**
     * @param  list<User>  $members
     * @param  list<array{User|null, string, CarbonImmutable}>  $messages
     */
    private function messages(Conversation $chat, array $members, array $messages, ?int $readUpTo = null): void
    {
        $ids = [];

        foreach ($messages as [$sender, $body, $at]) {
            $message = $chat->messages()->make(['sender_id' => $sender?->id, 'type' => Message::TEXT, 'body' => $body]);
            $message->forceFill(['created_at' => $at])->save();
            $ids[] = $message->id;
        }

        foreach ($members as $member) {
            $chat->members()->create([
                'user_id' => $member->id,
                'role' => ConversationMember::MEMBER,
                'last_read_message_id' => $member->is($this->bea) && $readUpTo !== null ? $ids[$readUpTo - 1] : end($ids),
            ]);
        }
    }

    private function notice(User $user, string $kind, string $title, string $body, string $url, CarbonImmutable|Carbon $at): void
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => $kind,
            'data' => ['title' => $title, 'body' => $body, 'url' => $url, 'subject' => null],
            'created_at' => $at,
        ]);
    }

    /** The next day the showroom is open, counting from today. */
    private function day(int $fromToday): CarbonImmutable
    {
        $day = LocalTime::now()->addDays($fromToday);

        while (Holiday::query()->where('holiday_date', $day->format('Y-m-d'))->exists()) {
            $day = $day->addDay();
        }

        return $day;
    }

    private function clientNamed(string $name): Client
    {
        return Client::query()->with(['user', 'lead'])->where('full_name', $name)->latest('id')->firstOrFail();
    }
}
