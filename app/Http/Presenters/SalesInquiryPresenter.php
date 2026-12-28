<?php

namespace App\Http\Presenters;

use App\Enums\ContactType;
use App\Enums\InquiryDecisionType;
use App\Enums\InquiryStatus;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationSource;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\ApprovalBackups;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use App\Services\RefundService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\PhoneNumber;
use App\Support\QuotationTotals;
use App\Support\SalesStep;
use Illuminate\Support\Str;

/** What the sales person's page of an inquiry adds: how far it is, and what they can do now. */
class SalesInquiryPresenter
{
    /** The pages of an inquiry, by their name in the address. */
    private const array TABS = ['overview', 'projects', 'quotations', 'payments', 'materials', 'documents', 'activity'];

    /** What it reads besides InquiryPresenter::DETAIL and SalesWork::STEP. */
    public const array MORE = [
        'quotations.letters.uploader', 'quotations.createdBy', 'quotations.approval.decidedBy', 'quotations.items', 'quotations.fees',
        'projects.files.uploader', 'projects.items.product.images.file', 'projects.items.product.stone.stoneType', ...PaymentPresenter::MORE,
        'paymentRequests.billingFile.uploader', 'paymentRequests.payments.receipt.uploader', 'paymentRequests.payments.invoice.uploader', 'refunds.payments.proof.uploader',
        'orderVerification.verifiedBy', 'jobOrder.createdBy', 'jobOrder.file.uploader',
    ];

    /** What row() reads besides SalesWork::STEP. */
    /** What listed() needs. */
    public const array LISTED = ['client.contacts', ...PaymentLedger::LOAD];

    public const array ROW = [...self::LISTED, 'conversation'];

    /** The target date is close from this many days before it. */
    private const int DUE_SOON_DAYS = 7;

    /** The page to open, or the first one when the address has no such page. */
    public static function tab(mixed $asked): string
    {
        return in_array($asked, self::TABS, true) ? $asked : self::TABS[0];
    }

    /** @return array<string, mixed> */
    public static function of(Inquiry $inquiry): array
    {
        $latest = $inquiry->latestQuotation();
        // The owner's backup is told instead, while there is one.
        $owners = $latest?->state() === QuotationState::Waiting
            ? app(ApprovalBackups::class)->approversOf($latest)->pluck('name')
            : User::role(Role::Owner->value)->active()->limit(2)->pluck('name');
        // With more than one owner, any of them can decide.
        $owner = $owners->count() === 1 ? $owners->first() : 'The owner';

        return [
            'sent' => LocalTime::from($inquiry->created_at)->format('M j, Y'),
            'facts' => self::facts($inquiry, $latest),
            'next' => self::next($inquiry, $latest, $owner),
            'steps' => self::steps($inquiry, $owner),
            'update' => self::update($inquiry),
            'quote' => self::quote($inquiry, $latest),
            'payments' => PaymentPresenter::money($inquiry),
            'quotations' => array_values($inquiry->quotations->map(fn (Quotation $quotation): array => QuotationPresenter::summary($quotation))->all()),
            'breakdown' => $latest === null ? null : QuotationPresenter::breakdown($latest),
            'documents' => self::documents($inquiry),
            'can_visit' => $inquiry->isNegotiating() && ! $inquiry->siteVisits->contains(fn (SiteVisit $visit): bool => SiteVisitService::isOpen($visit)),
        ];
    }

