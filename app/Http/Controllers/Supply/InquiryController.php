<?php

namespace App\Http\Controllers\Supply;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Http\Presenters\SupplyPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Services\MaterialReleaseService;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The paid orders, whose stock is held from the initial payment on, for Supply Operations to read. */
class InquiryController extends Controller
{
    /** The statuses an inquiry can have once it is paid. */
    private const array STATUSES = [
        InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid, InquiryStatus::ForJobOrder, InquiryStatus::AssigningInstallers, InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing,
        InquiryStatus::NotStarted, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation,
        InquiryStatus::Ongoing, InquiryStatus::Delayed, InquiryStatus::OnHold, InquiryStatus::ForRefund, InquiryStatus::Completed, InquiryStatus::Cancelled,
    ];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $inquiries = Inquiry::query()
            ->whereHas('statusHistory', fn (Builder $row) => $row->whereIn('status', InquiryStatus::paidAndWaiting()))
            // With no status chosen, the open ones.
            ->whereIn('status', $status === null ? InquiryStatus::open() : [$status])
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($inquiries
            ->with([...SalesInquiryPresenter::LISTED, 'projects'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('supply/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], self::STATUSES),
            'sorts' => InquiryPresenter::sorts(),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => SalesInquiryPresenter::listed($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, ...SupplyPresenter::LOAD]);
        $order = SupplyPresenter::order($inquiry);
        $reached = MaterialReleaseService::reached($inquiry);

        return Inertia::render('supply/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // The group chat is for the client and their team.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => null],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'supply' => [
                'url' => match (true) {
                    MaterialReleaseService::returnsWaiting($inquiry) => route('supply.returns.show', $inquiry, absolute: false),
                    $reached => route('supply.releases.show', $inquiry, absolute: false),
                    default => null,
                },
                'reached' => $reached,
                'progress' => $order['progress'],
                'lines' => array_merge(...array_map(fn (array $project): array => array_map(fn (array $line): array => [
                    'name' => $line['name'],
                    'project' => $project['name'],
                    'need' => $line['need'],
                    'state' => $line['state'],
                ], $project['lines']), $order['projects'])),
            ],
        ]);
    }
}
