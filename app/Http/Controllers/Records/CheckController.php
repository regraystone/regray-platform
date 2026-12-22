<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Http\Presenters\OrderCheckPresenter;
use App\Models\Inquiry;
use App\Queries\RecordsWork;
use App\Services\OrderVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The paid orders the Records Coordinator checks, one at a time, the longest waiting first. */
class CheckController extends Controller
{
    public function __construct(private readonly RecordsWork $work, private readonly OrderVerificationService $checks) {}

    /** The order that has waited longest, or none. */
    public function index(): Response
    {
        $first = $this->work->toCheck()->first();

        return $first === null ? $this->page(null) : $this->page($first);
    }

    public function show(Inquiry $inquiry): Response
    {
        Gate::authorize('view', $inquiry);

        return $this->page($inquiry);
    }

    public function store(Request $request, Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('view', $inquiry);

        $data = $request->validate([
            'checks' => ['required', 'array', 'size:'.count(OrderVerificationService::CHECKS)],
            'checks.*' => ['required', 'distinct', Rule::in(OrderVerificationService::CHECKS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'checks.required' => 'Tick every line of the checklist first.',
            'checks.size' => 'Tick every line of the checklist first.',
        ]);

        $this->checks->approve($inquiry, $request->user(), $data['note'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} moved to For job order."]);

        $next = $this->work->toCheck()->first();

        return $next === null ? to_route('records.checks') : to_route('records.checks.show', $next);
    }

    private function page(?Inquiry $inquiry): Response
    {
        $waiting = $this->work->toCheck()->get(['id', 'reference'])->map(fn (Inquiry $row): string => $row->reference)->values()->all();
        $index = $inquiry === null ? null : array_flip($waiting)[$inquiry->reference] ?? null;
        // The one after this, or the first when this is the last or already checked.
        $next = match (true) {
            $waiting === [] => null,
            $index === null => $waiting[0],
            default => $waiting[$index + 1] ?? ($index === 0 ? null : $waiting[0]),
        };

        $inquiry?->load(OrderCheckPresenter::LOAD);

        return Inertia::render('records/check', [
            'queue' => [
                'position' => $index === null ? null : $index + 1,
                'total' => count($waiting),
                'next' => $next === null ? null : route('records.checks.show', $next, absolute: false),
            ],
            'check' => $inquiry === null ? null : OrderCheckPresenter::of(
                $inquiry,
                fn (string $tab): string => route('records.inquiries.show', ['inquiry' => $inquiry, 'tab' => $tab], absolute: false),
            ),
            'record_url' => route('records.approvals', absolute: false),
        ]);
    }
}
