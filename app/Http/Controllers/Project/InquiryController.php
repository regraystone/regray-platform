<?php

namespace App\Http\Controllers\Project;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\ProjectPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Queries\InquiryHistory;
use App\Queries\ProjectWork;
use App\Queries\SalesWork;
use App\Services\PrivateFiles;
use App\Services\ScheduleService;
use App\Support\DateRange;
use App\Support\LocalTime;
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
            ->with([...SalesInquiryPresenter::LISTED, 'projects', 'statusHistory', 'jobOrder.file', 'conversation.members'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('project/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], self::STATUSES),
            'sorts' => InquiryPresenter::sorts(),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => [
                ...SalesInquiryPresenter::listed($inquiry),
                'job_order_url' => $inquiry->jobOrder?->file === null ? null : PrivateFiles::present($inquiry->jobOrder->file)['url'],
                'chat_id' => $inquiry->chatIdFor($request->user()),
            ]),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, ...ProjectPresenter::LOAD, 'conversation.members']);

        return Inertia::render('project/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => $inquiry->chatIdFor($request->user())],
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'schedule' => self::schedule($inquiry),
        ]);
    }

    /**
     * The Schedule box: the approved dates, or the last ones sent until the
     * client approves. Needs ProjectPresenter::LOAD.
     *
     * @return array<string, mixed>
     */
    private static function schedule(Inquiry $inquiry): array
    {
        $approved = $inquiry->approvedSchedule();
        $latest = $inquiry->latestSchedule();
        $shown = $approved ?? $latest;

        return [
            'needs_dates' => ScheduleService::locked($inquiry) === null && ScheduleService::needsDates($inquiry),
            'wanted' => $inquiry->target_date?->format('M j, Y'),
            'finish' => $shown?->endsOn()?->format('M j, Y'),
            'state' => match (true) {
                $approved !== null => ['label' => 'Approved', 'tone' => 'green'],
                $latest === null => ['label' => 'Not sent', 'tone' => 'slate'],
                ScheduleService::lapsed($inquiry) => ['label' => 'Dates passed', 'tone' => 'rose'],
                $latest->response === null => ['label' => 'With the client', 'tone' => 'amber'],
                default => ['label' => 'Another date asked', 'tone' => 'rose'],
            },
            'finished' => $inquiry->projects->whereNotNull('finished_at')->count(),
            'projects' => $inquiry->projects->map(function (InquiryProject $project) use ($shown): array {
                $dates = $shown?->of($project);

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'dates' => match (true) {
                        $project->finished_at !== null => 'Finished '.LocalTime::shortDay($project->finished_at),
                        $dates !== null => DateRange::of($dates->starts_on, $dates->ends_on),
                        default => 'No dates yet',
                    },
                    'state' => match (true) {
                        $project->finished_at !== null => ['label' => 'Finished', 'tone' => 'green'],
                        $project->started_at !== null => ['label' => 'In progress', 'tone' => 'yellow'],
                        default => ['label' => 'Not started', 'tone' => 'slate'],
                    },
                ];
            })->all(),
        ];
    }
}
