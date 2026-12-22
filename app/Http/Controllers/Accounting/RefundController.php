<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\PaymentMethod;
use App\Enums\QuotationState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\Accounting\PaymentDetails;
use App\Models\Inquiry;
use App\Models\Refund;
use App\Models\RefundPayment;
use App\Queries\AccountingWork;
use App\Services\RefundService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Paging;
use App\Support\PaymentLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Paying back what the owner approved. */
class RefundController extends Controller
{
    private const array CARD = ['quotation.inquiry.client', 'quotation.inquiry.projects', 'requestedBy', 'decidedBy', 'payments.proof', 'payments.payment.checkout'];

    public function __construct(private readonly RefundService $refunds) {}

    public function index(Request $request, AccountingWork $work): Response
    {
        $toPay = $work->refundsToPay()->with(self::CARD)->get();
        // The one that was opened, or else the one that has waited longest.
        $selected = $toPay->firstWhere('id', $request->integer('refund'))
            ?? $toPay->first(fn (Refund $refund): bool => $refund->left() > 0)
            ?? $toPay->first();
        $coming = $this->waitingForClient();
        $paid = Paging::of(Refund::query()->paidBack()->with(self::CARD)
            ->orderByDesc(RefundPayment::query()->whereColumn('refund_id', 'refunds.id')->selectRaw('max(paid_at)')));
        $month = LocalTime::now()->startOfMonth();
        $sent = RefundPayment::query()->where('paid_at', '>=', $month->utc());
        $left = $toPay->filter(fn (Refund $refund): bool => $refund->left() > 0);

        return Inertia::render('accounting/refunds', [
            'tiles' => [
                ['label' => 'To pay now', 'value' => Money::signed((int) $left->sum(fn (Refund $refund): int => $refund->left())), 'note' => $this->many($left->count(), 'refund'), 'tone' => null],
                ['label' => 'Waiting for the client', 'value' => Money::signed((int) array_sum(array_column($coming, 'centavos'))), 'note' => $this->many(count($coming), 'revision').' to approve', 'tone' => null],
                ['label' => "Paid back in {$month->format('F')}", 'value' => Money::pesos((string) $sent->clone()->sum('amount')), 'note' => $this->many($sent->clone()->distinct()->count('refund_id'), 'refund'), 'tone' => null],
            ],
            'to_pay' => $toPay->map(fn (Refund $refund): array => $this->card($refund)),
            'coming' => $coming,
            'paid' => $paid->getCollection()->map(fn (Refund $refund): array => $this->card($refund)),
            'paging' => Paging::present($paid),
            'refund' => $selected === null ? null : PaymentPresenter::payout($selected, $selected->quotation->inquiry->loadMissing(PaymentLedger::LOAD)),
            'methods' => PaymentPresenter::methods(...PaymentMethod::forRefunds()),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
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
     * @return list<array{reference: string, client: string, name: string, amount: string, centavos: int}>
     */
    private function waitingForClient(): array
    {
        $inquiries = Inquiry::query()->accepted()
            ->whereRaw(AccountingWork::NET.' > 0')
            ->whereHas('quotations', fn (Builder $quotation) => $quotation->whereNotNull('submitted_at')->whereNull('withdrawn_at')->whereDoesntHave('response'))
            ->with([...PaymentLedger::LOAD, 'quotations.approval', 'client'])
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
                    'reference' => $inquiry->reference,
                    'client' => $inquiry->client->full_name,
                    'name' => $latest->name(),
                    'amount' => Money::signed($back),
                    'centavos' => $back,
                ];
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function card(Refund $refund): array
    {
        $inquiry = $refund->quotation->inquiry;
        $sent = $refund->payments->whereNotNull('paid_at');
        $last = $sent->last()?->paid_at;

        return [
            'id' => $refund->id,
            'reference' => $inquiry->reference,
            'client' => $inquiry->client->full_name,
            'title' => $inquiry->title(),
            'amount' => Money::pesos($refund->amount),
            'approved' => $refund->decided_at === null ? '' : LocalTime::shortDay($refund->decided_at),
            'state' => PaymentPresenter::refundState($refund),
            'paid' => $last === null ? null : LocalTime::shortDay($last),
            'how' => $sent->map(fn (RefundPayment $row): string => $row->method->label())->unique()->implode(' and '),
        ];
    }

    private function many(int $count, string $one): string
    {
        return "{$count} {$one}".($count === 1 ? '' : 's');
    }
}