    /**
     * An inquiry in the sales person's list, with what its menu offers.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry, User $user): array
    {
        return [
            ...self::listed($inquiry),
            'update' => self::update($inquiry),
            'can_edit' => $user->can('edit', $inquiry),
            'chat_id' => $inquiry->conversation?->id,
        ];
    }

    /**
     * The columns every inquiry list shares: Sales, Marketing and the Owner.
     * Needs what LISTED lists.
     *
     * @return array{reference: string, title: string, client: string, contact: string|null, date: string, due: array<string, string>|null, badges: list<array{label: string, tone: string}>}
     */
    public static function listed(Inquiry $inquiry): array
    {
        $phone = $inquiry->client->contact(ContactType::Phone);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'contact' => $phone === null ? null : PhoneNumber::display($phone),
            'date' => LocalTime::from($inquiry->created_at)->format('M j, Y'),
            'due' => self::due($inquiry),
            'badges' => self::badges($inquiry),
        ];
    }

    /**
     * The inquiry status, and the payment status beside it once the client has
     * approved a quotation.
     *
     * @return list<array{label: string, tone: string}>
     */
    private static function badges(Inquiry $inquiry): array
    {
        $isPaying = in_array($inquiry->status, InquiryStatus::payments(), true);

        return array_map(
            fn (InquiryStatus $status): array => ['label' => $status->label(), 'tone' => $status->tone()],
            array_filter([$isPaying ? InquiryStatus::Quoted : $inquiry->status, $inquiry->paymentStatus()]),
        );
    }

    /**
     * How close the target date is, while the inquiry is open.
     *
     * @return array{label: string, tone: string, note: string}|null
     */
    private static function due(Inquiry $inquiry): ?array
    {
        if ($inquiry->target_date === null || ! in_array($inquiry->status, InquiryStatus::open(), true)) {
            return null;
        }

        $days = (int) LocalTime::now()->startOfDay()->diffInDays(LocalTime::parse($inquiry->target_date->format('Y-m-d')));
        $count = abs($days).' '.Str::plural('day', abs($days));

        return match (true) {
            $days < 0 => ['label' => 'Overdue', 'tone' => 'rose', 'note' => "{$count} late"],
            $days <= self::DUE_SOON_DAYS => ['label' => 'Due soon', 'tone' => 'amber', 'note' => $days === 0 ? 'Today' : "{$count} left"],
            default => ['label' => 'On track', 'tone' => 'green', 'note' => "{$count} left"],
        };
    }

    /**
     * The four figures at the top of the page.
     *
     * @return list<array{label: string, value: string, note: string, badge: array<string, string>|null}>
     */
    private static function facts(Inquiry $inquiry, ?Quotation $latest): array
    {
        $fact = fn (string $label, string $value, string $note, ?array $badge = null): array => ['label' => $label, 'value' => $value, 'note' => $note, 'badge' => $badge];
        $due = self::due($inquiry);
        $visit = $inquiry->siteVisits->first(fn (SiteVisit $visit): bool => $visit->state() !== SiteVisitState::Cancelled);
        $when = $visit === null ? '' : self::when($visit);
        $draftsman = $inquiry->assigned(Role::Draftsman)?->name;
        $with = $draftsman === null ? '' : "With {$draftsman}";
        $status = $inquiry->status === InquiryStatus::OnHold ? $inquiry->statusBefore(InquiryStatus::OnHold) : $inquiry->status;

        return [
            $latest === null
                ? $fact('Quotation total', 'None yet', 'R1 is not started')
                : $fact('Quotation total', Money::pesos($latest->total), "{$latest->name()}, ".($latest->state() === QuotationState::Waiting ? 'waiting for the owner' : lcfirst($latest->state()->label()))),
            ($share = $latest === null ? null : QuotationPresenter::initial($latest)) === null
                ? $fact('Initial payment', 'None yet', 'Set in the quotation')
                : $fact('Initial payment', Money::pesos(Money::decimal(QuotationTotals::of($latest)->initial)), str_ends_with($share, '%') ? "{$share} of the total" : 'A fixed amount'),
            $inquiry->target_date === null
                ? $fact('Target date', 'Not set', 'The client gave no date')
                : $fact('Target date', $inquiry->target_date->format('M j, Y'), $due['note'] ?? '', $due === null ? null : ['label' => $due['label'], 'tone' => $due['tone']]),
            match ($visit?->state()) {
                null => $fact('Site visit', 'None', in_array($status, [InquiryStatus::Pending, ...InquiryStatus::inNegotiation()], true) ? 'If one is needed' : 'Not needed'),
                SiteVisitState::Visited => $fact('Site visit', 'Done '.LocalTime::shortDay($visit->starts_at), $with),
                SiteVisitState::AnotherDate, SiteVisitState::Passed => $fact('Site visit', $visit->state()->label(), "Was {$when}"),
                default => $fact('Site visit', $when, $visit->state()->label()),
            },
        ];
    }

    /**
     * What happens next, and the site visit or quotation it is about.
     *
     * @return array{title: string, text: string, tone: string, mine: bool, visit: array{id: int, label: string}|null}
     */
    private static function next(Inquiry $inquiry, ?Quotation $latest, string $owner): array
    {
        $step = SalesStep::of($inquiry);
        $state = $latest?->state();
        $reason = fn (InquiryStatus $status): string => (string) $inquiry->statusHistory->last(fn (InquiryStatusHistory $row): bool => $row->status === $status)?->reason;
        $visit = in_array($inquiry->status, [InquiryStatus::Negotiation, InquiryStatus::SiteVisited, InquiryStatus::ForRevision], true) ? $inquiry->siteVisits->first() : null;
        $make = fn (string $title, string $text = '', string $tone = 'amber', ?string $button = null): array => [
            'title' => $title,
            'text' => $text,
            'tone' => $tone,
            'mine' => $step->isMine,
            'visit' => $button === null || $visit === null ? null : ['id' => $visit->id, 'label' => $button],
        ];

        $closed = match ($inquiry->status) {
            InquiryStatus::OnHold => $make('On hold.', $reason(InquiryStatus::OnHold), 'slate'),
            InquiryStatus::Cancelled => $make('Cancelled.', $reason(InquiryStatus::Cancelled), 'rose'),
            InquiryStatus::ForRefund => $make(...self::refund($inquiry)),
            InquiryStatus::Completed => ($balance = PaymentLedger::of($inquiry)->balance()) > 0
                ? $make('Completed.', 'The balance of '.Money::pesos(Money::decimal($balance)).' is still to be paid.')
                : $make('Completed.', 'Nothing left to do.', 'green'),
            default => null,
        };

        if ($closed !== null) {
            return $closed;
        }

        $aboutVisit = $visit === null ? null : match ($visit->state()) {
            SiteVisitState::Waiting => $make("{$step->text}.", self::when($visit).'.', button: 'Open the visit'),
            SiteVisitState::AnotherDate => $make("{$step->text}.", (string) $visit->response?->said(), button: 'Change date'),
            SiteVisitState::Passed => $make("{$step->text}.", 'The client did not confirm it in time.', button: 'Change date'),
            SiteVisitState::Confirmed => $visit->canBeMarkedVisited()
                ? $make("{$step->text}.", 'It started '.LocalTime::since($visit->starts_at).' at '.LocalTime::clock($visit->starts_at).'.', button: 'Mark the visit')
                : $make("{$step->text}.", 'The client confirmed '.LocalTime::clock($visit->starts_at).'.', button: 'Open the visit'),
            default => null,
        };

        return $aboutVisit ?? match (true) {
            $latest === null => $make("{$step->text}."),
            $state === QuotationState::Waiting => $make("The owner approves {$latest->name()}.", 'You are told as soon as '.($owner === 'The owner' ? 'the owner' : $owner).' approves or returns it.'),
            $state === QuotationState::Returned => $make(($latest->approval?->decidedBy->name ?? 'The owner')." returned {$latest->name()}.", (string) $latest->approval?->reason, 'rose'),
            $state === QuotationState::ChangesAsked => $make("The client asked for changes to {$latest->name()}.", (string) $latest->response?->reason),
            // Sales moved it to For revision, for what the client said in the chat.
            $inquiry->status === InquiryStatus::ForRevision && $state === QuotationState::WithClient => $make("The client asked for changes to {$latest->name()}.", $reason(InquiryStatus::ForRevision)),
            $state === QuotationState::Expired => $make("{$latest->name()} has expired.", 'The client can no longer approve it. Send a new revision.', 'rose'),
            $state === QuotationState::WithClient && $latest->valid_until !== null => $make("{$step->text}.", "{$latest->name()} is valid until {$latest->valid_until->format('M j, Y')}."),
            default => $make("{$step->text}."),
        };
    }

    /** @return array{title: string, text: string} */
    private static function refund(Inquiry $inquiry): array
    {
        $refund = $inquiry->refunds->last();
        $amount = $refund === null ? '' : Money::pesos($refund->amount);

        return $refund?->decision === null
            ? ['title' => "Waiting for the owner to approve a refund of {$amount}.", 'text' => (string) $refund?->reason]
            : ['title' => "The refund of {$amount} is approved.", 'text' => 'Accounting pays it, and then the inquiry is cancelled.'];
    }

    /**
     * The steps from a qualified lead to a completed order, with who does each
     * one and when it was done. The site visit is one only if Sales asked for it.
     *
     * @return list<array{label: string, who: string, when: string, state: string}>
     */
    private static function steps(Inquiry $inquiry, string $owner): array
    {
        $status = $inquiry->status === InquiryStatus::OnHold ? $inquiry->statusBefore(InquiryStatus::OnHold) : $inquiry->status;
        $visited = $inquiry->statusHistory->first(fn (InquiryStatusHistory $row): bool => $row->status === InquiryStatus::SiteVisited);
        $latest = $inquiry->latestQuotation();
        $approved = $inquiry->quotations->first(fn (Quotation $quotation): bool => $quotation->isApprovedByOwner());
        $accepted = $inquiry->quotations->first(fn (Quotation $quotation): bool => $quotation->response?->decision === QuotationResponseDecision::Approved);
        $visit = $inquiry->siteVisits->first(fn (SiteVisit $visit): bool => $visit->state() !== SiteVisitState::Cancelled);
        $hasVisit = $visited !== null || $visit !== null;
        $marketing = $inquiry->decision->decidedBy ?? $inquiry->lead?->owner;
        // The first money that counted.
        $paid = $inquiry->paymentRequests
            ->flatMap(fn (PaymentRequest $request) => $request->payments)
            ->filter(fn (Payment $payment): bool => $payment->confirmed_at !== null && (float) $payment->amount > 0)
            ->min('confirmed_at');

        $current = match ($status) {
            InquiryStatus::Pending => 0,
            InquiryStatus::Negotiation => $latest === null && $hasVisit ? 1 : 2,
            InquiryStatus::SiteVisited, InquiryStatus::ForApproval, InquiryStatus::ForRevision => 2,
            InquiryStatus::Quoted => 3,
            InquiryStatus::AwaitingPayment => 4,
            InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid => 5,
            InquiryStatus::Completed => 8,
            // A cancelled inquiry goes no further.
            InquiryStatus::Cancelled, InquiryStatus::ForRefund => -1,
            default => 6,
        };

        $steps = [
            ['Qualified', ($marketing === null ? '' : "{$marketing->name}, ").'Marketing', $inquiry->decision?->decision === InquiryDecisionType::Qualified ? $inquiry->decision->decided_at : null],
            ['Site visited', match (true) {
                $visited !== null => ($visited->changedBy === null ? '' : "{$visited->changedBy->name}, ").'Sales',
                $visit !== null => self::when($visit).', '.lcfirst($visit->state()->label()),
                default => '',
            }, $visited?->changed_at],
            ['Owner approval', match (true) {
                $latest?->state() === QuotationState::Waiting => "{$owner} is reading {$latest->name()}",
                $current > 2 && $approved !== null => $approved->approval->decidedBy->name ?? $owner,
                $latest !== null && $current === 2 => "{$latest->name()} ".lcfirst($latest->state()->label()),
                $current === 2 => 'Sales prepares R1',
                default => $owner,
            }, $approved?->approval?->decided_at],
            ['Client approval', $inquiry->client->full_name, $accepted?->response?->responded_at],
            ['Payment', 'Accounting', $paid],
            ['Order check', ($inquiry->orderVerification === null ? '' : "{$inquiry->orderVerification->verifiedBy->name}, ").'Records Coordinator', $inquiry->orderVerification?->verified_at],
            ['Operations', $inquiry->jobOrder?->issued_at === null ? 'Operations' : "Job order {$inquiry->jobOrder->number}, {$inquiry->jobOrder->createdBy->name}", null],
            ['Completed', 'Project Coordinator', null],
        ];

        $steps = array_map(function (array $step, int $index) use ($current, $visited, $visit): array {
            [$label, $who, $at] = $step;

            $state = match (true) {
                $current === -1 => $at === null ? 'locked' : 'done',
                // The quotation went ahead without it. It can still happen while it is open.
                $index === 1 && $current > 1 && $visited === null => $visit !== null && SiteVisitService::isOpen($visit) ? 'locked' : 'skipped',
                $index < $current => 'done',
                $index === $current => 'current',
                default => 'locked',
            };

            return [
                'label' => $label,
                'who' => $who,
                'when' => match ($state) {
                    'done' => $at === null ? 'Done' : LocalTime::shortDay($at),
                    'current' => 'Now',
                    'skipped' => 'not needed',
                    default => 'not started',
                },
                'state' => $state,
            ];
        }, $steps, array_keys($steps));

        if (! $hasVisit) {
            array_splice($steps, 1, 1);
        }

        return $steps;
    }

    /**
     * Every file of the inquiry: the quotation letters, what the client
     * sent, and the papers of each payment and refund.
     *
     * @return list<array{title: string, files: list<array<string, mixed>>}>
     */
    private static function documents(Inquiry $inquiry): array
    {
        $file = fn (File $file, string $for, ?string $by, ?int $project = null): array => [
            ...PrivateFiles::present($file),
            'download_url' => PrivateFiles::link($file, download: true),
            'for' => $for,
            'by' => $file->uploader->name ?? $by,
            'added' => ucfirst(LocalTime::since($file->created_at)),
            'project_id' => $project,
        ];

        $quotations = $inquiry->quotations->flatMap(fn (Quotation $quotation): array => [
            // The letter of a draft is not made yet.
            ...($quotation->submitted_at === null && $quotation->source !== QuotationSource::Upload ? [] : $quotation->letters->take(1)->map(fn (File $letter): array => $file($letter, "Quotation {$quotation->name()}", $quotation->createdBy?->name))->all()),
        ]);
        $client = $inquiry->projects->flatMap(fn (InquiryProject $project): array => $project->files->map(fn (File $sent): array => $file($sent, $project->name, $inquiry->client->full_name, $project->id))->all());

        $payments = $inquiry->paymentRequests->flatMap(fn (PaymentRequest $request): array => array_values(array_filter([
            $request->cancelled_at === null ? $request->billingFile : null,
            ...$request->payments->flatMap(fn (Payment $payment): array => [$payment->receipt, $payment->invoice])->all(),
        ])))->map(fn (File $paper): array => $file($paper, 'Payments', null))
            ->concat($inquiry->refunds->flatMap(fn (Refund $refund): array => array_values(array_filter($refund->payments->map(fn (RefundPayment $part): ?File => $part->proof)->all())))->map(fn (File $proof): array => $file($proof, 'Refund', null)));

        // Internal, and only once it is out.
        $jobOrder = $inquiry->jobOrder;
        $jobOrderFiles = $jobOrder?->issued_at === null || $jobOrder->file === null ? [] : [$file($jobOrder->file, "Job order {$jobOrder->number}", $jobOrder->createdBy->name)];

        return array_values(array_filter([
            ['title' => 'Job order', 'files' => $jobOrderFiles],
            ['title' => 'Quotations', 'files' => array_values($quotations->all())],
            ['title' => 'From the client', 'files' => array_values($client->all())],
            ['title' => 'Payments', 'files' => array_values($payments->all())],
        ], fn (array $group): bool => $group['files'] !== []));
    }

    /**
     * The "Update status" modal: the statuses it has now, where Sales can move
     * it, and why there is nowhere to move it.
     *
     * @return array{badges: list<array{label: string, tone: string}>, actions: list<array<string, mixed>>, why: string}
     */
    private static function update(Inquiry $inquiry): array
    {
        $latest = $inquiry->latestQuotation();

        return [
            'badges' => self::badges($inquiry),
            'actions' => self::actions($inquiry),
            'why' => match (true) {
                $inquiry->status === InquiryStatus::Pending => 'Marketing has not qualified it yet.',
                $inquiry->status === InquiryStatus::ForApproval && $latest?->state() === QuotationState::Returned => "The owner returned {$latest->name()}. The status changes when you submit it again.",
                $inquiry->status === InquiryStatus::ForApproval && $latest !== null => "The owner is deciding on {$latest->name()}. Withdraw it first if the work has to pause.",
                in_array($inquiry->status, [InquiryStatus::Completed, InquiryStatus::Cancelled], true) => 'It is closed.',
                default => 'The system sets the next one when a step is finished.',
            },
        ];
    }

    /**
     * What "Update status" offers. One that is not possible yet says why.
     *
     * @return list<array<string, mixed>>
     */
    private static function actions(Inquiry $inquiry): array
    {
        $actions = [];
        $add = function (string $action, string $label, string $note, ?string $reason = null, ?string $blocked = null, ?array $amount = null) use (&$actions): void {
            $actions[] = ['action' => $action, 'label' => $label, 'note' => $note, 'reason' => $reason, 'blocked' => $blocked, 'amount' => $amount];
        };

        if ($inquiry->status === InquiryStatus::Negotiation) {
            $ready = $inquiry->siteVisits->contains(fn (SiteVisit $visit): bool => $visit->canBeMarkedVisited());
            $add('visited', 'Site visited', 'The team has been to the site and measured it.', blocked: $ready ? null : 'The client has to confirm a site visit first, and it has to have started.');
        }

        if ($inquiry->status === InquiryStatus::Quoted && $inquiry->isNegotiating()) {
            $add('revision', 'For revision', 'The client asked for changes to the quotation.', 'What do they want changed?');
        }

        if (in_array($inquiry->status, InquiryStatus::canBeHeld(), true) && $inquiry->isNegotiating()) {
            $add('hold', 'On hold', 'Pause the work. It comes back to this status when you resume it.', 'Why is it on hold?');
        }

        if ($inquiry->status === InquiryStatus::OnHold && ! $inquiry->isHeldWork()) {
            $add('resume', $inquiry->statusBefore(InquiryStatus::OnHold)->label(), 'Resume the work at the status it had.');
        }

        $ledger = PaymentLedger::of($inquiry);

        if ($inquiry->salesCanCancel() && $ledger->net() === 0) {
            $add('cancel', 'Cancelled', 'The client asked to cancel before paying. This cannot be undone.', 'Why is it cancelled?');
        } elseif ($ledger->refundable() > 0 && ! in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Completed], true)) {
            $add('refund', 'For refund', 'The client asked to cancel after paying. The owner decides on the refund.', 'Why does the client want it?', RefundService::blockedBecause($inquiry, $ledger), [
                'most' => Money::decimal($ledger->refundable()),
                'paid' => Money::signed($ledger->refundable()),
            ]);
        }

        return $actions;
    }

    /**
     * The button that opens the quotation to work on.
     *
     * @return array{label: string, revision: int|null, needs_reason: bool, blocked: string|null}
     */
    public static function quote(Inquiry $inquiry, ?Quotation $latest): array
    {
        $editable = $latest !== null && $latest->state()->isEditable();

        return [
            'label' => $editable ? "Continue {$latest->name()}" : 'Build R'.(($latest->revision ?? 0) + 1),
            // Set when there is a draft to open, rather than a new one to start.
            'revision' => $editable ? $latest->revision : null,
            'needs_reason' => ! $editable && $inquiry->isLocked(),
            'blocked' => $latest?->state() === QuotationState::Waiting
                ? "{$latest->name()} is waiting for the owner."
                : QuotationService::blockedBecause($inquiry),
        ];
    }

    /** @return array<string, mixed> */
    public static function visit(SiteVisit $visit): array
    {
        $preferred = $visit->response?->preferred_at;
        // Changing it starts from the moment the client prefers.
        $local = LocalTime::from($preferred?->isFuture() === true ? $preferred : $visit->starts_at);
        $state = $visit->state();

        return [
            'id' => $visit->id,
            'reference' => $visit->inquiry->reference,
            'client' => $visit->inquiry->client->full_name,
            'address' => $visit->inquiry->address?->line(),
            'when' => LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at).' to '.LocalTime::clock($visit->ends_at),
            'status' => ['label' => $state->label(), 'tone' => $state->tone()],
            'prefers' => $visit->response?->prefers(),
            'reason' => $visit->response?->reason,
            'draftsman' => $visit->inquiry->assigned(Role::Draftsman)?->name,
            'date' => $local->format('Y-m-d'),
            'time' => $local->format('H:i'),
            'minutes' => (int) $visit->starts_at->diffInMinutes($visit->ends_at),
            'can_mark' => $visit->canBeMarkedVisited(),
            'can_change' => in_array($state, [SiteVisitState::Waiting, SiteVisitState::Confirmed, SiteVisitState::AnotherDate], true),
        ];
    }

    private static function when(SiteVisit $visit): string
    {
        return LocalTime::day($visit->starts_at).' at '.LocalTime::clock($visit->starts_at);
    }
}
