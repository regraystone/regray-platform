<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\RefundDecision;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use App\Enums\SiteVisitDecision;
use App\Events\MarketingWorkChanged;
use App\Models\Inquiry;
use App\Models\InquiryStaff;
use App\Models\InstallerAssignment;
use App\Models\JobOrder;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Preorder;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Models\Schedule;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\StockItem;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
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
            alwaysMail: true,
        ));
    }

    /** @param  User|null  $by  Who cancelled it and needs no notice. None when everyone is told. */
    public function inquiryCancelled(Inquiry $inquiry, ?User $by): void
    {
        $this->tell([$inquiry->client->lead?->owner, ...$this->team($inquiry)], $inquiry, 'inquiry.cancelled', "{$inquiry->reference} was cancelled", "{$inquiry->title()} for {$inquiry->client->full_name}.", $by);
        $this->tell([...$this->operationsOf($inquiry), ...$this->installationOf($inquiry), ...$this->projectOf($inquiry)], $inquiry, 'inquiry.cancelled', "{$inquiry->reference} was cancelled", "{$inquiry->title()} for {$inquiry->client->full_name}. It needs no more work.", $by);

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
        $this->tellClient($inquiry, $by, $kind, 'Confirm your site visit', "Our team would like to visit on {$when}. Confirm it, or ask for another date.", url: route('client.calendar', ['visit' => $visit->id], absolute: false));
        $this->answerToRecord($visit, 'answer.waiting', "{$inquiry->client->full_name}’s site visit needs a recorded approval");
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
        $this->answerToRecord($quotation, 'answer.waiting', "{$inquiry->client->full_name}’s quotation {$quotation->name()} needs a recorded approval");
    }

    /** A client with no account cannot answer in the app, so the Records Coordinator records their yes. Once for each. */
    public function answerToRecord(Quotation|SiteVisit|Schedule $subject, string $kind, string $title): int
    {
        $inquiry = $subject->inquiry;

        if ($inquiry->client->user_id !== null) {
            return 0;
        }

        $item = match (true) {
            $subject instanceof Quotation => 'quotation-',
            $subject instanceof SiteVisit => 'visit-',
            default => 'schedule-',
        }.$subject->id;

        return $this->remindOnce($this->records(), new WorkNotice(
            $kind,
            $title,
            "{$inquiry->reference}, {$inquiry->title()}. They have no account, so record their yes with proof.",
            route('records.approvals', ['item' => $item], absolute: false),
            $item,
        ));
    }

    public function quotationAnswered(Quotation $quotation, QuotationResponseDecision $decision, ?string $reason): void
    {
        $inquiry = $quotation->inquiry;
        $name = $inquiry->client->full_name;

        $this->tell(
            $decision === QuotationResponseDecision::Approved ? [$inquiry->assigned(Role::Sales), ...$this->accounting()] : $this->team($inquiry),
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

    /** The Records Coordinator approved the order. Their note is for operations, so it goes with it. */
    public function orderVerified(Inquiry $inquiry, User $by, ?string $note): void
    {
        $this->tell($this->operations(), $inquiry, 'order.verified', "{$inquiry->reference} is ready for its job order", $note === null ? "{$inquiry->title()} for {$inquiry->client->full_name}." : "Note from {$by->name}: {$note}", $by);
    }

    /**
     * A revision the client approved changed what to prepare.
     *
     * @param  list<string>  $changes
     * @param  bool  $lostFile  Whether the file of its draft came off.
     */
    public function jobOrderChanged(Inquiry $inquiry, JobOrder $jobOrder, Quotation $quotation, array $changes, bool $lostFile): void
    {
        $this->tell($this->operations(), $inquiry, 'job_order.changed', "Update {$jobOrder->number}: {$inquiry->client->full_name} approved {$quotation->name()}", implode('. ', $changes).'.'.($lostFile ? ' The file was taken off the draft. Upload one with these changes.' : ''));
        $this->tell($this->projectOf($inquiry), $inquiry, 'job_order.changed', "{$inquiry->client->full_name} approved {$quotation->name()} for {$inquiry->reference}", implode('. ', $changes).'. Work on these waits for the updated job order.');
    }

    /** The client always gets this by email, with the billing statement. */
    /** The job order is out and the order is installed on site, so its installer comes next. */
    public function jobOrderIssued(Inquiry $inquiry, JobOrder $jobOrder, User $by): void
    {
        $target = $inquiry->target_date === null ? '' : ' Target date '.$inquiry->target_date->format('M j, Y').'.';

        $this->tell($this->installation(), $inquiry, 'job_order.issued', "{$inquiry->reference} is ready for its installer", "Job order {$jobOrder->number} for {$inquiry->client->full_name}, {$inquiry->title()}.{$target}", $by);
    }

    /**
     * The job order changed after it went out, so the installer checks it again and Supply
     * Operations sees what is left to release.
     *
     * @param  list<string>  $changes
     */
    public function jobOrderUpdated(Inquiry $inquiry, JobOrder $jobOrder, array $changes, User $by): void
    {
        $this->tell($this->installationOf($inquiry), $inquiry, 'job_order.updated', "{$jobOrder->number} for {$inquiry->reference} was updated", implode('. ', $changes).'. Ask the installer to check it again.', $by);
        $this->tell($this->projectOf($inquiry), $inquiry, 'job_order.updated', "{$jobOrder->number} for {$inquiry->reference} was updated", implode('. ', $changes).'. Check if the dates still fit.', $by);

        if (MaterialReleaseService::reached($inquiry->loadMissing('statusHistory'))) {
            $this->tell($this->supply(), $inquiry, 'job_order.updated', "{$jobOrder->number} for {$inquiry->reference} was updated", implode('. ', $changes).'. Check what to release or take back.', $by);
        }
    }

    /**
     * The order's materials can be prepared: its materials list is in, or its
     * job order is out with nothing to install.
     */
    public function materialsReady(Inquiry $inquiry, User $by, bool $listed): void
    {
        $target = $inquiry->target_date === null ? '' : ' Target date '.$inquiry->target_date->format('M j, Y').'.';
        $from = $listed ? 'The installers listed what they need' : "Job order {$inquiry->jobOrder?->number}, with nothing to install";

        $this->tell($this->supply(), $inquiry, 'materials.ready', "{$inquiry->reference} is ready for its materials", "{$from}. {$inquiry->client->full_name}, {$inquiry->title()}.{$target}", $by);
    }

    /** Every material is out, so the order waits for its schedule. */
    public function materialsReleased(Inquiry $inquiry): void
    {
        $target = $inquiry->target_date === null ? '' : ' The client’s target is '.$inquiry->target_date->format('M j, Y').'.';

        $this->tell($this->projectCoordinators(), $inquiry, 'materials.released', "{$inquiry->reference} is ready for its schedule", "Every material is released for {$inquiry->client->full_name}, {$inquiry->title()}. Set the dates and send them for approval.{$target}");
    }

    /** A stone broke after the materials went out and there is none to replace it, so a target date may be missed. */
    public function replacementOrdered(Inquiry $inquiry, string $stone, string $expected): void
    {
        $this->tell($this->projectCoordinators(), $inquiry, 'stock.replacement', "{$inquiry->reference} waits for a new {$stone}", "The one released broke and there is none in stock. A new one arrives {$expected}. Mark the inquiry Delayed if a target date will be missed.");
    }

    /**
     * A version of the schedule went to the client.
     *
     * @param  bool  $changed  Whether it replaces one they saw before.
     */
    public function scheduleSent(Inquiry $inquiry, Schedule $schedule, User $by, bool $changed): void
    {
        $ends = $schedule->endsOn();
        $done = $ends === null ? '' : ' Done by '.$ends->format('D, M j').'.';
        $delivery = 'Delivery '.ScheduleService::deliveryText($schedule).'.';

        $this->tell([$inquiry->assigned(Role::Sales), ...$this->installation()], $inquiry, $changed ? 'schedule.changed' : 'schedule.set', $changed ? "The schedule of {$inquiry->reference} changed" : "{$inquiry->reference} has a schedule", trim("{$delivery}{$done} ".($schedule->reason ?? '').' It waits for the client’s approval.'), $by);
        $this->tellClient($inquiry, $by, $changed ? 'schedule.changed' : 'schedule.set', $changed ? 'Approve your new schedule' : 'Approve your schedule', "{$inquiry->reference}, {$inquiry->title()}. {$delivery}{$done} Approve the dates, or ask for another date.", url: route('client.schedules.show', $inquiry, absolute: false));
        $this->answerToRecord($schedule, 'answer.waiting', "{$inquiry->client->full_name}’s schedule needs a recorded approval");
    }

    public function scheduleAnswered(Inquiry $inquiry, Schedule $schedule, ScheduleDecision $decision, ?string $reason): void
    {
        $name = $inquiry->client->full_name;

        $this->tell([...$this->projectCoordinators(), ...$this->installation(), $inquiry->assigned(Role::Sales)], $inquiry, "schedule.{$decision->value}", $decision === ScheduleDecision::Approved
            ? "{$name} approved the schedule of {$inquiry->reference}"
            : "{$name} asked for another date for {$inquiry->reference}", $reason ?? "{$schedule->name()}. Work can start on these dates.");
    }

    /** The client still has not answered the schedule. */
    public function scheduleReminder(Inquiry $inquiry, Schedule $schedule, int $day): int
    {
        $client = $inquiry->client->user;

        if ($client === null) {
            return $this->answerToRecord($schedule, 'reminder.answer', "{$inquiry->client->full_name}’s approval of the schedule is still not recorded");
        }

        return $this->remindOnce([$client], new WorkNotice('schedule.reminder', 'Your schedule is waiting for your approval', "{$inquiry->reference}, {$inquiry->title()}. Work starts only after you approve the dates. Delivery ".ScheduleService::deliveryText($schedule).'.', route('client.schedules.show', $inquiry, absolute: false), "schedule:{$schedule->id}:{$day}", alwaysMail: true));
    }

    /** The target completion passed with work unfinished. Only the Project Coordinator hears, once for each approved version. */
    public function scheduleOverdue(Inquiry $inquiry, Schedule $schedule): int
    {
        return $this->remindOnce($this->projectCoordinators(), new WorkNotice(
            'schedule.overdue',
            "{$inquiry->reference} is overdue",
            "{$inquiry->title()} for {$inquiry->client->full_name} was to be finished {$schedule->endsOn()?->format('D, M j')}. Mark it Delayed, or change the dates.",
            route('project.projects.show', $inquiry, absolute: false),
            "schedule:{$schedule->id}:overdue",
        ));
    }

    /**
     * A delivery or a project starts tomorrow.
     *
     * @param  string  $what  "The delivery" or "Lobby floor".
     * @param  string|null  $toClient  What the client reads instead of $when, which may name the installer.
     */
    public function dateComing(Inquiry $inquiry, string $what, string $when, string $subject, ?string $toClient = null): int
    {
        $staff = [$inquiry->assigned(Role::Sales), $inquiry->assigned(Role::Draftsman), ...$this->projectCoordinators()];
        $sent = 0;

        foreach (collect($staff)->filter()->unique('id') as $user) {
            $sent += $this->remindOnce([$user], new WorkNotice('reminder.schedule', "{$inquiry->reference}: {$what} is tomorrow", "{$when}. {$inquiry->client->full_name}, {$inquiry->title()}.", $this->inquiryUrl($user, $inquiry), $subject));
        }

        $client = $inquiry->client->user;

        return $sent + ($client === null ? 0 : $this->remindOnce([$client], new WorkNotice('reminder.schedule', "{$what} is tomorrow", ($toClient ?? $when).". {$inquiry->reference}, {$inquiry->title()}.", subject: $subject)));
    }

    /** The Project Coordinator needs someone else in an installer's place. */
    public function installerChangeRequested(Inquiry $inquiry, InstallerAssignment $assignment, User $by, string $reason): void
    {
        $this->tell($this->installation(), $inquiry, 'installer.change_requested', "Reassign {$assignment->installer->name} on {$inquiry->reference}", "{$by->name} asks for another installer for {$inquiry->title()}. {$reason}", $by);
    }

    /** The work moved on, paused or resumed. Only the client hears it here, and never why. */
    public function statusChanged(Inquiry $inquiry, ?User $by): void
    {
        $this->tellClient($inquiry, $by, 'inquiry.status_changed', "Your project moved to {$inquiry->status->clientLabel()}", "{$inquiry->reference}, {$inquiry->title()}.".($inquiry->status === InquiryStatus::OnHold ? ' Your sales person can tell you more.' : ''));
    }

    /** Only the installer's days changed, so the client is not asked. */
    public function installerDaysChanged(Inquiry $inquiry, string $installer, string $days, User $by): void
    {
        $this->tell($this->installation(), $inquiry, 'installer.dates', "{$installer} has other days on {$inquiry->reference}", "{$days}, for {$inquiry->title()}. The client’s dates did not change.", $by);
    }

    /**
     * Someone else is the installer now, with the same dates.
     *
     * @param  array{reference: string, days: string}|null  $clash  Where the new one is already booked on those days.
     */
    public function installerReplaced(Inquiry $inquiry, string $was, string $now, ?array $clash, User $by): void
    {
        $this->tell($this->projectOf($inquiry), $inquiry, 'installer.replaced', "{$now} replaces {$was} on {$inquiry->reference}", $clash === null
            ? "The new installer for {$inquiry->title()}. No other order has them on the same days."
            : "{$now} is also booked on {$clash['days']} for {$clash['reference']}. Move the dates of one of the two orders.", $by);
    }

    /** A target date will be missed. The reason is the staff's own and the client never sees it. */
    public function inquiryDelayed(Inquiry $inquiry, User $by, string $reason): void
    {
        $owners = User::role(Role::Owner->value)->active()->get();

        $this->tell([$inquiry->assigned(Role::Sales), ...$owners], $inquiry, 'inquiry.delayed', "{$inquiry->reference} is delayed", "{$inquiry->title()} for {$inquiry->client->full_name}. {$reason}", $by);
        $this->tellClient($inquiry, $by, 'inquiry.delayed', 'Your project is delayed', "{$inquiry->reference}, {$inquiry->title()}. Your sales person can tell you more.");
    }

    /** A material was added, changed or removed after the list went to Supply Operations. */
    public function suppliesChanged(Inquiry $inquiry, string $change, User $by): void
    {
        $this->tell($this->supply(), $inquiry, 'supplies.changed', "The materials list of {$inquiry->reference} changed", $change, $by);
    }

    /**
     * An order needs stone, or a returned piece of furniture, that is not in the inventory.
     *
     * @param  list<string>  $short
     * @param  list<Product>  $products
     * @param  bool  $wasReleased  It was with the project, so the Project Coordinator hears too.
     * @param  string|null  $once  Names what it is about when each person hears it only once.
     */
    public function stockShort(Inquiry $inquiry, array $short, array $products, bool $wasReleased = false, ?string $once = null): void
    {
        $types = array_unique(array_map(fn (Product $product): string => $product->type->value, $products));
        $next = match (true) {
            $types === [ProductType::Furniture->value] => 'Sales sends a revision without it, because a returned piece cannot be ordered again.',
            count($types) > 1 => 'Sales sends a revision with the stone as a preorder and without the furniture.',
            default => 'Sales sends a revision with it as a preorder.',
        };
        $what = $types === [ProductType::Furniture->value] ? 'Furniture is not' : (count($types) > 1 ? 'Not enough stone and furniture' : 'Not enough stone');

        $this->tell([$inquiry->assigned(Role::Sales), ...$this->supplyOf($inquiry), ...($wasReleased ? $this->projectOf($inquiry) : [])], $inquiry, 'stock.short', "{$what} in stock for {$inquiry->reference}", implode('. ', $short).". {$next}", once: $once);
    }

    /** The client could not approve a quotation, because its stone or returned furniture is gone. Told once for each. */
    public function approvalStopped(Quotation $quotation, Product $product): void
    {
        $inquiry = $quotation->inquiry;

        $this->stockShort($inquiry, ["{$inquiry->client->full_name} could not approve {$quotation->name()}: {$product->name} is no longer in stock"], [$product], once: "stock-short:{$quotation->id}:{$product->id}");
    }

    /** Sales hears once for each revision, so they send a new one with the stone as a preorder, or without the returned furniture. */
    public function stoneTaken(Inquiry $inquiry, Quotation $quotation, Product $product): void
    {
        $sales = $inquiry->assigned(Role::Sales);

        if ($sales === null) {
            return;
        }

        $this->remindOnce([$sales], new WorkNotice(
            'stock.taken',
            "{$product->name} is no longer in stock for {$inquiry->reference}",
            "{$inquiry->client->full_name} approved {$quotation->name()} but has not paid, and another order took ".($product->type === ProductType::Furniture
                ? "the piece. Send a revision without {$product->name}."
                : "the stone. Send a revision with {$product->name} as a preorder and its new date.").' The owner and the client approve it before the client pays.',
            $this->inquiryUrl($sales, $inquiry),
            "stock-taken:{$quotation->id}:{$product->id}",
        ));
    }

    /** A supply dropped to its low-stock level. */
    public function lowStock(StockItem $item, int $level, float $left): void
    {
        Notification::send($this->supply(), new WorkNotice(
            'stock.low',
            "{$item->product->name} is low",
            StockItem::number($left).' left, at or below the level of '.$level.'.',
            route('supply.inventory', ['show' => 'materials', 'search' => $item->product->name], absolute: false),
            "stock:{$item->id}",
        ));
    }

    /** A payment or a revision made a preorder, so Supply Operations orders the stone now. */
    public function preorderToOrder(Preorder $preorder, Inquiry $inquiry, string $what): void
    {
        $expected = $preorder->expected_at === null ? '' : " The client was told it arrives {$preorder->expected_at->format('M j, Y')}.";

        Notification::send($this->supply(), new WorkNotice(
            'preorder.to_order',
            "Order {$what} for {$inquiry->reference}",
            "{$inquiry->client->full_name}, {$inquiry->title()}.{$expected}",
            // It opens here even before the order reaches material release.
            route('supply.releases.show', $inquiry, absolute: false),
            "preorder:{$preorder->id}",
        ));
    }

    /** Sales and the client hear a new arrival date, with its reason. So does the Project Coordinator when it can move their schedule. */
    public function preorderDateChanged(Preorder $preorder, Inquiry $inquiry, string $name, string $date, string $reason, User $by): void
    {
        $this->tell([$inquiry->assigned(Role::Sales), ...$this->projectOf($inquiry)], $inquiry, 'preorder.date_changed', "{$name} for {$inquiry->reference} now arrives {$date}", $reason, $by);
        $this->tellClient($inquiry, $by, 'preorder.date_changed', "{$name} now arrives {$date}", "{$inquiry->reference}, {$inquiry->title()}. {$reason}");
    }

    public function preorderArrived(Inquiry $inquiry, string $name, User $by): void
    {
        $this->tell([$inquiry->assigned(Role::Sales), ...$this->operationsOf($inquiry), ...$this->projectOf($inquiry)], $inquiry, 'preorder.arrived', "{$name} arrived for {$inquiry->reference}", "{$inquiry->client->full_name}, {$inquiry->title()}.", $by);
    }

    /** The refund of a cancelled order is paid, and some of its materials were released. */
    public function returnsToCheck(Inquiry $inquiry): void
    {
        $this->tell($this->supply(), $inquiry, 'stock.returns', "Check what comes back from {$inquiry->reference}", "The refund for {$inquiry->client->full_name} is paid. Choose which released materials go back to stock.");
    }

    public function paymentRequested(PaymentRequest $request, Inquiry $inquiry, User $by): void
    {
        $amount = Money::pesos($request->amount);

        $this->tellClient($inquiry, $by, 'payment.requested', "{$request->name()} of {$amount}", "{$inquiry->reference}, {$inquiry->title()}. The billing statement shows how to pay.", fileId: $request->billing_file_id);
    }

    /**
     * @param  User|null  $by  None when PayMongo confirmed it.
     * @param  bool  $completesInitial  It completed the initial payment, so the order waits for its check.
     */
    public function paymentConfirmed(Payment $payment, Inquiry $inquiry, PaymentLedger $ledger, ?User $by, bool $completesInitial = false): void
    {
        $amount = Money::pesos($payment->amount);
        $rest = $ledger->balance() === 0 ? 'Fully paid.' : 'Still to pay: '.Money::signed($ledger->balance()).'.';

        $this->tell([$inquiry->assigned(Role::Sales)], $inquiry, 'payment.confirmed', "{$inquiry->client->full_name} paid {$amount}", "{$inquiry->reference}, {$inquiry->title()}. {$rest}", $by);

        if ($completesInitial) {
            $this->tell($this->records(), $inquiry, 'payment.confirmed', "{$inquiry->reference} is ready for its order check", "{$inquiry->client->full_name} paid the initial payment. {$inquiry->title()}.", $by);
        }
        $this->tellClient($inquiry, $by, 'payment.confirmed', "We received your payment of {$amount}", "{$inquiry->reference}, {$inquiry->title()}. {$rest}");
    }

    /** The client always gets this by email. A step that is late also goes to Sales and Accounting. */
    public function paymentReminder(PaymentRequest $request, Inquiry $inquiry, PaymentLedger $ledger, ?User $by): void
    {
        $amount = Money::signed($ledger->due()['amount'] ?? 0);
        $late = $request->daysLate();
        $since = $late > 0 ? "It was due on {$request->dueOn()?->format('F j')}." : 'We asked for it on '.LocalTime::from($request->created_at)->format('F j').'.';

        $this->tellClient($inquiry, $by, 'payment.reminder', "Reminder: {$request->name()} of {$amount}", "{$inquiry->reference}, {$inquiry->title()}. {$since}", fileId: $request->billing_file_id, toEmailOnRecord: true);

        if ($late > 0) {
            $this->tell([$inquiry->assigned(Role::Sales), ...$this->accounting()], $inquiry, 'payment.overdue', "{$inquiry->client->full_name} has not paid ".lcfirst($request->name())." of {$amount}", "{$inquiry->reference}, {$inquiry->title()}. ".("{$late} ".str('day')->plural($late).' late. ').'We reminded the client.', $by);
        }
    }

    /** The owner, or their backup, always gets this by email too, since nothing moves until they decide. */
    public function refundRequested(Refund $refund, User $by): void
    {
        $inquiry = $refund->quotation->inquiry;

        Notification::send($this->backups->approversOf($refund), new WorkNotice(
            'refund.requested',
            "Refund for {$inquiry->client->full_name} needs your approval",
            "{$inquiry->reference}, {$inquiry->title()}. ".Money::pesos($refund->amount).", from {$by->name}.",
            route('owner.refunds.show', $refund, absolute: false),
            subject: "refund:{$refund->id}",
            alwaysMail: true,
        ));

        // The work waits for the owner's decision.
        $this->tell([...$this->operationsOf($inquiry), ...$this->installationOf($inquiry), ...$this->projectOf($inquiry)], $inquiry, 'refund.requested', "Stop work on {$inquiry->reference}", "{$by->name} asked to cancel it and refund {$inquiry->client->full_name}. Wait for the owner's decision.", $by);
    }

    public function refundDecided(Refund $refund, User $by, RefundDecision $decision, ?string $reason): void
    {
        $inquiry = $refund->quotation->inquiry;
        $amount = Money::pesos($refund->amount);

        if ($decision === RefundDecision::Declined) {
            $this->tell([$inquiry->assigned(Role::Sales), ...$this->accounting(), ...$this->supply(), ...$this->operationsOf($inquiry), ...$this->installationOf($inquiry), ...$this->projectOf($inquiry)], $inquiry, 'refund.declined', "{$by->name} declined the refund for {$inquiry->client->full_name}", trim("Work on {$inquiry->reference} continues. {$reason}"), $by);
            // The reason is the staff's own and the client never sees it.
            $this->tellClient($inquiry, $by, 'refund.declined', 'Your refund was not approved', "Work on {$inquiry->reference}, {$inquiry->title()}, continues. Your sales person can tell you more.");

            return;
        }

        $title = "{$by->name} approved the refund for {$inquiry->client->full_name}";
        $this->tell([$inquiry->assigned(Role::Sales)], $inquiry, 'refund.approved', $title, "{$inquiry->reference}, {$inquiry->title()}. {$amount}.", $by);
        // Supply never sees money.
        $this->tell($this->supply(), $inquiry, 'refund.approved', $title, "{$inquiry->reference}, {$inquiry->title()}.", $by);
        $this->refundReady($refund);
    }

    /** An approved refund that Accounting pays now. */
    public function refundReady(Refund $refund): void
    {
        if (Money::centavos($refund->amount) === 0) {
            return;
        }

        $inquiry = $refund->quotation->inquiry;
        $amount = Money::pesos($refund->amount);

        Notification::send($this->accounting(), new WorkNotice(
            'refund.approved',
            "Pay back {$amount} to {$inquiry->client->full_name}",
            "{$inquiry->reference}, {$inquiry->title()}.",
            route('accounting.refunds', ['refund' => $refund->id], absolute: false),
            "refund:{$refund->id}",
        ));
        $this->tellClient($inquiry, null, 'refund.approved', "Your refund of {$amount} was approved", "{$inquiry->reference}, {$inquiry->title()}. We tell you when it is sent.");
    }

    public function refundPaid(Refund $refund, Inquiry $inquiry): void
    {
        $amount = Money::pesos($refund->amount);

        $this->tell([$inquiry->assigned(Role::Sales)], $inquiry, 'refund.paid', "{$inquiry->client->full_name} got {$amount} back", "{$inquiry->reference}, {$inquiry->title()}.");
        $this->tellClient($inquiry, null, 'refund.paid', "We sent your refund of {$amount}", "{$inquiry->reference}, {$inquiry->title()}. A bank or e-wallet can take a few days to show it.");
    }

    /** PayMongo could not send part of a refund, so Accounting has to. */
    public function refundFailed(Refund $refund, RefundPayment $row): void
    {
        Notification::send($this->accounting(), new WorkNotice(
            'refund.failed',
            "PayMongo could not refund {$refund->quotation->inquiry->client->full_name}",
            Money::pesos($row->amount).' was not sent. Try again, or pay it by bank transfer or check.',
            route('accounting.refunds', ['refund' => $refund->id], absolute: false),
            "refund:{$refund->id}",
        ));
    }

    public function inquiryCompleted(Inquiry $inquiry, ?User $by): void
    {
        $owners = User::role(Role::Owner->value)->active()->get();

        $this->tell([$inquiry->assigned(Role::Sales), ...$owners, ...$this->accounting()], $inquiry, 'inquiry.completed', "{$inquiry->reference} is completed", "{$inquiry->title()} for {$inquiry->client->full_name}.", $by);
        $this->tellClient($inquiry, $by, 'inquiry.completed', 'Your project is completed', "{$inquiry->reference}, {$inquiry->title()}.");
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
    public function accounting(): Collection
    {
        return User::role(Role::Accounting->value)->active()->get();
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

    /** @return Collection<int, User> */
    public function records(): Collection
    {
        return User::role(Role::RecordsCoordinator->value)->active()->get();
    }

    /** @return Collection<int, User> */
    public function operations(): Collection
    {
        return User::role(Role::OperationsCoordinator->value)->active()->get();
    }

    /** @return Collection<int, User> */
    public function installation(): Collection
    {
        return User::role(Role::InstallationCoordinator->value)->active()->get();
    }

    /** @return Collection<int, User> */
    public function supply(): Collection
    {
        return User::role(Role::SupplyOperations->value)->active()->get();
    }

    /** @return Collection<int, User> */
    public function projectCoordinators(): Collection
    {
        return User::role(Role::ProjectCoordinator->value)->active()->get();
    }

    /**
     * The Operations Coordinators, once the inquiry has reached them.
     *
     * @return Collection<int, User>
     */
    private function operationsOf(Inquiry $inquiry): Collection
    {
        return $inquiry->statusHistory()->where('status', InquiryStatus::ForJobOrder)->exists() ? $this->operations() : new Collection;
    }

    /**
     * Supply Operations, once the inquiry is paid.
     *
     * @return Collection<int, User>
     */
    private function supplyOf(Inquiry $inquiry): Collection
    {
        return $inquiry->statusHistory()->whereIn('status', InquiryStatus::paidAndWaiting())->exists() ? $this->supply() : new Collection;
    }

    /**
     * The Project Coordinators, once the inquiry has reached them.
     *
     * @return Collection<int, User>
     */
    private function projectOf(Inquiry $inquiry): Collection
    {
        return $inquiry->statusHistory()->where('status', InquiryStatus::NotStarted)->exists() ? $this->projectCoordinators() : new Collection;
    }

    /**
     * The Installation Coordinators, once the inquiry has reached them.
     *
     * @return Collection<int, User>
     */
    private function installationOf(Inquiry $inquiry): Collection
    {
        return $inquiry->statusHistory()->where('status', InquiryStatus::AssigningInstallers)->exists() ? $this->installation() : new Collection;
    }

    /** The page of an inquiry that this person can open. */
    public function inquiryUrl(User $user, Inquiry $inquiry): ?string
    {
        return match (true) {
            $user->isAdministrator() => route('owner.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::LeadsClaim->value) => route('marketing.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::QuotationsSubmit->value) => route('sales.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::InquiriesViewAll->value) => route('owner.inquiries.show', $inquiry, absolute: false),
            $user->can(Permission::PaymentsManage->value) => route('accounting.inquiries.show', $inquiry, absolute: false),
            // An order waiting for its job order, or for its update, opens on it.
            $user->can(Permission::JobOrdersCreate->value) => $inquiry->statusHistory()->where('status', InquiryStatus::ForJobOrder)->exists()
                ? route('operations.job-orders.show', $inquiry, absolute: false)
                : null,
            // An order that reached its installers opens on them.
            $user->can(Permission::InstallersAssign->value) => $inquiry->statusHistory()->where('status', InquiryStatus::AssigningInstallers)->exists()
                ? route('installation.assignments.show', $inquiry, absolute: false)
                : null,
            // An order at its materials, or whose returns wait, opens on the release.
            $user->can(Permission::MaterialsRelease->value) => match (true) {
                $inquiry->statusHistory()->where('status', InquiryStatus::PreparingMaterials)->exists() => route('supply.releases.show', $inquiry, absolute: false),
                $inquiry->statusHistory()->whereIn('status', InquiryStatus::paidAndWaiting())->exists() => route('supply.inquiries.show', $inquiry, absolute: false),
                // They open it from its initial payment on.
                default => null,
            },
            // An order opens on its project once every material is released.
            $user->can(Permission::SchedulesManage->value) => $inquiry->statusHistory()->where('status', InquiryStatus::NotStarted)->exists()
                ? route('project.projects.show', $inquiry, absolute: false)
                : null,
            // An order waiting for its check opens on the checklist.
            $user->can(Permission::OrdersVerify->value) => in_array($inquiry->status, InquiryStatus::paidAndWaiting(), true) && ! $inquiry->orderVerification()->exists()
                ? route('records.checks.show', $inquiry, absolute: false)
                : route('records.inquiries.show', $inquiry, absolute: false),
            // The draftsman opens only the inquiries they are assigned to.
            $user->hasRole(Role::Draftsman->value) => $inquiry->staff()->where('user_id', $user->id)->exists()
                ? route('draftsman.inquiries.show', $inquiry, absolute: false)
                : null,
            default => null,
        };
    }

    public function calendarUrl(User $user, SiteVisit $visit): string
    {
        return $user->can(Permission::SiteVisitsManage->value) && ! $user->isAdministrator()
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
     * @param  string|null  $once  Names what it is about when each person hears it only once.
     */
    private function tell(iterable $people, Inquiry $inquiry, string $kind, string $title, string $body, ?User $except = null, ?string $once = null): void
    {
        collect($people)
            ->filter(fn (?User $user): bool => $user !== null && ($except === null || $user->isNot($except)))
            ->unique('id')
            ->each(function (User $user) use ($inquiry, $kind, $title, $body, $once): void {
                $notice = new WorkNotice($kind, $title, $body, $this->inquiryUrl($user, $inquiry), $once ?? "inquiry:{$inquiry->id}");
                $once === null ? $user->notify($notice) : $this->remindOnce([$user], $notice);
            });
    }

    /**
     * Clients always get these by email, whatever their switch says.
     *
     * @param  bool  $toEmailOnRecord  A client with no account is emailed at the address on their client record.
     */
    private function tellClient(Inquiry $inquiry, ?User $by, string $kind, string $title, string $body, ?int $fileId = null, bool $toEmailOnRecord = false, ?string $url = null): void
    {
        $client = $inquiry->client->user;
        $notice = new WorkNotice($kind, $title, $body, $url, subject: "inquiry:{$inquiry->id}", alwaysMail: true, fileId: $fileId);

        if ($client !== null && $client->isNot($by)) {
            $client->notify($notice);
        }

        $email = $client === null && $toEmailOnRecord ? $inquiry->client->contact(ContactType::Email) : null;

        if ($email !== null) {
            Notification::route('mail', $email)->notify($notice);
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
            $client->notify(new WorkNotice($kind, $title, $toClient ?? $body, subject: $subject, alwaysMail: true));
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
