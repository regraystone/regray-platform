<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Notifications\WorkNotice;
use App\Queries\SalesWork;
use App\Support\LocalTime;
use App\Support\SalesStep;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reminds whoever a step has waited on for 24 hours: all Marketing about an
 * unclaimed lead, the lead owner about an inquiry to decide or a visit with
 * no sales person, Sales about a visit to approve or a step of theirs, and the
 * owner, or their backup, about a quotation to decide. Once for each.
 */
class WaitingWorkReminder
{
    public const int HOURS = 24;

    public function __construct(private readonly WorkNotifier $notifier, private readonly ApprovalBackups $backups) {}

    /** Run by the scheduler. Returns how many reminders were sent. */
    public function send(): int
    {
        $before = now()->subHours(self::HOURS);
        $sent = 0;

        Lead::query()->unclaimed()->with('client')->where('created_at', '<=', $before)->get()
            ->each(function (Lead $lead) use (&$sent): void {
                $sent += $this->notifier->remindOnce($this->notifier->marketing(), new WorkNotice(
                    'reminder.lead',
                    "{$lead->client->full_name} is still waiting to be claimed",
                    'Nobody has claimed this lead for a day.',
                    route('marketing.leads', absolute: false),
                    "lead:{$lead->id}",
                ));
            });

        Inquiry::query()
            ->with(['client', 'projects', 'lead.owner'])
            ->where('status', InquiryStatus::Pending)
            ->whereDoesntHave('decision')
            ->where('created_at', '<=', $before)
            ->whereHas('lead', fn (Builder $lead) => $lead->whereNotNull('owner_id')->where('claimed_at', '<=', $before))
            ->get()
            ->each(function (Inquiry $inquiry) use (&$sent): void {
                $sent += $this->notifier->remindOnce([$inquiry->lead?->owner], new WorkNotice(
                    'reminder.inquiry',
                    "{$inquiry->reference} still needs your decision",
                    "{$inquiry->title()} for {$inquiry->client->full_name}. Qualify it, or mark it as lost.",
                    route('marketing.inquiries.show', $inquiry, absolute: false),
                    "inquiry:{$inquiry->id}",
                ));
            });

        ShowroomBooking::query()
            ->with(['lead.client', 'lead.owner'])
            ->where('status', BookingStatus::Pending)
            ->where('starts_at', '>', now())
            ->where('updated_at', '<=', $before)
            ->whereHas('lead', fn (Builder $lead) => $lead->whereNotNull('owner_id')->where('claimed_at', '<=', $before))
            ->get()
            ->each(function (ShowroomBooking $visit) use (&$sent): void {
                $sent += $this->notifier->remindOnce([$visit->lead->owner], new WorkNotice(
                    'reminder.visit',
                    "{$visit->lead->client->full_name}’s visit still needs a sales person",
                    LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at).'.',
                    route('marketing.visits', ['visit' => $visit->id], absolute: false),
                    // A visit that Sales declined or that moved waits anew.
                    "booking:{$visit->id}:{$visit->updated_at->getTimestamp()}",
                ));
            });

        ShowroomBooking::query()
            ->with(['lead.client', 'sales'])
            ->where('status', BookingStatus::AwaitingSales)
            ->where('starts_at', '>', now())
            ->where('assigned_at', '<=', $before)
            ->get()
            ->each(function (ShowroomBooking $visit) use (&$sent): void {
                $sent += $this->notifier->remindOnce([$visit->sales], new WorkNotice(
                    'reminder.visit',
                    "{$visit->lead->client->full_name}’s visit still needs your answer",
                    LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at).'. Approve or decline it.',
                    route('sales.visits', ['visit' => $visit->id], absolute: false),
                    "booking:{$visit->id}:{$visit->assigned_at?->getTimestamp()}",
                ));
            });

        ShowroomBooking::query()
            ->with(['lead.client', 'sales'])
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '<=', $before)
            ->get()
            ->each(function (ShowroomBooking $visit) use (&$sent): void {
                $sent += $this->notifier->remindOnce([$visit->sales], new WorkNotice(
                    'reminder.attendance',
                    "Did {$visit->lead->client->full_name} come to the showroom?",
                    LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at).'. Mark the visit.',
                    route('sales.visits', ['visit' => $visit->id], absolute: false),
                    "booking:{$visit->id}:{$visit->starts_at->getTimestamp()}",
                ));
            });

        return $sent + $this->quotationSteps($before);
    }

    /** Inquiries between qualifying and the client's answer: the owner's decisions, and what Sales has to do. */
    private function quotationSteps(CarbonInterface $before): int
    {
        $sent = 0;

        $inquiries = Inquiry::query()
            ->whereIn('status', InquiryStatus::open())
            ->whereNotIn('status', [InquiryStatus::Pending, InquiryStatus::OnHold])
            ->with(SalesWork::STEP)
            ->get();

        foreach ($inquiries as $inquiry) {
            $quotation = $inquiry->latestQuotation();
            $visit = $inquiry->siteVisits->first();

            if ($quotation?->state() === QuotationState::Waiting) {
                if ($quotation->submitted_at?->lte($before)) {
                    $sent += $this->notifier->remindOnce($this->backups->approversOf($quotation), new WorkNotice(
                        'reminder.quotation',
                        "Quotation {$quotation->name()} for {$inquiry->client->full_name} still needs your decision",
                        "{$inquiry->reference}, {$inquiry->title()}.",
                        route('owner.approvals.show', $quotation, absolute: false),
                        subject: "quotation:{$quotation->id}:{$quotation->submitted_at->getTimestamp()}",
                    ));
                }

                continue;
            }

            $step = SalesStep::of($inquiry);

            // A visit on its way is not something to do yet.
            if (! $step->isMine || ($visit !== null && $visit->state() === SiteVisitState::Confirmed && $visit->starts_at->isFuture())) {
                continue;
            }

            $since = collect([
                $inquiry->statusHistory->max('changed_at'),
                $quotation?->updated_at,
                $quotation?->approval?->decided_at,
                $quotation?->response?->responded_at,
                $visit?->response?->responded_at,
                $visit?->state() === SiteVisitState::Passed ? $visit->starts_at : null,
            ])->filter()->max();

            if ($since !== null && $since->lte($before)) {
                $sent += $this->notifier->remindOnce([$inquiry->assigned(Role::Sales)], new WorkNotice(
                    'reminder.sales',
                    "{$inquiry->reference} is waiting for you",
                    "{$step->text}. {$inquiry->title()} for {$inquiry->client->full_name}.",
                    route('sales.inquiries.show', $inquiry, absolute: false),
                    "inquiry:{$inquiry->id}:{$since->getTimestamp()}",
                ));
            }
        }

        return $sent;
    }
}
