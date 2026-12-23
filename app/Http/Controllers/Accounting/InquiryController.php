<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Support\LocalTime;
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
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $isPayment = in_array($status, InquiryStatus::payments(), true);
        $options = fn (array $cases): array => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], array_values($cases));

        $inquiries = Inquiry::query()->accepted()
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            // With no status chosen, the open ones.
            ->when($status === null, fn (Builder $query) => $query->whereIn('status', InquiryStatus::open()))
            ->when($status !== null && $isPayment, fn (Builder $query) => $query->withPaymentStatus($status))
            // Quoted stays beside the payment status until the order moves on.
            ->when($status !== null && ! $isPayment, fn (Builder $query) => $query->whereIn('status', $status === InquiryStatus::Quoted ? [$status, ...InquiryStatus::payments()] : [$status]));

        $rows = Paging::of($inquiries->with([...SalesInquiryPresenter::LISTED, 'projects', 'statusHistory', 'paymentRequests.billingFile', 'conversation.members'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('accounting/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'sorts' => InquiryPresenter::sorts(),
            // They are never at an earlier one.
            'statuses' => $options(array_filter(
                [...InquiryStatus::open(), InquiryStatus::Completed, InquiryStatus::Cancelled],
                fn (InquiryStatus $case): bool => ! in_array($case, [InquiryStatus::Pending, InquiryStatus::Negotiation, InquiryStatus::SiteVisited, ...InquiryStatus::payments()], true),
            )),
            'payments' => $options(InquiryStatus::payments()),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => [...$this->row($inquiry), 'chat_id' => $inquiry->chatIdFor($request->user())]),
            'methods' => PaymentPresenter::methods(...PaymentMethod::inPerson()),
            'today' => LocalTime::now()->format('Y-m-d'),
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

    /**
     * The columns every inquiry list shares, with what the Update payment window needs.
     *
     * @return array<string, mixed>
     */
    private function row(Inquiry $inquiry): array
    {
        $ledger = PaymentLedger::of($inquiry);

        return [
            ...SalesInquiryPresenter::listed($inquiry),
            'payment' => [
                'status' => PaymentPresenter::status($ledger),
                'due' => PaymentPresenter::due($ledger),
            ],
        ];
    }
}
