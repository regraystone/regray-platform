<?php

namespace App\Http\Controllers\Records;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Support\LocalTime;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inquiries whose initial payment came in. The Records Coordinator reads them and changes nothing. */
class InquiryController extends Controller
{
    /** What the Status filter offers besides the statuses. */
    private const array CHECKS = ['waiting' => 'Waiting for your check', 'checked' => 'Checked'];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $asked = $request->string('status')->toString();
        $check = isset(self::CHECKS[$asked]) ? $asked : null;
        $status = InquiryStatus::tryFrom($asked);
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $isPayment = in_array($status, InquiryStatus::payments(), true);
        $options = fn (array $cases): array => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], array_values($cases));

        $inquiries = Inquiry::query()
            ->whereHas('statusHistory', fn (Builder $row) => $row->whereIn('status', InquiryStatus::paidAndWaiting()))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            // With nothing chosen, the open ones.
            ->when($status === null && $check === null, fn (Builder $query) => $query->whereIn('status', InquiryStatus::open()))
            ->when($check === 'waiting', fn (Builder $query) => $query->whereIn('status', InquiryStatus::paidAndWaiting())->whereDoesntHave('orderVerification'))
            ->when($check === 'checked', fn (Builder $query) => $query->whereHas('orderVerification'))
            ->when($status !== null && $isPayment, fn (Builder $query) => $query->withPaymentStatus($status))
            // Quoted stays beside the payment status until the order moves on.
            ->when($status !== null && ! $isPayment, fn (Builder $query) => $query->whereIn('status', $status === InquiryStatus::Quoted ? [$status, ...InquiryStatus::payments()] : [$status]));

        $rows = Paging::of($inquiries->with([...SalesInquiryPresenter::LISTED, 'projects', 'statusHistory', 'orderVerification'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('records/inquiries', [
            'filters' => ['q' => $search, 'status' => $status->value ?? $check, 'sort' => $sort],
            'sorts' => InquiryPresenter::sorts(),
            'checks' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::CHECKS), self::CHECKS),
            // They are never at an earlier one.
            'statuses' => $options(array_filter(
                [...InquiryStatus::open(), InquiryStatus::Completed, InquiryStatus::Cancelled],
                fn (InquiryStatus $case): bool => ! in_array($case, [InquiryStatus::Pending, InquiryStatus::Negotiation, InquiryStatus::SiteVisited, ...InquiryStatus::payments()], true),
            )),
            'payments' => $options(InquiryStatus::paidAndWaiting()),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => [
                ...SalesInquiryPresenter::listed($inquiry),
                'waiting' => $this->isWaiting($inquiry),
            ]),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, 'conversation.members']);
        $check = $inquiry->orderVerification;

        return Inertia::render('records/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // Whoever approved the order check is in the group chat.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => $inquiry->chatIdFor($request->user())],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'check' => [
                'url' => route('records.checks.show', $inquiry, absolute: false),
                'waiting' => $this->isWaiting($inquiry),
                'by' => $check?->verifiedBy->name,
                'when' => $check === null ? null : LocalTime::day($check->verified_at).' at '.LocalTime::clock($check->verified_at),
                'note' => $check?->note,
            ],
        ]);
    }

    private function isWaiting(Inquiry $inquiry): bool
    {
        return $inquiry->orderVerification === null && in_array($inquiry->status, InquiryStatus::paidAndWaiting(), true);
    }
}
