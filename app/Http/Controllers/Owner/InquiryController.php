<?php

namespace App\Http\Controllers\Owner;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Queries\StaffPicker;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Every inquiry, for the Owner to read. */
class InquiryController extends Controller
{
    private const array SORTS = ['needs' => 'Needs you first', ...InquiryPresenter::SORTS];

    public function index(Request $request, StaffPicker $staff): Response
    {
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString(), self::SORTS);

        $inquiries = Inquiry::query()
            // With no status chosen, the open ones.
            ->whereIn('status', $status === null ? InquiryStatus::open() : [$status])
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($inquiries
            ->with([...SalesInquiryPresenter::LISTED, 'conversation', 'projects', 'quotations.approval', 'quotations.response', 'refunds', 'staff.user'])
            ->when($sort === 'needs', fn (Builder $query) => $query
                ->orderByRaw('(status = ?) desc', [InquiryStatus::ForRefund->value])
                ->orderByDesc(Quotation::query()->waiting()->whereColumn('inquiry_id', 'inquiries.id')->selectRaw('count(*)')))
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('owner/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], [...InquiryStatus::open(), InquiryStatus::Completed, InquiryStatus::Cancelled]),
            'sorts' => InquiryPresenter::sorts(self::SORTS),
            'paging' => Paging::present($rows),
            // Who can take over an inquiry, for who may change its team.
            'people' => $request->user()->can(Permission::InquiriesReplaceStaff->value) ? [
                'sales' => $staff->withOpenInquiries(Role::Sales),
                'draftsmen' => $staff->withOpenInquiries(Role::Draftsman),
            ] : null,
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => OwnerInquiryPresenter::row($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE]);

        return Inertia::render('owner/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            'inquiry' => InquiryPresenter::detail($inquiry),
            'progress' => OwnerInquiryPresenter::progress($inquiry),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
        ]);
    }
}
