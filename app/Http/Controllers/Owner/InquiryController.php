<?php

namespace App\Http\Controllers\Owner;

use App\Enums\InquiryStage;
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
        $tab = $request->string('tab')->toString();
        $tab = in_array($tab, ['completed', 'cancelled'], true) ? $tab : 'open';
        // Only the open ones have a step and a status to choose.
        $stage = $tab === 'open' ? InquiryStage::tryFrom($request->string('step')->toString()) : null;
        $status = $tab === 'open' ? InquiryStatus::tryFrom($request->string('status')->toString()) : null;
        $sales = $request->integer('sales') ?: null;
        $sort = $request->string('sort')->toString();
        $sort = isset(self::SORTS[$sort]) ? $sort : 'needs';

        $counts = Inquiry::query()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $count = fn (array $statuses): int => (int) collect($statuses)->sum(fn (InquiryStatus $case): int => (int) ($counts[$case->value] ?? 0));

        $inquiries = Inquiry::query()
            ->whereIn('status', match ($tab) {
                'completed' => [InquiryStatus::Completed],
                'cancelled' => [InquiryStatus::Cancelled],
                default => $stage?->statuses() ?? InquiryStatus::open(),
            })
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($sales !== null, fn (Builder $query) => $query->whereHas('staff', fn (Builder $row) => $row->where('role', Role::Sales)->where('user_id', $sales)));

        return Inertia::render('owner/inquiries', [
            'filters' => ['tab' => $tab, 'q' => $search, 'step' => $stage?->value, 'status' => $status?->value, 'sales' => $sales === null ? null : (string) $sales, 'sort' => $sort],
            'tabs' => [
                ['value' => 'open', 'label' => 'Open', 'count' => $count(InquiryStatus::open())],
                ['value' => 'completed', 'label' => 'Completed', 'count' => $count([InquiryStatus::Completed])],
                ['value' => 'cancelled', 'label' => 'Cancelled', 'count' => $count([InquiryStatus::Cancelled])],
            ],
            'steps' => array_map(fn (InquiryStage $case): array => ['value' => $case->value, 'label' => $case->label(), 'count' => $count($case->statuses())], InquiryStage::cases()),
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], InquiryStatus::open()),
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
