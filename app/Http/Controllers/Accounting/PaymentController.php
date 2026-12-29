<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\Accounting\PaymentDetails;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Queries\AccountingWork;
use App\Services\PaymentService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Paging;
use App\Support\PaymentLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Asking clients to pay, and what they paid. */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** The statuses Accounting filters by, "Needs action" first. */
    private const array STATUSES = [
        'needs' => 'Needs action',
        'to_bill' => 'To bill',
        'awaiting' => 'Awaiting payment',
        'overdue' => 'Overdue',
        'partially_paid' => 'Partially paid',
        'fully_paid' => 'Fully paid',
        'all' => 'All',
    ];

    private const array SORTS = ['oldest' => 'Oldest bill first', 'newest' => 'Newest first', 'largest' => 'Largest amount'];

    /** Every inquiry the client approved, with where its payment stands. Billing and recording happen in the Update payment window. */
    public function index(Request $request, AccountingWork $work): Response
    {
        $search = trim($request->string('q')->toString());
        $status = array_key_exists($key = $request->string('status')->toString(), self::STATUSES) ? $key : 'needs';
        $sort = array_key_exists($key = $request->string('sort')->toString(), self::SORTS) ? $key : 'oldest';

        $rows = $work->billed($search)
            ->filter(fn (array $row): bool => self::matches($row['ledger'], $status))
            ->sortBy(fn (array $row): int => match ($sort) {
                'largest' => -($row['ledger']->due()['amount'] ?? 0),
                'newest' => -($row['ledger']->request->id ?? $row['inquiry']->id),
                default => $row['ledger']->request?->created_at->getTimestamp() ?? $row['inquiry']->updated_at->getTimestamp(),
            })->values();
        $page = Paging::slice($rows);

        return Inertia::render('accounting/payments', [
            'filters' => ['q' => $search, 'status' => $status, 'sort' => $sort],
            'statuses' => self::options(self::STATUSES),
            'sorts' => self::options(self::SORTS),
            'rows' => $page->getCollection()->map(fn (array $row): array => $this->row($row['inquiry'], $row['ledger'])),
            'paging' => Paging::present($page),
            'methods' => PaymentPresenter::methods(...PaymentMethod::inPerson()),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
    }

    private static function matches(PaymentLedger $ledger, string $status): bool
    {
        $due = $ledger->due();

        return match ($status) {
            'needs' => $due !== null && AccountingWork::needsAction($ledger),
            'to_bill' => $due !== null && $ledger->request === null,
            'awaiting' => $ledger->request !== null,
            'overdue' => $ledger->isLate(),
            'partially_paid' => $ledger->status() === PaymentStatus::PartiallyPaid,
            'fully_paid' => $ledger->status() === PaymentStatus::FullyPaid,
            default => true,
        };
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $labels): array
    {
        return array_map(fn (string $value): array => ['value' => $value, 'label' => $labels[$value]], array_keys($labels));
    }

    /** Bills the client the next step, with the system's billing statement or Accounting's own file. */
    public function ask(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $data = $request->validate(['statement' => ['nullable', ...PaymentDetails::file()]], [], ['statement' => 'billing statement']);
        $sent = $this->payments->request($inquiry, $request->user(), $data['statement'] ?? null);

        return $this->done("The billing statement for {$sent->name()}, ".Money::pesos($sent->amount).", is sent to {$inquiry->client->full_name}.");
    }

    public function remind(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        $this->payments->remind($paymentRequest, $request->user());

        return $this->done("{$paymentRequest->quotation->inquiry->client->full_name} was reminded.");
    }

    /** Records a payment made in person, with its invoice. The payment status follows from it. */
    public function store(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(PaymentMethod::inPerson())],
            'amount' => PaymentDetails::amount(),
            'reference_number' => PaymentDetails::number(),
            'received_on' => ['required', ...PaymentDetails::day()],
            'invoice' => ['required', ...PaymentDetails::file()],
            'receipt' => ['nullable', ...PaymentDetails::file()],
        ], PaymentDetails::messages(), PaymentDetails::names());

        $payment = $this->payments->record($paymentRequest, $request->user(), [
            'method' => PaymentMethod::from($data['method']),
            'amount' => Money::centavos($data['amount']),
            'reference_number' => $data['reference_number'],
            'received_on' => $data['received_on'],
            'invoice' => $request->file('invoice'),
            'receipt' => $request->file('receipt'),
        ]);

        return $this->done(Money::pesos($payment->amount).' is recorded.');
    }

    public function correct(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'amount' => PaymentDetails::amount('gte:0'),
            'reference_number' => PaymentDetails::number(),
            'received_on' => ['required', ...PaymentDetails::day()],
            'reason' => ['required', 'string', 'max:1000'],
            'receipt' => ['nullable', ...PaymentDetails::file()],
        ], PaymentDetails::messages(), PaymentDetails::names());

        $this->payments->correct($payment, $request->user(), [
            'amount' => Money::centavos($data['amount']),
            'reference_number' => $data['reference_number'],
            'received_on' => $data['received_on'],
            'reason' => $data['reason'],
            'receipt' => $request->file('receipt'),
        ]);

        return $this->done('The payment is corrected. The old entry stays in the history.');
    }

    /** Adds the receipt or the BIR invoice of a payment. */
    public function attach(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in([PaymentService::RECEIPT, PaymentService::INVOICE])],
            'file' => ['required', ...PaymentDetails::file()],
        ]);
        $this->payments->attach($payment, $request->user(), $data['kind'], $data['file']);

        return $this->done($data['kind'] === PaymentService::INVOICE ? 'The BIR invoice is attached.' : 'The receipt is attached.');
    }

    /** @return array<string, mixed> */
    private function row(Inquiry $inquiry, PaymentLedger $ledger): array
    {
        return [
            'reference' => $inquiry->reference,
            'client' => $inquiry->client->full_name,
            'total' => Money::signed($ledger->total),
            'paid' => Money::signed($ledger->net()),
            'balance' => Money::signed($ledger->balance()),
            'status' => $ledger->isLate() ? ['label' => 'Overdue', 'tone' => 'rose'] : PaymentPresenter::status($ledger),
            'due' => PaymentPresenter::due($ledger),
        ];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
