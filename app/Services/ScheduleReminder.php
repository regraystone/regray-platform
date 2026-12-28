<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Schedule;
use App\Support\LocalTime;

/**
 * Keeps reminding a client who has not answered their schedule, once a day,
 * and reminds the client and the staff the day before the delivery and the
 * start of each project. The day after a target completion is missed, it
 * tells the Project Coordinator.
 */
class ScheduleReminder
{
    public function __construct(private readonly WorkNotifier $notifier) {}

    /** Run by the scheduler. Returns how many reminders went out. */
    public function send(): int
    {
        $sent = 0;
        $tomorrow = LocalTime::now()->addDay()->format('Y-m-d');

        $inquiries = Inquiry::query()
            ->whereIn('status', InquiryStatus::open())
            ->where('status', '!=', InquiryStatus::ForRefund)
            ->whereHas('schedules')
            ->with(['client.user', 'projects', 'staff.user', 'statusHistory', 'schedules.response', 'schedules.projects.project', 'projects.service', 'installerAssignments.installer'])
            ->get();

        foreach ($inquiries as $inquiry) {
            $waiting = ScheduleService::waiting($inquiry);

            // Dates that have passed cannot be approved, so the Project Coordinator sends new ones first.
            if ($waiting !== null && ! ScheduleService::lapsed($inquiry) && $waiting->sent_at->lte(now()->subDay())) {
                $sent += $this->notifier->scheduleReminder($inquiry, $waiting, (int) floor($waiting->sent_at->diffInDays(now())));
            }

            $approved = $inquiry->approvedSchedule();

            // Nothing is delivered or started while the work is on hold.
            if ($approved !== null && $inquiry->status !== InquiryStatus::OnHold) {
                $sent += $this->coming($inquiry, $approved, $tomorrow);
            }

            // Not when newer dates were sent: they wait for the client, or the coordinator already hears to send others.
            if (ScheduleService::overdue($inquiry) && $inquiry->latestSchedule()?->is($approved)) {
                $sent += $this->notifier->scheduleOverdue($inquiry, $approved);
            }
        }

        return $sent;
    }

    private function coming(Inquiry $inquiry, Schedule $schedule, string $tomorrow): int
    {
        $sent = 0;

        if (LocalTime::from($schedule->delivery_starts_at)->format('Y-m-d') === $tomorrow) {
            $sent += $this->notifier->dateComing($inquiry, 'The delivery', 'Delivery '.ScheduleService::deliveryText($schedule), "schedule-date:{$schedule->id}:delivery");
        }

        foreach ($schedule->projects as $row) {
            if ($row->starts_on->format('Y-m-d') === $tomorrow && $row->project->finished_at === null) {
                $sent += $this->notifier->dateComing($inquiry, $row->project->name, $row->project->name.' starts '.$row->starts_on->format('D, M j').', for '.($row->ends_on->isSameDay($row->starts_on) ? 'one day' : 'until '.$row->ends_on->format('D, M j')), "schedule-date:{$schedule->id}:project:{$row->id}");
            }
        }

        $unfinished = $inquiry->projects->whereNull('finished_at');
        $installer = ScheduleService::installer($inquiry);

        if ($installer?->starts_on?->format('Y-m-d') === $tomorrow && $unfinished->isNotEmpty()) {
            $sent += $this->notifier->dateComing($inquiry, 'The installer', "{$installer->installer->name} starts ".$installer->starts_on->format('D, M j'), "schedule-date:{$schedule->id}:installer:{$installer->id}", 'The installer starts '.$installer->starts_on->format('D, M j'));
        }

        $ends = $schedule->endsOn();

        if ($ends?->format('Y-m-d') === $tomorrow && $unfinished->isNotEmpty()) {
            $sent += $this->notifier->dateComing($inquiry, 'The target completion', 'Target completion '.$ends->format('D, M j'), "schedule-date:{$schedule->id}:completion");
        }

        return $sent;
    }
}
