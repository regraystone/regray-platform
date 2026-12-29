<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Http\Presenters\JobOrderPresenter;
use App\Models\Inquiry;
use App\Queries\OperationsWork;
use App\Services\JobOrderService;
use App\Services\PrivateFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The Operations Coordinator's job orders to make or update, one at a time. */
class JobOrderController extends Controller
{
    public function __construct(private readonly OperationsWork $work) {}

    /** The order that has waited longest, or none. */
    public function index(): Response
    {
        return $this->page($this->work->waiting()->first());
    }

    public function show(Inquiry $inquiry): Response
    {
        Gate::authorize('view', $inquiry);

        return $this->page($inquiry);
    }

    public function store(Request $request, Inquiry $inquiry, JobOrderService $jobOrders): RedirectResponse
    {
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'submit' => ['required', 'boolean'],
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', ...PrivateFiles::rules()],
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

    private function page(?Inquiry $inquiry): Response
    {
        $inquiry?->load(JobOrderPresenter::LOAD);

        return Inertia::render('operations/job-order', [
            'waiting' => $this->work->waiting()->map(fn (Inquiry $row): array => JobOrderPresenter::card($row)),
            'job_order' => $inquiry === null ? null : JobOrderPresenter::of($inquiry),
            'inquiry_url' => $inquiry === null ? null : route(request()->user()?->isAdministrator() ? 'owner.inquiries.show' : 'operations.inquiries.show', $inquiry, absolute: false),
        ]);
    }
}
