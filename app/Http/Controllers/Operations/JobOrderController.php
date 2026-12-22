<?php

namespace App\Http\Controllers\Operations;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\JobOrderPresenter;
use App\Models\Inquiry;
use App\Queries\OperationsWork;
use App\Services\JobOrderService;
use App\Services\PrivateFiles;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The Operations Coordinator's job orders: those to make or update, and those out. */
class JobOrderController extends Controller
{
    private const array TABS = ['waiting' => 'To do', 'issued' => 'Submitted', 'all' => 'All'];

    public function __construct(private readonly OperationsWork $work) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'waiting';

        $inquiries = $this->tab($tab)->when($search !== '', fn (Builder $query) => $query->search($search));
        $rows = Paging::of($inquiries->with([...JobOrderService::LOAD, 'client', 'orderVerification.verifiedBy'])
            ->orderByRaw(OperationsWork::VERIFIED_AT.($tab === 'waiting' ? ' asc' : ' desc').' nulls last')->orderBy('id'));

        return Inertia::render('operations/job-orders', [
            'filters' => ['tab' => $tab, 'q' => $search],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'paging' => Paging::present($rows),
            'job_orders' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => JobOrderPresenter::row($inquiry)),
        ]);
    }

    public function show(Inquiry $inquiry): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load(JobOrderPresenter::LOAD);

        return Inertia::render('operations/job-order', [
            'job_order' => JobOrderPresenter::of($inquiry),
            'inquiry_url' => route('operations.inquiries.show', $inquiry, absolute: false),
        ]);
    }

    public function store(Request $request, Inquiry $inquiry, JobOrderService $jobOrders): RedirectResponse
    {
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'submit' => ['required', 'boolean'],
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', ...PrivateFiles::RULES],
        ], [
            'notes.*.max' => 'Keep each note under 1,000 characters.',
        ]);

        $submit = (bool) $data['submit'];
        $wasOut = $inquiry->jobOrder()->whereNotNull('issued_at')->exists();
        $jobOrder = $jobOrders->save($inquiry, $request->user(), $data['notes'] ?? [], $request->file('file'), $submit);

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            ! $submit => "{$jobOrder->number} saved as a draft.",
            $wasOut => "{$jobOrder->number} updated.",
            default => "{$jobOrder->number} submitted. {$inquiry->reference} moved to {$inquiry->refresh()->status->label()}.",
        }]);

        return $submit && ! $wasOut
            ? to_route('operations.job-orders')
            : to_route('operations.job-orders.show', $inquiry);
    }

    public function destroyFile(Request $request, Inquiry $inquiry, JobOrderService $jobOrders): RedirectResponse
    {
        Gate::authorize('view', $inquiry);

        $jobOrders->removeFile($inquiry, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'File removed.']);

        return to_route('operations.job-orders.show', $inquiry);
    }

    /** @return Builder<Inquiry> */
    private function tab(string $tab): Builder
    {
        return match ($tab) {
            'waiting' => Inquiry::query()->where(fn (Builder $query) => $query
                ->whereIn('id', $this->work->toCreate()->reorder()->select('inquiries.id'))
                ->orWhereIn('id', $this->work->toUpdate()->pluck('id')->all())),
            'issued' => Inquiry::query()->whereHas('jobOrder', fn (Builder $jobOrder) => $jobOrder->whereNotNull('issued_at')),
            default => Inquiry::query()->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::ForJobOrder)),
        };
    }
}
