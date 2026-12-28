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
use App\Queries\SupplyWork;
use App\Services\MaterialReleaseService;
use App\Services\PrivateFiles;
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

    public function index(Request $request, SupplyWork $work): Response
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
            ->with([...SalesInquiryPresenter::LISTED, 'projects', 'statusHistory', 'jobOrder.file'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        $onPreorder = $work->onPreorder()->whereKey($rows->getCollection()->pluck('id'))->pluck('id')->all();

        return Inertia::render('supply/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], self::STATUSES),
            'sorts' => InquiryPresenter::sorts(),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => [
                ...SalesInquiryPresenter::listed($inquiry),
                'materials_url' => MaterialReleaseService::reached($inquiry) || in_array($inquiry->id, $onPreorder, true) ? route('supply.releases.show', $inquiry, absolute: false) : null,
                'job_order_url' => $inquiry->jobOrder?->file === null ? null : PrivateFiles::present($inquiry->jobOrder->file)['url'],
            ]),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history, SupplyWork $work): Response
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
                // A preorder can arrive before the order gets there.
                'url' => $reached || $work->onPreorder()->whereKey($inquiry->id)->exists() ? route('supply.releases.show', $inquiry, absolute: false) : null,
                'reached' => $reached,
                'progress' => $order['progress'],
                'lines' => array_merge(...array_map(fn (array $project): array => [
                    ...array_map(fn (array $line): array => [
                        'key' => "stone-{$line['item_id']}",
                        'name' => $line['name'],
                        'project' => $project['name'],
                        'need' => $line['need'],
                        'state' => $line['state'],
                    ], $project['lines']),
                    ...array_map(fn (array $supply): array => [
                        'key' => "supply-{$supply['id']}",
                        'name' => $supply['name'],
                        'project' => $project['name'],
                        'need' => "{$supply['need']} needed",
                        'state' => $supply['state'],
                    ], $project['supplies']),
                ], $order['projects'])),
            ],
        ]);
    }
}
