<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Events\MarketingWorkChanged;
use App\Models\Inquiry;
use App\Models\InquiryStaff;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Who hears about what, from the notifications table in docs/system-documentation.md. */
class WorkNotifier
{
    public function __construct(private readonly ApprovalBackups $backups) {}

    public function leadOpened(Lead $lead): void
    {
        MarketingWorkChanged::dispatch();

        Notification::send($this->marketing(), new WorkNotice(
            'lead.unclaimed',
            "{$lead->client->full_name} is waiting to be claimed",
            "New lead from {$lead->source->label()}. The first to claim becomes the lead owner.",
            route('marketing.leads', absolute: false),
            "lead:{$lead->id}",
        ));
    }

    public function inquiryReceived(Inquiry $inquiry, ?User $by): void
    {
        $lead = $inquiry->client->lead;

        Notification::send($this->ownerOrMarketing($lead, $by), new WorkNotice(
            'inquiry.received',
            "New inquiry from {$inquiry->client->full_name}",
            "{$inquiry->reference}, {$inquiry->title()}.",
            route('marketing.inquiries.show', $inquiry, absolute: false),
            "inquiry:{$inquiry->id}",
        ));
    }

    public function qualified(Inquiry $inquiry, User $sales, User $draftsman): void
    {
        $this->tell([$sales, $draftsman], $inquiry, 'inquiry.qualified', "You are assigned to {$inquiry->reference}", "{$inquiry->title()} for {$inquiry->client->full_name}.");

        $inquiry->client->user?->notify(new WorkNotice(
            'inquiry.qualified',
            'Your inquiry has a team',
            "{$sales->name} is your sales person and {$draftsman->name} is your draftsman for {$inquiry->title()}.",
            subject: "inquiry:{$inquiry->id}",
        ));
    }

    /** @param  User|null  $by  Who cancelled it and needs no notice. None when everyone is told. */
    public function inquiryCancelled(Inquiry $inquiry, ?User $by): void
    {
        $this->tell([$inquiry->client->lead?->owner, ...$this->team($inquiry)], $inquiry, 'inquiry.cancelled', "{$inquiry->reference} was cancelled", "{$inquiry->title()} for {$inquiry->client->full_name}.", $by);

        // The reason is the staff's own and the client never sees it.
        $this->tellClient($inquiry, $by, 'inquiry.cancelled', 'Your inquiry was cancelled', "{$inquiry->reference}, {$inquiry->title()}.");
    }

    /** A new site visit, or one moved to another date, which the client confirms again. */
    public function siteVisitBooked(SiteVisit $visit, User $by, ?string $reason = null): void
    {
        $inquiry = $visit->inquiry;
        $when = LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at);
        $title = $reason === null ? 'Site visit booked' : 'Site visit moved';
        $kind = $reason === null ? 'site_visit.booked' : 'site_visit.changed';

