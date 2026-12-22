<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestType;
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
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Asking clients to pay, and what they paid. */
class PaymentController extends Controller
{
    private const array PAYMENT = ['request.quotation.inquiry.client', 'request.quotation.inquiry.projects', 'checkout', 'recordedBy', 'receipt', 'invoice', 'refunds'];

    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request, AccountingWork $work): Response
    {
        $open = $work->open();
        [$needs, $waiting] = $open->partition(fn (array $row): bool => AccountingWork::needsAction($row['ledger']));
        $tab = $request->string('tab')->toString();
        $tab = in_array($tab, ['waiting', 'received'], true) ? $tab : 'needs';
        $received = Payment::query()->counted();
        $today = LocalTime::now()->startOfDay();

        // A late balance first, then what has waited longest.
        $asked = Paging::slice(($tab === 'waiting' ? $waiting : $needs)->sortByDesc(fn (array $row): int => $row['ledger']->request?->daysLate() ?? 0)->values());
        $paid = $tab === 'received'
            ? Paging::of($received->clone()->with(self::PAYMENT)->orderByRaw(Payment::COUNTED.' desc')->orderByDesc('id'))
            : null;

        return Inertia::render('accounting/payments', [
            'tab' => $tab,
            'tabs' => [
                ['value' => 'needs', 'label' => 'Needs action', 'count' => $needs->count()],
                ['value' => 'waiting', 'label' => 'Waiting for client', 'count' => $waiting->count()],
                ['value' => 'received', 'label' => 'Received', 'count' => $received->clone()->count()],
            ],
            'tiles' => $this->tiles($open),
            'rows' => $paid !== null ? [] : $asked->getCollection()->map(fn (array $row): array => $this->row($row['inquiry'], $row['ledger'])),
            'received' => $paid === null ? [] : $paid->getCollection()->map(fn (Payment $payment): array => $this->received($payment)),
            'paging' => Paging::present($paid ?? $asked),
            'today_received' => $received->clone()->with(self::PAYMENT)->where('confirmed_at', '>=', $today->utc())->latest('confirmed_at')->get()
                ->map(fn (Payment $payment): array => $this->received($payment)),
            // What "Record payment" can be about.
            'choices' => $open->filter(fn (array $row): bool => $row['ledger']->request !== null || $row['ledger']->clearing !== null)
                ->map(fn (array $row): array => $this->row($row['inquiry'], $row['ledger']))->values(),
            'record' => $request->string('record')->toString() ?: null,
            'methods' => PaymentPresenter::methods(...PaymentMethod::inPerson()),
            'today' => $today->format('Y-m-d'),
        ]);
    }

    /** Sends the client a payment request with its billing statement. */
    public function ask(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $sent = $this->payments->request($inquiry, $request->user());

        return $this->done('Payment request of '.Money::pesos($sent->amount)." sent to {$inquiry->client->full_name}.");
    }

    public function remind(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        $this->payments->remind($paymentRequest, $request->user());

        return $this->done("{$paymentRequest->quotation->inquiry->client->full_name} was reminded.");
    }

    public function store(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        $isCheck = $request->input('method') === PaymentMethod::Check->value;
        $day = PaymentDetails::day();

        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(PaymentMethod::inPerson())],
            'amount' => PaymentDetails::amount(),
            'reference_number' => PaymentDetails::number(),
            'received_on' => ['required', ...$day],
            'cleared_on' => $isCheck ? ['nullable', ...$day, 'after_or_equal:received_on'] : ['exclude'],
            // Money that is in needs its receipt. A check can wait until it clears.
            'receipt' => [$isCheck ? 'required_with:cleared_on' : 'required', 'nullable', ...PaymentDetails::file()],
            'invoice' => ['nullable', ...PaymentDetails::file()],
        ], PaymentDetails::messages(), PaymentDetails::names());

        $payment = $this->payments->record($paymentRequest, $request->user(), [
            'method' => PaymentMethod::from($data['method']),
            'amount' => Money::centavos($data['amount']),
            'reference_number' => $data['reference_number'],
            'received_on' => $data['received_on'],
            'cleared_on' => $data['cleared_on'] ?? null,
            'receipt' => $request->file('receipt'),
            'invoice' => $request->file('invoice'),
        ]);

        return $this->done($payment->confirmed_at === null
            ? 'The check is recorded. Confirm it once the bank clears it.'
            : Money::pesos($payment->amount).' is confirmed.');
    }

    /** The bank cleared a check. */
    public function clear(Request $request, Payment $payment): RedirectResponse
    {
        $received = $payment->received_at === null ? [] : ['after_or_equal:'.LocalTime::from($payment->received_at)->format('Y-m-d')];

        $data = $request->validate([
            'cleared_on' => ['required', ...PaymentDetails::day(), ...$received],
            'receipt' => [Rule::requiredIf($payment->receipt_file_id === null), 'nullable', ...PaymentDetails::file()],
            'invoice' => ['nullable', ...PaymentDetails::file()],
        ], PaymentDetails::messages(), PaymentDetails::names());

        $this->payments->clear($payment, $request->user(), [
            'cleared_on' => $data['cleared_on'],
            'receipt' => $request->file('receipt'),
            'invoice' => $request->file('invoice'),
        ]);

        return $this->done('The check is confirmed.');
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

    /**
     * The four figures at the top.
     *
     * @param  Collection<int, array{inquiry: Inquiry, ledger: PaymentLedger}>  $open
     * @return list<array{label: string, value: string, note: string, tone: string|null}>
     */
    private function tiles(Collection $open): array
    {
        $asked = $open->filter(fn (array $row): bool => $row['ledger']->request !== null);
        $toAsk = $open->filter(fn (array $row): bool => $row['ledger']->request === null && $row['ledger']->clearing === null);
        $late = $asked->filter(fn (array $row): bool => $row['ledger']->isLate());
        $sum = fn (Collection $rows): string => Money::signed((int) $rows->sum(fn (array $row): int => $row['ledger']->due()['amount'] ?? 0));
        $balances = $toAsk->filter(fn (array $row): bool => ($row['ledger']->due()['type'] ?? null) === PaymentRequestType::Balance)->count();
        $days = (int) $late->max(fn (array $row): int => $row['ledger']->request?->daysLate() ?? 0);

        $month = LocalTime::now()->startOfMonth();
        $received = Payment::query()->counted()->whereRaw(Payment::COUNTED.' >= ?', [$month->utc()]);

        return [
            ['label' => 'To request', 'value' => (string) $toAsk->count(), 'note' => $this->many($toAsk->count() - $balances, 'initial payment').', '.$this->many($balances, 'balance'), 'tone' => null],
            ['label' => 'Waiting for', 'value' => $sum($asked), 'note' => $this->many($asked->count(), 'inquiry', 'inquiries'), 'tone' => null],
            ['label' => 'Overdue', 'value' => $sum($late), 'note' => $late->isEmpty() ? 'No late balance' : $this->many($late->count(), 'balance').', '.$this->many($days, 'day').' late', 'tone' => $late->isEmpty() ? null : 'rose'],
            ['label' => "Received in {$month->format('F')}", 'value' => Money::pesos((string) $received->clone()->sum('amount')), 'note' => $this->many($received->count(), 'payment'), 'tone' => null],
        ];
    }

    /** @return array<string, mixed> */
    private function row(Inquiry $inquiry, PaymentLedger $ledger): array
    {
        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'total' => Money::signed($ledger->total),
            'status' => PaymentPresenter::status($ledger),
            'due' => PaymentPresenter::due($ledger),
        ];
    }

    /** @return array<string, mixed> */
    private function received(Payment $payment): array
    {
        return PaymentPresenter::payment($payment, $payment->request->quotation->inquiry, false);
    }

    private function many(int $count, string $one, ?string $many = null): string
    {
        return "{$count} ".($count === 1 ? $one : $many ?? "{$one}s");
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
