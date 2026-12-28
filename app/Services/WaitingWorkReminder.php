<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Refund;
use App\Models\ShowroomBooking;
use App\Notifications\WorkNotice;
use App\Queries\AccountingWork;
use App\Queries\InstallationWork;
use App\Queries\OperationsWork;
use App\Queries\ProjectWork;
use App\Queries\RecordsWork;
use App\Queries\SalesWork;
use App\Queries\SupplyWork;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\SalesStep;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reminds whoever a step has waited on for 24 hours: all Marketing about an
 * unclaimed lead, the lead owner about an inquiry to decide or a visit with
 * no sales person, Sales about a visit to approve or a step of theirs, the
 * owner, or their backup, about a quotation or refund to decide, and
 * Accounting about a payment to ask for or a refund to pay, the Records
 * Coordinator about an order to check or an approval to record, the Operations Coordinator about a
 * job order to submit or update, and the Installation Coordinator about an
 * order still waiting for its installer, its materials list, a new check or another
 * installer. The Project Coordinator hears about dates to set, also for a delayed order, and a finished order
 * to complete. Supply
 * Operations hears about materials to release or take back, returns to check and,
 * with Sales, a preorder that is late. Once for each.
 */
class WaitingWorkReminder
{
    public const int HOURS = 24;

    /** When the materials an order needs, or the stock held for it or with it, last changed. */
    private const string MATERIALS_CHANGED_AT = "greatest(
        (select max(l.created_at) from audit_logs l where l.subject_type = ? and l.subject_id = inquiries.id
            and l.event in ('supply.added', 'supply.changed', 'supply.removed', 'job_order.updated', 'installer.checked')),
        (select max(m.moved_at) from stock_movements m
            left join inquiry_items i on i.id = m.inquiry_item_id
            left join project_supplies ps on ps.id = m.project_supply_id
            join inquiry_projects p on p.id = coalesce(i.inquiry_project_id, ps.inquiry_project_id)
            where p.inquiry_id = inquiries.id))";

    public function __construct(private readonly WorkNotifier $notifier, private readonly ApprovalBackups $backups, private readonly AccountingWork $accounting, private readonly RecordsWork $records, private readonly OperationsWork $operations, private readonly InstallationWork $installation, private readonly ProjectWork $project, private readonly SupplyWork $supply) {}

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

        return $sent + $this->quotationSteps($before) + $this->moneySteps($before) + $this->orderChecks($before) + $this->answersToRecord($before) + $this->jobOrders($before) + $this->installers($before) + $this->schedules($before) + $this->supplies($before);
    }

    private function orderChecks(CarbonInterface $before): int
    {
        $sent = 0;

        foreach ($this->records->toCheck()->whereRaw(RecordsWork::PAID_AT.' <= ?', [$before])->with(['client', 'projects'])->get() as $inquiry) {
            $sent += $this->notifier->remindOnce($this->notifier->records(), new WorkNotice(
                'reminder.order_check',
                "{$inquiry->reference} still waits for its order check",
                "{$inquiry->title()} for {$inquiry->client->full_name}.",
                route('records.checks.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:check",
            ));
        }

        return $sent;
    }

    private function answersToRecord(CarbonInterface $before): int
    {
        $sent = 0;

        foreach ($this->records->quotations() as $quotation) {
            if ($quotation->approval?->decided_at->lte($before)) {
                $sent += $this->notifier->answerToRecord($quotation, 'reminder.answer', "{$quotation->inquiry->client->full_name}’s approval of {$quotation->name()} is still not recorded");
            }
        }

        foreach ($this->records->visits() as $visit) {
            if ($visit->created_at->lte($before)) {
                $sent += $this->notifier->answerToRecord($visit, 'reminder.answer', "{$visit->inquiry->client->full_name}’s approval of the site visit is still not recorded");
            }
        }

        return $sent;
    }

    private function jobOrders(CarbonInterface $before): int
    {
        $sent = 0;

        foreach ($this->operations->toCreate()->whereRaw(OperationsWork::VERIFIED_AT.' <= ?', [$before])->with(['client', 'projects'])->get() as $inquiry) {
            $sent += $this->notifier->remindOnce($this->notifier->operations(), new WorkNotice(
                'reminder.job_order',
                "{$inquiry->reference} still waits for its job order",
                "{$inquiry->title()} for {$inquiry->client->full_name}.",
                route('operations.job-orders.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:job_order",
            ));
        }

        foreach ($this->operations->toUpdate() as $inquiry) {
            $quotation = $inquiry->acceptedQuotation();

            if ($quotation?->response === null || $quotation->response->responded_at->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->operations(), new WorkNotice(
                'reminder.job_order',
                "{$inquiry->jobOrder?->number} still has to be updated for {$quotation->name()}",
                "{$inquiry->reference}, {$inquiry->title()} for {$inquiry->client->full_name}.",
                route('operations.job-orders.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:job_order:{$quotation->id}",
            ));
        }

        return $sent;
    }

    private function installers(CarbonInterface $before): int
    {
        $sent = 0;

        foreach ($this->installation->toAssign()->whereRaw(InstallationWork::ISSUED_AT.' <= ?', [$before])->with(['client', 'projects', 'installerAssignments'])->get() as $inquiry) {
            $current = InstallerService::current($inquiry);

            // The materials list waits from when the installer was assigned.
            if ($current?->created_at?->gt($before)) {
                continue;
            }

            [$needs, $step] = $current === null ? ['waits for its installer', 'installers'] : ['needs its materials list', 'materials'];
            $sent += $this->notifier->remindOnce($this->notifier->installation(), new WorkNotice(
                'reminder.installers',
                "{$inquiry->reference} still {$needs}",
                "{$inquiry->title()} for {$inquiry->client->full_name}.",
                route('installation.assignments.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:{$step}",
            ));
        }

        foreach ($this->installation->toReassign()->with(['client', 'projects', 'installerAssignments.installer', 'installerAssignments.changeRequests'])->get() as $inquiry) {
            $current = InstallerService::current($inquiry);
            $request = $current?->changeRequests->whereNull('resolved_at')->sortByDesc('id')->first();

            if ($current === null || $request === null || $request->created_at->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->installation(), new WorkNotice(
                'reminder.installers',
                "{$inquiry->reference} still waits for someone in place of {$current->installer->name}",
                "{$inquiry->title()} for {$inquiry->client->full_name}. {$request->reason}",
                route('installation.assignments.show', $inquiry, absolute: false),
                "installer-change:{$request->id}",
            ));
        }

        foreach ($this->installation->toCheckAgain()->with(['client', 'projects', 'installerAssignments.installer'])->get() as $inquiry) {
            $changed = $inquiry->getAttribute('changed_at');

            if ($changed === null || $changed->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->installation(), new WorkNotice(
                'reminder.installers',
                "{$inquiry->reference} still has to be checked again by ".InstallerService::current($inquiry)?->installer->name,
                "{$inquiry->title()} for {$inquiry->client->full_name}. The job order or the installer changed.",
                route('installation.assignments.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:check:{$changed->timestamp}",
            ));
        }

        return $sent;
    }

    /** An order whose materials are out and that still has no dates the client can approve, also when the ones sent have passed, or a delayed one that keeps its old dates. */
    private function schedules(CarbonInterface $before): int
    {
        $sent = 0;

        foreach ($this->project->toSchedule()->with(['client', 'projects', 'statusHistory', 'schedules.projects', 'schedules.response'])->get() as $inquiry) {
            $latest = $inquiry->latestSchedule();
            $since = ProjectWork::since($inquiry);
            $isDelayed = ScheduleService::needsNewCompletion($inquiry);

            if ($since === null || $since->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->projectCoordinators(), new WorkNotice(
                'reminder.schedule',
                match (true) {
                    $isDelayed => "{$inquiry->reference} still needs a new completion date",
                    $latest === null => "{$inquiry->reference} still waits for its schedule",
                    $latest->response === null => "The dates of {$inquiry->reference} passed before {$inquiry->client->full_name} answered",
                    default => "{$inquiry->client->full_name} still waits for other dates",
                },
                "{$inquiry->title()} for {$inquiry->client->full_name}.",
                route('project.projects.show', $inquiry, absolute: false),
                $isDelayed ? "inquiry:{$inquiry->id}:completion:{$since->getTimestamp()}" : "inquiry:{$inquiry->id}:schedule:".($latest->version ?? 0),
            ));
        }

        foreach ($this->project->toComplete()->with(['client', 'projects'])->get() as $inquiry) {
            $finished = $inquiry->projects->max('finished_at');

            if ($finished === null || $finished->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->projectCoordinators(), new WorkNotice(
                'reminder.completion',
                "{$inquiry->reference} still has to be completed",
                "Every project for {$inquiry->client->full_name} is finished. Complete the inquiry, so Accounting can ask for any balance.",
                route('project.projects.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:complete:{$finished->getTimestamp()}",
            ));
        }

        return $sent;
    }

    /** Materials to release, returns to check, and preorders past their arrival date. */
    private function supplies(CarbonInterface $before): int
    {
        $sent = 0;
        $supply = $this->notifier->supply();
        $release = $this->supply->toRelease()->where('status', InquiryStatus::PreparingMaterials)
            ->whereRaw(SupplyWork::READY_AT.' <= ?', [$before])->with(MaterialReleaseService::LOAD)->get();

        foreach ($release as $inquiry) {
            // One that waits for a revision, the job order or the installer is not theirs to move.
            if (MaterialReleaseService::blocker($inquiry) !== null) {
                continue;
            }

            $sent += $this->notifier->remindOnce($supply, new WorkNotice(
                'reminder.release',
                "{$inquiry->reference} still waits for its materials",
                "{$inquiry->title()} for {$inquiry->client->full_name}.",
                route('supply.releases.show', $inquiry, absolute: false),
                // One that goes back to a preorder and returns waits anew.
                "inquiry:{$inquiry->id}:release:{$inquiry->statusHistory->where('status', InquiryStatus::PreparingMaterials)->max('changed_at')?->getTimestamp()}",
            ));
        }

        $left = Inquiry::query()->where(fn (Builder $any) => $any
            ->whereIn('id', $this->supply->suppliesLeft()->select('id'))
            ->orWhereIn('id', $this->supply->stoneLeft()->select('id')));
        $sent += $this->laterMaterials($left, $before, 'materials to release', needsRelease: true);
        $sent += $this->laterMaterials($this->supply->toTakeBack(), $before, 'materials to take back', needsRelease: false);

        foreach ($this->supply->returns()->with(['client', 'projects'])->get() as $inquiry) {
            $refund = MaterialReleaseService::refundOf($inquiry);
            // A refund of nothing has no payments, so it was settled when the owner decided.
            $paid = $refund?->payments->whereNull('failed_at')->max('paid_at') ?? $refund?->decided_at;

            if ($paid === null || $paid->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($supply, new WorkNotice(
                'reminder.returns',
                "{$inquiry->reference} still has returns to check",
                "{$inquiry->title()} for {$inquiry->client->full_name}. Choose which released materials go back to stock.",
                route('supply.releases.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:returns",
            ));
        }

        $late = $this->supply->waitingPreorders()->whereDate('expected_at', '<', today())
            ->with(['inquiryItem.product', 'inquiryItem.project.inquiry.client', 'inquiryItem.project.inquiry.staff.user'])->get();

        foreach ($late as $preorder) {
            $inquiry = $preorder->inquiryItem->project->inquiry;
            $sales = $inquiry->assigned(Role::Sales);
            $notice = fn (?string $url): WorkNotice => new WorkNotice(
                'reminder.preorder',
                "{$preorder->inquiryItem->product->name} for {$inquiry->reference} is late",
                "It was expected {$preorder->expected_at?->format('M j, Y')}. Supply Operations records its arrival, or enters its new date.",
                $url,
                // A new date can be missed anew.
                "preorder:{$preorder->id}:{$preorder->expected_at?->toDateString()}",
            );
            $sent += $this->notifier->remindOnce($supply, $notice(route('supply.releases.show', $inquiry, absolute: false)));
            $sent += $sales === null ? 0 : $this->notifier->remindOnce([$sales], $notice($this->notifier->inquiryUrl($sales, $inquiry)));
        }

        return $sent;
    }

    /**
     * Materials to release or take back after the order went past material release.
     *
     * @param  Builder<Inquiry>  $orders
     */
    private function laterMaterials(Builder $orders, CarbonInterface $before, string $what, bool $needsRelease): int
    {
        $sent = 0;
        $orders = $orders->select('inquiries.*')->selectRaw(self::MATERIALS_CHANGED_AT.' as materials_changed_at', [(new Inquiry)->getMorphClass()])
            ->withCasts(['materials_changed_at' => 'datetime'])->with(MaterialReleaseService::LOAD)->get();

        foreach ($orders as $inquiry) {
            $changed = $inquiry->getAttribute('materials_changed_at');

            if ($changed === null || $changed->gt($before) || ($needsRelease && MaterialReleaseService::blocker($inquiry) !== null)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->supply(), new WorkNotice(
                'reminder.release',
                "{$inquiry->reference} still has {$what}",
                "{$inquiry->title()} for {$inquiry->client->full_name}.",
                route('supply.releases.show', $inquiry, absolute: false),
                "inquiry:{$inquiry->id}:{$what}:{$changed->getTimestamp()}",
            ));
        }

        return $sent;
    }

    private function moneySteps(CarbonInterface $before): int
    {
        $sent = 0;

        $refunds = Refund::query()->waiting()->where('created_at', '<=', $before)
            ->with(['quotation.inquiry.client', 'quotation.inquiry.projects', 'quotation.inquiry.staff.user'])->get();

        foreach ($refunds as $refund) {
            $inquiry = $refund->quotation->inquiry;
            $sent += $this->notifier->remindOnce($this->backups->approversOf($refund), new WorkNotice(
                'reminder.refund',
                "The refund for {$inquiry->client->full_name} still needs your decision",
                "{$inquiry->reference}, {$inquiry->title()}. ".Money::pesos($refund->amount).'.',
                route('owner.refunds.show', $refund, absolute: false),
                "refund:{$refund->id}",
            ));
        }

        foreach ($this->accounting->refundsToPay()->with(['quotation.inquiry.client', 'payments'])->get() as $refund) {
            // One that PayMongo is sending needs nothing from Accounting.
            if ($refund->left() <= 0 || $refund->updated_at->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->accounting(), new WorkNotice(
                'reminder.refund',
                "{$refund->quotation->inquiry->client->full_name} still waits for a refund",
                "{$refund->quotation->inquiry->reference}. ".Money::signed($refund->left()).' to pay back.',
                route('accounting.refunds', ['refund' => $refund->id], absolute: false),
                "refund:{$refund->id}:pay",
            ));
        }

        foreach ($this->accounting->open() as ['inquiry' => $inquiry, 'ledger' => $ledger]) {
            $since = collect([$inquiry->statusHistory->max('changed_at'), $ledger->quotation?->response?->responded_at])->filter()->max();

            if ($ledger->request !== null || $since === null || $since->gt($before)) {
                continue;
            }

            $sent += $this->notifier->remindOnce($this->notifier->accounting(), new WorkNotice(
                'reminder.payment',
                "{$inquiry->reference} still needs a payment request",
                "{$inquiry->title()} for {$inquiry->client->full_name}. ".Money::signed($ledger->due()['amount'] ?? 0).'.',
                route('accounting.payments', absolute: false),
                "inquiry:{$inquiry->id}:{$since->getTimestamp()}",
            ));
        }

        return $sent;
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
