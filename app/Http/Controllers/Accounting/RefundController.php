<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\PaymentMethod;
use App\Enums\QuotationState;
use App\Enums\RefundType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\Accounting\PaymentDetails;
use App\Models\Inquiry;
use App\Models\Refund;
use App\Queries\AccountingWork;
use App\Services\RefundService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Paging;
use App\Support\PaymentLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Paying back what the owner approved. */
class RefundController extends Controller
{
    private const array CARD = ['quotation.inquiry.client', 'quotation.inquiry.projects', 'requestedBy', 'decidedBy', 'payments.proof', 'payments.payment.checkout'];

    public function __construct(private readonly RefundService $refunds) {}

    /** The statuses Accounting filters by, "To pay" first. */
    private const array STATUSES = ['to_pay' => 'To pay', 'waiting' => 'Waiting for the client', 'paid' => 'Paid back', 'all' => 'All'];

    private const array SORTS = ['oldest' => 'Oldest approval first', 'newest' => 'Newest first', 'largest' => 'Largest amount'];

    /** Refunds to pay, those that wait for the client to approve a lower revision, and those paid back. Paying happens in the Pay refund window. */
    public function index(Request $request, AccountingWork $work): Response
    {
        $search = mb_strtolower(trim($request->string('q')->toString()));
        $status = array_key_exists($key = $request->string('status')->toString(), self::STATUSES) ? $key : 'to_pay';
        $sort = array_key_exists($key = $request->string('sort')->toString(), self::SORTS) ? $key : 'oldest';

        // shortcut: lists are built in PHP, fine for the few refunds a month; move the search to SQL if they grow to thousands.
        $rows = collect([
            ...(in_array($status, ['to_pay', 'all'], true) ? $work->refundsToPay()->with(self::CARD)->get()->map(fn (Refund $refund): array => $this->row($refund)) : []),
            ...(in_array($status, ['waiting', 'all'], true) ? $this->waitingForClient() : []),
            ...(in_array($status, ['paid', 'all'], true) ? Refund::query()->paidBack()->with(self::CARD)->get()->map(fn (Refund $refund): array => $this->row($refund)) : []),
        ])
            ->filter(fn (array $row): bool => $search === '' || str_contains(mb_strtolower("{$row['reference']} {$row['client']} {$row['title']}"), $search))
            ->sortBy(fn (array $row): int => match ($sort) {
                'largest' => -$row['centavos'],
                'newest' => -$row['since'],
                default => $row['since'],
            })->values();
        $page = Paging::slice($rows);

        return Inertia::render('accounting/refunds', [
            'filters' => ['q' => $search, 'status' => $status, 'sort' => $sort],
            'statuses' => self::options(self::STATUSES),
            'sorts' => self::options(self::SORTS),
            'rows' => $page->getCollection()->map(fn (array $row): array => Arr::except($row, ['centavos', 'since']))->values(),
            'paging' => Paging::present($page),
            'methods' => PaymentPresenter::methods(...PaymentMethod::forRefunds()),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn (string $value): array => ['value' => $value, 'label' => $labels[$value]], array_keys($labels));
    }

    /** Sends it back to the card or e-wallet it came from. */
    public function online(Request $request, Refund $refund): RedirectResponse
    {
        $refused = $this->refunds->sendOnline($refund, $request->user());

        Inertia::flash('toast', $refused === null
            ? ['type' => 'success', 'message' => 'PayMongo is sending the refund.']
            : ['type' => 'error', 'message' => "PayMongo refused it: {$refused} Try again later, or pay it by bank transfer or check."]);

        return back();
    }

    /** Records what was sent back by bank transfer or check. */
    public function store(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(PaymentMethod::forRefunds())],
            'reference_number' => PaymentDetails::number(),
            'paid_on' => ['required', ...PaymentDetails::day()],
            'proof' => ['required', ...PaymentDetails::file()],
        ], PaymentDetails::messages(), PaymentDetails::names());

        $this->refunds->recordPaid($refund, $request->user(), [
            'method' => PaymentMethod::from($data['method']),
            'reference_number' => $data['reference_number'],
            'paid_on' => $data['paid_on'],
            'proof' => $data['proof'],
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The refund is recorded.']);

        return back();
    }

    /**
     * Lower revisions the client has not approved yet. Each becomes a refund
     * once they do.
     *
     * @return list<array<string, mixed>>
     */
    private function waitingForClient(): array
    {
        $inquiries = Inquiry::query()->accepted()
            ->whereRaw(AccountingWork::NET.' > 0')
            ->whereHas('quotations', fn (Builder $quotation) => $quotation->whereNotNull('submitted_at')->whereNull('withdrawn_at')->whereDoesntHave('response'))
            ->with([...PaymentLedger::LOAD, 'quotations.approval', 'client', 'projects'])
            ->get();
        $rows = [];

        foreach ($inquiries as $inquiry) {
            $latest = $inquiry->latestQuotation();

            if ($latest?->state() !== QuotationState::WithClient) {
                continue;
            }

            $back = PaymentLedger::of($inquiry)->changeTo($latest)['back'] ?? 0;

            if ($back > 0) {
                $rows[] = [
                    'id' => null,
                    'reference' => $inquiry->reference,
                    'client' => $inquiry->client->full_name,
                    'title' => $inquiry->title(),
                    'reason' => "Revision {$latest->name()}",
                    'reason_note' => 'Total lowered',
                    'paid' => Money::pesos(Money::decimal(PaymentLedger::of($inquiry)->received)),
                    'amount' => Money::signed($back),
                    'state' => ['label' => 'Waiting for the client', 'tone' => 'slate'],
                    'note' => "Paid once they approve {$latest->name()}",
                    'payout' => null,
                    'centavos' => $back,
                    'since' => $latest->submitted_at?->getTimestamp() ?? 0,
                ];
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(Refund $refund): array
    {
        $inquiry = $refund->quotation->inquiry->loadMissing(PaymentLedger::LOAD);
        $left = max(0, $refund->left());
        $sent = Money::centavos($refund->amount) - $left;
        $state = PaymentPresenter::refundState($refund);

        return [
            'id' => $refund->id,
            'reference' => $inquiry->reference,
            'client' => $inquiry->client->full_name,
            'title' => $inquiry->title(),
            'reason' => $refund->type === RefundType::Cancellation ? 'Cancellation' : "Revision {$refund->quotation->name()}",
            'reason_note' => $refund->type === RefundType::Cancellation ? Str::limit((string) $refund->reason, 40) : 'Total lowered',
            'paid' => Money::pesos(Money::decimal(PaymentLedger::of($inquiry)->received)),
            'amount' => Money::pesos($refund->amount),
            'state' => $left > 0 && $sent > 0 ? ['label' => 'Partly paid back', 'tone' => 'amber'] : $state,
            'note' => match (true) {
                $refund->isPaid() => 'Paid back '.LocalTime::shortDay($refund->payments->whereNotNull('paid_at')->max('paid_at')),
                $left > 0 && $sent > 0 => Money::signed($left).' left to send',
                default => $refund->decided_at === null ? null : 'Approved by owner '.LocalTime::shortDay($refund->decided_at),
            },
            'payout' => $left > 0 ? PaymentPresenter::payout($refund, $inquiry) : null,
            'centavos' => Money::centavos($refund->amount),
            'since' => $refund->decided_at?->getTimestamp() ?? 0,
        ];
    }
}
