<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reminds whoever a step has waited on for 24 hours: all Marketing about an
 * unclaimed lead, the lead owner about an inquiry to decide or a visit with
 * no sales person, and Sales about a visit to approve. Once for each.
 */
class WaitingWorkReminder
{
    public const int HOURS = 24;

    public function __construct(private readonly WorkNotifier $notifier) {}

    /** Run by the scheduler. Returns how many reminders were sent. */
    public function send(): int
    {
        $before = now()->subHours(self::HOURS);
        $sent = 0;

        Lead::query()->unclaimed()->with('client')->where('created_at', '<=', $before)->get()
            ->each(function (Lead $lead) use (&$sent): void {
                $sent += $this->remind($this->notifier->marketing(), new WorkNotice(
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
                $sent += $this->remind([$inquiry->lead?->owner], new WorkNotice(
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
                $sent += $this->remind([$visit->lead->owner], new WorkNotice(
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
                $sent += $this->remind([$visit->sales], new WorkNotice(
                    'reminder.visit',
                    "{$visit->lead->client->full_name}’s visit still needs your answer",
                    LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at).'. Approve or decline it.',
                    subject: "booking:{$visit->id}:{$visit->assigned_at?->getTimestamp()}",
                ));
            });

        return $sent;
    }

    /** @param  iterable<User|null>  $people */
    private function remind(iterable $people, WorkNotice $notice): int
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
}
