<?php

namespace App\Http\Controllers\Installation;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\InstallationPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Services\PrivateFiles;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inquiries whose job order sent them to the installers, for the Installation Coordinator to read. */
class InquiryController extends Controller
{
    /** The statuses an inquiry can have from its installers on. */
    private const array STATUSES = [
        InquiryStatus::AssigningInstallers, InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing,
        InquiryStatus::NotStarted, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation,
        InquiryStatus::Ongoing, InquiryStatus::Delayed, InquiryStatus::OnHold, InquiryStatus::ForRefund, InquiryStatus::Completed, InquiryStatus::Cancelled,
    ];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $inquiries = Inquiry::query()
            ->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::AssigningInstallers))
            // With no status chosen, the open ones.
            ->whereIn('status', $status === null ? InquiryStatus::open() : [$status])
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($inquiries
            ->with([...SalesInquiryPresenter::LISTED, 'projects', 'statusHistory', 'installerAssignments', 'jobOrder.file', 'conversation.members'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('installation/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], self::STATUSES),
            'sorts' => InquiryPresenter::sorts(),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => [
                ...SalesInquiryPresenter::listed($inquiry),
                'action' => InstallationPresenter::action($inquiry),
                'job_order_url' => $inquiry->jobOrder?->file === null ? null : PrivateFiles::present($inquiry->jobOrder->file)['url'],
                'chat_id' => $inquiry->chatIdFor($request->user()),
            ]),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, ...InstallationPresenter::LOAD]);
        $order = InstallationPresenter::of($inquiry, $request->user());
        $progress = OwnerInquiryPresenter::progress($inquiry, forOwner: false);

        return Inertia::render('installation/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            // Whoever worked on the installer or the materials is in the group chat.
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => $order['chat_id']],
            'progress' => [...$progress, 'next' => [...$progress['next'], ...InstallationPresenter::next($inquiry) ?? []]],
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'installation' => [
                'url' => route('installation.assignments.show', $inquiry, absolute: false),
                'job_order' => $order['job_order'],
                'installer' => $order['installer'],
                'projects' => array_map(fn (array $project): array => [
                    'name' => $project['name'],
                    'checked' => $project['checked'],
                    'materials' => count($project['supplies']),
                ], $order['projects']),
            ],
        ]);
    }
}
