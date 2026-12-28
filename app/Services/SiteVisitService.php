<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\SiteVisitDecision;
use App\Enums\SiteVisitState;
use App\Exceptions\ActionBlocked;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Books visits to the client's site. Each goes ahead only once the client confirms it. */
class SiteVisitService
{
    /** When a visit can start, in Philippine time. */
    public const int FROM_HOUR = 7;

    public const int TO_HOUR = 18;

    /** How long a visit can take, in minutes. */
    public const array DURATIONS = [60, 90, 120, 180, 240];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly ConversationService $chats,
        private readonly InquiryService $inquiries,
    ) {}

    public function book(Inquiry $inquiry, User $by, CarbonImmutable $startsAt, int $minutes): SiteVisit
    {
        return DB::transaction(function () use ($inquiry, $by, $startsAt, $minutes): SiteVisit {
            $inquiry = $this->lockedInquiry($inquiry);

            if ($inquiry->address === null) {
                throw new ActionBlocked('Add the site address to the inquiry first.');
            }

            if ($inquiry->siteVisits->contains(fn (SiteVisit $visit): bool => self::isOpen($visit))) {
                throw new ActionBlocked('This inquiry already has a site visit. Change its date instead.');
            }

            $visit = $this->create($inquiry, $by, $startsAt, $minutes);

            $this->audit->record($by, 'site_visit.booked', $visit, ['starts_at' => [null, $visit->starts_at->toIso8601String()], 'minutes' => [null, $minutes]]);
            $this->notifier->siteVisitBooked($visit, $by);

            return $visit;
        });
    }

    /** A new date is a new visit, so the client confirms again. */
    public function move(SiteVisit $visit, User $by, CarbonImmutable $startsAt, int $minutes, string $reason): SiteVisit
    {
        return DB::transaction(function () use ($visit, $by, $startsAt, $minutes, $reason): SiteVisit {
            $inquiry = $this->lockedInquiry($visit->inquiry);
            $old = $this->open($visit);

            if ($inquiry->siteVisits->contains(fn (SiteVisit $other): bool => $other->isNot($old) && self::isOpen($other))) {
                throw new ActionBlocked('This inquiry already has a newer site visit. Change its date instead.');
            }

            $old->update(['cancelled_at' => now()]);

            $new = $this->create($inquiry, $by, $startsAt, $minutes);

            $this->audit->record($by, 'site_visit.moved', $new, [
                'starts_at' => [$old->starts_at->toIso8601String(), $new->starts_at->toIso8601String()],
                'minutes' => [(int) $old->starts_at->diffInMinutes($old->ends_at), $minutes],
            ], $reason);
            $this->notifier->siteVisitBooked($new, $by, $reason);

            return $new;
        });
    }

    public function cancel(SiteVisit $visit, User $by, string $reason): void
    {
        DB::transaction(function () use ($visit, $by, $reason): void {
            $this->lockedInquiry($visit->inquiry, anyStatus: true);
            $visit = $this->open($visit);
            $visit->update(['cancelled_at' => now()]);

            $this->audit->record($by, 'site_visit.cancelled', $visit, ['starts_at' => [$visit->starts_at->toIso8601String(), null]], $reason);
            $this->notifier->siteVisitCancelled($visit, $by, $reason);
        });
    }

    /**
     * The client's answer: their own, or one the Records Coordinator records with proof.
     *
     * @param  CarbonInterface|null  $at  When the client gave an answer that is recorded for them.
     * @param  CarbonInterface|null  $preferred  The moment they would rather have.
     */
    public function respond(SiteVisit $visit, User $by, SiteVisitDecision $decision, ?string $reason = null, ?File $proof = null, ?CarbonInterface $at = null, ?CarbonInterface $preferred = null): void
    {
        DB::transaction(function () use ($visit, $by, $decision, $reason, $proof, $at, $preferred): void {
            $this->lockedInquiry($visit->inquiry, anyStatus: true);
            $visit = $this->open($visit);

            if ($visit->state() !== SiteVisitState::Waiting) {
                throw new ActionBlocked('This visit is no longer waiting for an answer.');
            }

            $response = $visit->response()->create([
                'decision' => $decision,
                'reason' => $reason,
                'recorded_by' => $by->isStaff() ? $by->id : null,
                'responded_at' => $at === null ? now() : CarbonImmutable::instance($at)->utc(),
                'proof_file_id' => $proof?->id,
                'preferred_at' => $preferred === null ? null : CarbonImmutable::instance($preferred)->utc(),
            ]);

            $this->audit->record($by, $decision === SiteVisitDecision::Confirmed ? 'site_visit.confirmed' : 'site_visit.another_date', $visit, [
                'starts_at' => [null, $visit->starts_at->toIso8601String()],
                ...($at === null ? [] : ['answered_at' => [null, $at->toIso8601String()]]),
            ], $response->said());
            $this->notifier->siteVisitAnswered($visit, $decision, $response->said());
        });
    }

    /** The team was there, so the inquiry moves to Site visited. */
    public function markVisited(SiteVisit $visit, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($visit, $by, $note): void {
            $inquiry = $this->lockedInquiry($visit->inquiry, anyStatus: true);
            $visit = $this->open($visit);

            if (! $visit->canBeMarkedVisited()) {
                throw new ActionBlocked('Mark the visit once the client has confirmed it and it has started.');
            }

            $visit->update(['visited_at' => now()]);
            $this->audit->record($by, 'site_visit.visited', $visit, ['starts_at' => [null, $visit->starts_at->toIso8601String()]]);

            if ($inquiry->status === InquiryStatus::Negotiation) {
                $this->inquiries->changeStatus($inquiry, InquiryStatus::SiteVisited, $by, $note);
            }
        });
    }

    /** Still to happen, so there is no room for another one. */
    public static function isOpen(SiteVisit $visit): bool
    {
        return in_array($visit->state(), [SiteVisitState::Waiting, SiteVisitState::Confirmed, SiteVisitState::AnotherDate], true);
    }

    /** Open, and not a confirmed one that has started, which is marked instead. */
    public static function isComing(SiteVisit $visit): bool
    {
        return self::isOpen($visit) && ! $visit->canBeMarkedVisited();
    }

    private function create(Inquiry $inquiry, User $by, CarbonImmutable $startsAt, int $minutes): SiteVisit
    {
        $visit = $inquiry->siteVisits()->create([
            'booked_by' => $by->id,
            'starts_at' => $startsAt->utc(),
            'ends_at' => $startsAt->utc()->addMinutes($minutes),
        ]);
        $visit->setRelation('inquiry', $inquiry);

        if ($inquiry->conversation !== null) {
            $this->chats->postCard($inquiry->conversation, 'Site visit to confirm', $visit);
        }

        return $visit;
    }

    private function lockedInquiry(Inquiry $inquiry, bool $anyStatus = false): Inquiry
    {
        $inquiry = Inquiry::query()->lockForUpdate()->with(['client.user', 'projects', 'staff.user', 'address', 'conversation', 'siteVisits.response', 'quotations.response'])->findOrFail($inquiry->id);

        if (! $anyStatus && ! $inquiry->isNegotiating()) {
            throw new ActionBlocked("{$inquiry->reference} is at {$inquiry->status->label()}, so a site visit cannot be booked.");
        }

        return $inquiry;
    }

    private function open(SiteVisit $visit): SiteVisit
    {
        $visit = SiteVisit::query()->with(['response', 'inquiry.client.user', 'inquiry.projects', 'inquiry.staff.user'])->findOrFail($visit->id);

        if ($visit->cancelled_at !== null || $visit->visited_at !== null) {
            throw new ActionBlocked('This visit is already over or cancelled.');
        }

        return $visit;
    }
}
