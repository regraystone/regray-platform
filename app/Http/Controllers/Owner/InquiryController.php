<?php

namespace App\Http\Controllers\Owner;

use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\User;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Every inquiry, for the Owner to read. */
class InquiryController extends Controller
{
    private const int PAGE = 10;

    private const array SORTS = ['needs' => 'Needs you first', 'newest' => 'Newest first', 'oldest' => 'Oldest first'];

    public function index(Request $request): Response
    {
        $show = max(self::PAGE, min(500, $request->integer('show', self::PAGE)));
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sales = $request->integer('sales') ?: null;
        $sort = $request->string('sort')->toString();
        $sort = isset(self::SORTS[$sort]) ? $sort : 'needs';

        $inquiries = Inquiry::query()
            // With no status chosen, the open ones.
            ->whereIn('status', $status === null ? InquiryStatus::open() : [$status])
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($sales !== null, fn (Builder $query) => $query->whereHas('staff', fn (Builder $row) => $row->where('role', Role::Sales)->where('user_id', $sales)));

        return Inertia::render('owner/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value, 'sales' => $sales === null ? null : (string) $sales, 'sort' => $sort],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], [...InquiryStatus::open(), InquiryStatus::Completed, InquiryStatus::Cancelled]),
            'sales_people' => User::role(Role::Sales->value)->orderBy('name')->get()->map(fn (User $person): array => ['value' => (string) $person->id, 'label' => $person->name]),
            'sorts' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::SORTS), self::SORTS),
            'total' => $inquiries->clone()->count(),
            'inquiries' => $inquiries
                ->with(['client', 'projects', 'staff.user', 'statusHistory', 'quotations.approval', 'quotations.response', 'refunds'])
                ->when($sort === 'needs', fn (Builder $query) => $query
                    ->orderByRaw('(status = ?) desc', [InquiryStatus::ForRefund->value])
                    ->orderByDesc(Quotation::query()->waiting()->whereColumn('inquiry_id', 'inquiries.id')->selectRaw('count(*)')))
                ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id'))
                ->limit($show)
                ->get()
                ->map(fn (Inquiry $inquiry): array => OwnerInquiryPresenter::row($inquiry)),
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
