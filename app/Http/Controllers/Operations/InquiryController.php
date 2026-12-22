<?php

namespace App\Http\Controllers\Operations;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\JobOrderPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Services\JobOrderService;
use App\Support\LocalTime;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inquiries whose order the Records Coordinator approved, for the Operations Coordinator to read. */
class InquiryController extends Controller
{
    /** The statuses an inquiry can have from the job order on. */
    private const array STATUSES = [
        InquiryStatus::ForJobOrder, InquiryStatus::AssigningInstallers, InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing,
        InquiryStatus::NotStarted, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation,
        InquiryStatus::Ongoing, InquiryStatus::Delayed, InquiryStatus::OnHold, InquiryStatus::ForRefund, InquiryStatus::Completed, InquiryStatus::Cancelled,
    ];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $inquiries = Inquiry::query()
            ->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::ForJobOrder))
            // With no status chosen, the open ones.
            ->whereIn('status', $status === null ? InquiryStatus::open() : [$status])
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($inquiries
            ->with([...SalesInquiryPresenter::LISTED, 'projects'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('operations/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], self::STATUSES),
            'sorts' => InquiryPresenter::sorts(),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => SalesInquiryPresenter::listed($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, ...JobOrderService::LOAD, 'jobOrder.createdBy']);
        $jobOrder = $inquiry->jobOrder;
        $check = $inquiry->orderVerification;

        return Inertia::render('operations/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // The group chat is for the client and their team.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => null],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'job_order' => [
                'url' => route('operations.job-orders.show', $inquiry, absolute: false),
                'number' => $jobOrder?->number,
                'state' => JobOrderPresenter::badge(JobOrderPresenter::state($inquiry)),
                'by' => $jobOrder?->createdBy->name,
                'issued' => $jobOrder?->issued_at === null ? null : LocalTime::day($jobOrder->issued_at).' at '.LocalTime::clock($jobOrder->issued_at),
                'file' => $jobOrder?->file === null ? null : JobOrderPresenter::file($jobOrder->file),
                'note' => $check?->note,
                'checked_by' => $check?->verifiedBy->name,
            ],
        ]);
    }
}
