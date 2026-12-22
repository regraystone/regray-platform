<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\AccountingWork;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Paging;
use App\Support\PaymentLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inquiries whose client approved the quotation. Accounting reads all of one and changes only its payments. */
class InquiryController extends Controller
{
    private const array TABS = ['open' => 'Open', 'paid' => 'Fully paid', 'refunded' => 'Refunded', 'all' => 'All'];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'open';
        // Only the open ones differ in what was paid.
        $choices = $tab === 'open' ? [PaymentStatus::Awaiting, PaymentStatus::PartiallyPaid] : [];
        $payment = PaymentStatus::tryFrom($request->string('payment')->toString());
        $payment = in_array($payment, $choices, true) ? $payment : null;
        $status = InquiryStatus::tryFrom($request->string('status')->toString());

        $inquiries = $this->tab($tab)
            ->when($payment === PaymentStatus::Awaiting, fn (Builder $query) => $query->whereRaw(AccountingWork::NET.' <= 0'))
            ->when($payment === PaymentStatus::PartiallyPaid, fn (Builder $query) => $query->whereRaw(AccountingWork::NET.' > 0'))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($inquiries->with([...PaymentLedger::LOAD, 'client', 'projects', 'statusHistory'])->latest()->latest('id'));
        $option = fn (InquiryStatus|PaymentStatus $case): array => ['value' => $case->value, 'label' => $case->label()];

        return Inertia::render('accounting/inquiries', [
            'filters' => ['tab' => $tab, 'q' => $search, 'payment' => $payment?->value, 'status' => $status?->value],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'payments' => array_map($option, $choices),
            // They are never at an earlier one.
            'statuses' => array_values(array_map($option, array_filter(
                InquiryStatus::cases(),
                fn (InquiryStatus $case): bool => ! in_array($case, [InquiryStatus::Pending, InquiryStatus::Negotiation, InquiryStatus::SiteVisited], true),
            ))),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => $this->row($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE]);

        return Inertia::render('accounting/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // The group chat is for the client and their team.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => null],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'methods' => PaymentPresenter::methods(...PaymentMethod::inPerson()),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
    }

    /** @return Builder<Inquiry> */
    private function tab(string $tab): Builder
    {
        $query = Inquiry::query()->accepted();

        return match ($tab) {
            'open' => $query->where('status', '!=', InquiryStatus::Cancelled)->whereRaw(AccountingWork::NET.' < '.AccountingWork::TOTAL),
            'paid' => $query->whereRaw('not '.AccountingWork::REFUNDED)->whereRaw(AccountingWork::NET.' >= '.AccountingWork::TOTAL),
            'refunded' => $query->whereRaw(AccountingWork::REFUNDED),
            default => $query,
        };
    }

    /** @return array<string, mixed> */
    private function row(Inquiry $inquiry): array
    {
        $ledger = PaymentLedger::of($inquiry);
        $isClosed = in_array($inquiry->status, [InquiryStatus::Cancelled, InquiryStatus::ForRefund], true);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'payment' => PaymentPresenter::status($ledger),
            'note' => $isClosed ? null : PaymentPresenter::due($ledger)['note'] ?? null,
            'is_late' => $ledger->isLate(),
            'total' => Money::signed($ledger->total),
            'received' => Money::signed($ledger->net()),
            'balance' => $isClosed ? null : Money::signed($ledger->balance()),
        ];
    }
}
