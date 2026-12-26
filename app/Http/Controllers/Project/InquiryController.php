<?php

namespace App\Http\Controllers\Project;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\ProjectPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\ProjectWork;
use App\Queries\SalesWork;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inquiries whose materials are all released, for the Project Coordinator to read. */
class InquiryController extends Controller
{
    /** The statuses an inquiry can have from its schedule on. */
    private const array STATUSES = [
        InquiryStatus::NotStarted, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation,
        InquiryStatus::Ongoing, InquiryStatus::Delayed, InquiryStatus::OnHold, InquiryStatus::Sourcing, InquiryStatus::ForRefund,
        InquiryStatus::Completed, InquiryStatus::Cancelled,
    ];

    public function index(Request $request, ProjectWork $work): Response
    {
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $inquiries = $work->reached()
            // With no status chosen, the open ones.
            ->whereIn('status', $status === null ? InquiryStatus::open() : [$status])
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($inquiries
            ->with([...SalesInquiryPresenter::LISTED, 'projects'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('project/inquiries', [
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
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, ...ProjectPresenter::LOAD]);
        $row = ProjectPresenter::row($inquiry);

        return Inertia::render('project/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // The group chat is for the client and their team.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => null],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'project' => [
                'url' => $row['action'] === 'Schedule'
                    ? route('project.schedule', $inquiry, absolute: false)
                    : route('project.projects.show', $inquiry, absolute: false),
                'action' => $row['action'] === 'Schedule' ? 'Set the schedule' : 'Open the project',
                'target' => $row['target'],
                'note' => $row['note'],
                'finished' => $row['finished'],
                'projects' => $row['projects'],
            ],
        ]);
    }
}
