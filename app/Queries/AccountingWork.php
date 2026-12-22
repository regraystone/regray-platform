<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Http\Presenters\PaymentPresenter;
use App\Models\Inquiry;
use App\Models\Refund;
use App\Models\User;
use App\Support\PaymentLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What Accounting works on. The sums here are those of App\Support\PaymentLedger,
 * written for the database so lists can be filtered and paged.
 */
class AccountingWork
{
    /** The total of the revision in force. */
    public const string TOTAL = "(select q.total from quotations q join quotation_responses a on a.quotation_id = q.id and a.decision = 'approved' where q.inquiry_id = inquiries.id order by q.revision desc limit 1)";

    /** Its initial payment. */
    private const string INITIAL = "(select least(q.total, case when s.value is null then q.total when s.value_type = 'percent' then round(q.total * s.value / 100, 2) else s.value end) from quotations q join quotation_responses a on a.quotation_id = q.id and a.decision = 'approved' join quotation_payment_steps s on s.quotation_id = q.id and s.position = 1 where q.inquiry_id = inquiries.id order by q.revision desc limit 1)";

    /** What the client paid, less what went back. */
    public const string NET = '((select coalesce(sum(p.amount), 0) from payments p join payment_requests r on r.id = p.payment_request_id join quotations q on q.id = r.quotation_id where q.inquiry_id = inquiries.id and p.confirmed_at is not null and not exists (select 1 from payments c where c.corrects_payment_id = p.id))'
        .' - (select coalesce(sum(b.amount), 0) from refund_payments b join refunds f on f.id = b.refund_id join quotations q on q.id = f.quotation_id where q.inquiry_id = inquiries.id and b.paid_at is not null))';

    /** Paid back after a cancellation, so its payment status is Refunded. */
    public const string REFUNDED = "exists (select 1 from refunds f join quotations q on q.id = f.quotation_id where q.inquiry_id = inquiries.id and f.type = 'cancellation' and f.decision = 'approved' and f.amount > 0 and f.amount <= (select coalesce(sum(b.amount), 0) from refund_payments b where b.refund_id = f.id and b.paid_at is not null))";

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * The inquiries whose client has something to pay now: asked for already
     * or not.
     *
     * @return Builder<Inquiry>
     */
    public function toPay(): Builder
    {
        return Inquiry::query()->accepted()
            ->whereNotIn('status', [InquiryStatus::ForRefund, InquiryStatus::Cancelled])
            ->whereRaw(self::TOTAL.' > '.self::NET)
            ->where(fn (Builder $any) => $any
                ->where('status', InquiryStatus::Completed)
                ->orWhereRaw(self::NET.' < '.self::INITIAL)
                ->orWhereHas('paymentRequests', fn (Builder $request) => $request->whereNull('payment_requests.cancelled_at')));
    }

    /**
     * Those with their ledger, the ones Accounting has to do something for
     * first.
     *
     * @return Collection<int, array{inquiry: Inquiry, ledger: PaymentLedger}>
     */
    public function open(): Collection
    {
        return Collection::make($this->toPay()->with([...PaymentLedger::LOAD, 'client.user', 'projects', 'staff.user', 'statusHistory'])->orderBy('id')->get()->all())
            ->map(fn (Inquiry $inquiry): array => ['inquiry' => $inquiry, 'ledger' => PaymentLedger::of($inquiry)])
            ->filter(fn (array $row): bool => $row['ledger']->due() !== null)
            ->values();
    }

    /**
     * Every inquiry whose client approved a quotation, with its ledger: what
     * Accounting bills, waits for, or has been paid.
     *
     * shortcut: the ledger is worked out in PHP for each one, so filtering and paging happen after; move them to SQL once there are thousands.
     *
     * @return Collection<int, array{inquiry: Inquiry, ledger: PaymentLedger}>
     */
    public function billed(string $search = ''): Collection
    {
        return Collection::make(Inquiry::query()->accepted()
            ->whereNot('status', InquiryStatus::Cancelled)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with([...PaymentLedger::LOAD, ...PaymentPresenter::MORE, 'client.user', 'projects', 'staff.user', 'statusHistory'])
            ->orderBy('id')->get()->all())
            ->map(fn (Inquiry $inquiry): array => ['inquiry' => $inquiry, 'ledger' => PaymentLedger::of($inquiry)])
            ->values();
    }

    /** Whether Accounting has to act: ask for the money, clear a check, or chase a late balance. */
    public static function needsAction(PaymentLedger $ledger): bool
    {
        return $ledger->request === null || $ledger->isLate();
    }

    /**
     * Approved refunds that are not with the client yet, the longest waiting first.
     *
     * @return Builder<Refund>
     */
    public function refundsToPay(): Builder
    {
        return Refund::query()->unpaid()->orderBy('decided_at')->orderBy('id');
    }

    /** @return array{payments: int, refunds: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'payments' => $this->open()->filter(fn (array $row): bool => self::needsAction($row['ledger']))->count(),
            'refunds' => $this->refundsToPay()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
