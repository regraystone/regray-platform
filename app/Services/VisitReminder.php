<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\SiteVisitDecision;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Notifications\WorkNotice;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reminds staff of the visits they go to: on the morning of the day, and one
 * hour before. Reminders to clients come with the client side.
 */
class VisitReminder
{
    private const int MORNING = 7;

    public function __construct(private readonly WorkNotifier $notifier) {}

    /** Run by the scheduler. Returns how many reminders were sent. */
    public function send(): int
    {
        $now = LocalTime::now();
        $sent = 0;

        if ($now->hour >= self::MORNING) {
            $sent += $this->remind('visit.today', 'today', $now->endOfDay()->utc());
        }

        return $sent + $this->remind('visit.soon', 'in an hour', $now->addHour()->utc());
    }

    private function remind(string $kind, string $when, \DateTimeInterface $until): int
    {
        $sent = 0;

        $showroom = ShowroomBooking::query()
            ->with(['lead.client', 'sales'])
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', $until)
            ->get();

        foreach ($showroom as $visit) {
            $sent += $this->notifier->remindOnce([$visit->sales], new WorkNotice(
                $kind,
                "Showroom visit {$when}: {$visit->lead->client->full_name}",
                LocalTime::clock($visit->starts_at).', at the showroom.',
                route('sales.visits', ['visit' => $visit->id], absolute: false),
                "booking:{$visit->id}:{$visit->starts_at->getTimestamp()}",
            ));
        }

        $sites = SiteVisit::query()
            ->with(['inquiry.client', 'inquiry.staff.user', 'inquiry.address.barangay.city.province'])
            ->open()
            ->whereHas('response', fn (Builder $response) => $response->where('decision', SiteVisitDecision::Confirmed))
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', $until)
            ->get();

        foreach ($sites as $visit) {
            foreach ($visit->inquiry->staff as $person) {
                $sent += $this->notifier->remindOnce([$person->user], new WorkNotice(
                    $kind,
                    "Site visit {$when}: {$visit->inquiry->client->full_name}",
                    LocalTime::clock($visit->starts_at).", {$visit->inquiry->address?->line()}.",
                    $this->notifier->calendarUrl($person->user, $visit),
                    "site-visit:{$visit->id}",
                ));
            }
        }

        return $sent;
    }
}