        $this->tell([$inquiry->assigned(Role::Draftsman)], $inquiry, $kind, "{$title}: {$inquiry->client->full_name}", trim("{$when}. {$reason}"), $by);
        $this->tellClient($inquiry, $by, $kind, 'Confirm your site visit', "Our team would like to visit on {$when}. Confirm it, or ask for another date.");
    }

    public function siteVisitCancelled(SiteVisit $visit, ?User $by, string $reason): void
    {
        $inquiry = $visit->inquiry;
        $when = LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at);

        $this->tell([$inquiry->assigned(Role::Draftsman)], $inquiry, 'site_visit.cancelled', "Site visit cancelled: {$inquiry->client->full_name}", "{$when}. {$reason}", $by);
        $this->tellClient($inquiry, $by, 'site_visit.cancelled', 'Your site visit was cancelled', "{$when}. {$reason}");
    }

    public function siteVisitAnswered(SiteVisit $visit, SiteVisitDecision $decision, ?string $reason): void
    {
        $inquiry = $visit->inquiry;
        $when = LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at);

        $this->tell($this->team($inquiry), $inquiry, "site_visit.{$decision->value}", $decision === SiteVisitDecision::Confirmed
            ? "{$inquiry->client->full_name} confirmed the site visit"
            : "{$inquiry->client->full_name} asked for another site visit date", trim("{$when}. {$reason}"));
    }

    /** The owner, or their backup, always gets this by email too, since nothing moves until they decide. */
    public function quotationSubmitted(Quotation $quotation, User $by): void
    {
        $inquiry = $quotation->inquiry;

        Notification::send($this->backups->approversOf($quotation), new WorkNotice(
            'quotation.submitted',
            "Quotation {$quotation->name()} for {$inquiry->client->full_name} needs your approval",
            "{$inquiry->reference}, {$inquiry->title()}. Total ".Money::pesos($quotation->total).", from {$by->name}.",
            route('owner.approvals.show', $quotation, absolute: false),
            subject: "quotation:{$quotation->id}",
            alwaysMail: true,
        ));
    }

    public function quotationDecided(Quotation $quotation, User $by, QuotationDecision $decision, ?string $reason): void
    {
        $inquiry = $quotation->inquiry;

        if ($decision === QuotationDecision::Returned) {
            $this->tell([$inquiry->assigned(Role::Sales)], $inquiry, 'quotation.returned', "{$by->name} returned {$quotation->name()} for {$inquiry->client->full_name}", (string) $reason, $by);

            return;
        }

        $this->tell($this->team($inquiry), $inquiry, 'quotation.approved', "{$by->name} approved {$quotation->name()} for {$inquiry->client->full_name}", 'The client can see it now. Total '.Money::pesos($quotation->total).'.', $by);
        $this->tellClient($inquiry, $by, 'quotation.ready', 'Your quotation is ready', "{$inquiry->reference}, {$inquiry->title()}. Total ".Money::pesos($quotation->total).'.');
    }

    public function quotationAnswered(Quotation $quotation, QuotationResponseDecision $decision, ?string $reason): void
    {
        $inquiry = $quotation->inquiry;
        $name = $inquiry->client->full_name;

        $this->tell(
            $decision === QuotationResponseDecision::Approved ? [$inquiry->assigned(Role::Sales)] : $this->team($inquiry),
            $inquiry,
            "quotation.client_{$decision->value}",
            match ($decision) {
                QuotationResponseDecision::Approved => "{$name} approved quotation {$quotation->name()}",
                QuotationResponseDecision::Changes => "{$name} asked for changes to {$quotation->name()}",
                QuotationResponseDecision::Declined => "{$name} declined quotation {$quotation->name()}",
            },
            $reason ?? 'Total '.Money::pesos($quotation->total).'.',
        );
    }

    /** For a visit the client booked. One that Marketing books needs no notice to itself. */
    public function visitBooked(ShowroomBooking $booking, User $by): void
    {
        Notification::send($this->ownerOrMarketing($booking->lead, $by), new WorkNotice(
            'visit.booked',
            "{$booking->lead->client->full_name} booked a showroom visit",
            $this->when($booking).'.',
            $this->visitsUrl($booking),
            "booking:{$booking->id}",
        ));
    }

    public function visitAssigned(ShowroomBooking $booking): void
    {
        $booking->sales?->notify(new WorkNotice(
            'visit.assigned',
            "Showroom visit with {$booking->lead->client->full_name}",
            $this->when($booking).'. Approve or decline it.',
            route('sales.visits', ['visit' => $booking->id], absolute: false),
            "booking:{$booking->id}",
        ));
    }

    public function visitApproved(ShowroomBooking $booking, User $by): void
    {
        $this->visitUpdate($booking, $by, 'visit.approved', 'Showroom visit confirmed', $this->when($booking).". {$by->name} will meet them.", $this->when($booking).". {$by->name} will meet you at the showroom.");
    }

    public function visitDeclined(ShowroomBooking $booking, User $by, string $reason): void
    {
        Notification::send($this->ownerOrMarketing($booking->lead), new WorkNotice(
            'visit.declined',
            "{$by->name} declined {$booking->lead->client->full_name}’s visit",
            rtrim($reason, '.').'. Choose someone else.',
            $this->visitsUrl($booking),
            "booking:{$booking->id}",
        ));
    }

    public function visitChanged(ShowroomBooking $booking, User $by, string $reason): void
    {
        $this->visitUpdate($booking, $by, 'visit.changed', 'Showroom visit moved', 'Now on '.$this->when($booking).". {$reason}");
    }

    public function visitCancelled(ShowroomBooking $booking, User $by, string $reason): void
    {
        $this->visitUpdate($booking, $by, 'visit.cancelled', 'Showroom visit cancelled', $this->when($booking).". {$reason}");
    }

    public function holidayOnVisit(ShowroomBooking $booking, string $holiday): void
    {
        Notification::send($this->ownerOrMarketing($booking->lead), new WorkNotice(
            'visit.holiday',
            "The showroom is closed on {$booking->lead->client->full_name}’s visit",
            $this->when($booking)." is now a holiday, {$holiday}. Move the visit to another day.",
            $this->visitsUrl($booking),
            "booking:{$booking->id}",
        ));
    }

    /** @return Collection<int, User> */
    public function marketing(): Collection
    {
        return User::role(Role::Marketing->value)->active()->get();
    }

    /** @return Collection<int, User> */
    public function ownerOrMarketing(?Lead $lead, ?User $except = null): Collection
    {
        $people = $lead?->owner !== null ? collect([$lead->owner]) : $this->marketing();

        return $people->reject(fn (User $user): bool => $except !== null && $user->is($except))->values();
    }

    /**
     * Sends a reminder to whoever has not had it yet. Returns how many that was.
     *
     * @param  iterable<User|null>  $people
     */
    public function remindOnce(iterable $people, WorkNotice $notice): int
    {
        $reminded = DB::table('notifications')
            ->where('type', $notice->kind)
            ->where('data->subject', $notice->subject)
            ->where('notifiable_type', (new User)->getMorphClass())
            ->pluck('notifiable_id');

        $people = collect($people)->filter(fn (?User $user): bool => $user !== null && ! $reminded->contains($user->id));
        $people->each(fn (User $user) => $user->notify($notice));

        return $people->count();
    }

    /** The page of an inquiry that this person can open. */
    public function inquiryUrl(User $user, Inquiry $inquiry): ?string
    {
        return match (true) {
            $user->can(Permission::LeadsClaim->value) => route('marketing.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::QuotationsSubmit->value) => route('sales.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::InquiriesViewAll->value) => route('owner.inquiries.show', $inquiry, absolute: false),
            default => null,
        };
    }

    public function calendarUrl(User $user, SiteVisit $visit): string
    {
        return $user->can(Permission::SiteVisitsManage->value)
            ? route('sales.visits', ['site' => $visit->id], absolute: false)
            : route('staff.calendar', ['day' => LocalTime::from($visit->starts_at)->format('Y-m-d')], absolute: false);
    }

    /** @return list<User> */
    private function team(Inquiry $inquiry): array
    {
        return array_values($inquiry->staff->map(fn (InquiryStaff $row): User => $row->user)->all());
    }

    /**
     * Tells staff about an inquiry, each with a link to their own page of it.
     *
     * @param  iterable<User|null>  $people
     */
    private function tell(iterable $people, Inquiry $inquiry, string $kind, string $title, string $body, ?User $except = null): void
    {
        collect($people)
            ->filter(fn (?User $user): bool => $user !== null && ($except === null || $user->isNot($except)))
            ->unique('id')
            ->each(fn (User $user) => $user->notify(new WorkNotice($kind, $title, $body, $this->inquiryUrl($user, $inquiry), "inquiry:{$inquiry->id}")));
    }

    private function tellClient(Inquiry $inquiry, ?User $by, string $kind, string $title, string $body): void
    {
        $client = $inquiry->client->user;

        if ($client !== null && $client->isNot($by)) {
            $client->notify(new WorkNotice($kind, $title, $body, subject: "inquiry:{$inquiry->id}"));
        }
    }

    private function visitUpdate(ShowroomBooking $booking, User $by, string $kind, string $title, string $body, ?string $toClient = null): void
    {
        $subject = "booking:{$booking->id}";
        $links = [
            [$booking->lead->owner, $this->visitsUrl($booking)],
            [$booking->sales, route('sales.visits', ['visit' => $booking->id], absolute: false)],
        ];

        foreach ($links as [$user, $url]) {
            if ($user !== null && $user->isNot($by)) {
                $user->notify(new WorkNotice($kind, "{$title}: {$booking->lead->client->full_name}", $body, $url, $subject));
            }
        }

        $client = $booking->lead->client->user;

        if ($client !== null && $client->isNot($by)) {
            $client->notify(new WorkNotice($kind, $title, $toClient ?? $body, subject: $subject));
        }
    }

    private function when(ShowroomBooking $booking): string
    {
        return LocalTime::day($booking->starts_at).', '.LocalTime::clock($booking->starts_at);
    }

    private function visitsUrl(ShowroomBooking $booking): string
    {
        return route('marketing.visits', ['visit' => $booking->id], absolute: false);
    }
}
