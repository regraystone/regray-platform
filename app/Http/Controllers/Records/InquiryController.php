<?php

namespace App\Http\Controllers\Records;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\RecordsWork;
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

/** The inquiries whose initial payment came in. The Records Coordinator reads them and changes nothing. */
class InquiryController extends Controller
{
    private const array TABS = ['waiting' => 'To check', 'checked' => 'Checked', 'all' => 'All'];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'waiting';

        $inquiries = $this->tab($tab)->when($search !== '', fn (Builder $query) => $query->search($search));
        $rows = Paging::of($inquiries->with([...PaymentLedger::LOAD, 'client', 'projects', 'orderVerification.verifiedBy'])
            ->orderByRaw(RecordsWork::PAID_AT.' desc nulls last')->orderByDesc('id'));

        return Inertia::render('records/inquiries', [
            'filters' => ['tab' => $tab, 'q' => $search],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => $this->row($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE]);
        $check = $inquiry->orderVerification;

        return Inertia::render('records/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // The group chat is for the client and their team.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => null],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'check' => [
                'url' => route('records.checks.show', $inquiry, absolute: false),
                'waiting' => $check === null && in_array($inquiry->status, InquiryStatus::paidAndWaiting(), true),
                'by' => $check?->verifiedBy->name,
                'when' => $check === null ? null : LocalTime::day($check->verified_at).' at '.LocalTime::clock($check->verified_at),
                'note' => $check?->note,
            ],
        ]);
    }

    /** @return Builder<Inquiry> */
    private function tab(string $tab): Builder
    {
        $query = Inquiry::query()->whereHas('statusHistory', fn (Builder $row) => $row->whereIn('status', InquiryStatus::paidAndWaiting()));

        return match ($tab) {
            'waiting' => $query->whereIn('status', InquiryStatus::paidAndWaiting())->whereDoesntHave('orderVerification'),
            'checked' => $query->whereHas('orderVerification'),
            default => $query,
        };
    }

    /** @return array<string, mixed> */
    private function row(Inquiry $inquiry): array
    {
        $ledger = PaymentLedger::of($inquiry);
        $check = $inquiry->orderVerification;

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'payment' => PaymentPresenter::status($ledger),
            'total' => Money::signed($ledger->total),
            'checked' => $check === null ? null : ['by' => $check->verifiedBy->name, 'when' => LocalTime::shortDay($check->verified_at)],
            'waiting' => $check === null && in_array($inquiry->status, InquiryStatus::paidAndWaiting(), true),
        ];
    }
}
