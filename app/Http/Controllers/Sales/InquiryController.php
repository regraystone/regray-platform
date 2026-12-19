<?php

namespace App\Http\Controllers\Sales;

use App\Enums\InquiryStatus;
use App\Exceptions\ActionBlocked;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Http\Requests\Sales\SiteVisitRequest;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Services\InquiryService;
use App\Services\SiteVisitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The inquiries a sales person is assigned to. */
class InquiryController extends Controller
{
    private const int PAGE = 10;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), ['completed', 'cancelled'], true) ? (string) $request->query('tab') : 'open';
        $show = max(self::PAGE, min(500, $request->integer('show', self::PAGE)));
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());

        $inquiries = $this->tab($user, $tab)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status));

        return Inertia::render('sales/inquiries', [
            'tab' => $tab,
            'counts' => [
                'open' => $this->tab($user, 'open')->count(),
                'completed' => $this->tab($user, 'completed')->count(),
                'cancelled' => $this->tab($user, 'cancelled')->count(),
            ],
            'filters' => ['q' => $search, 'status' => $status?->value],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], InquiryStatus::open()),
            'total' => $inquiries->clone()->count(),
            'inquiries' => $inquiries
                ->with(SalesWork::STEP)
                ->latest()
                ->latest('id')
                ->limit($show)
                ->get()
                ->map(fn (Inquiry $inquiry): array => InquiryPresenter::salesRow($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE]);

        return Inertia::render('sales/inquiry', [
            'inquiry' => InquiryPresenter::detail($inquiry),
            'sales' => SalesInquiryPresenter::of($inquiry),
            'can' => [
                'edit' => $request->user()->can('edit', $inquiry),
                'note' => $request->user()->can('addNote', $inquiry),
            ],
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'times' => SiteVisitRequest::startTimes(),
            'durations' => SiteVisitController::durations(),
        ]);
    }

    /** The statuses Sales sets. The system sets the others when a step is finished. */
    public function status(Request $request, Inquiry $inquiry, InquiryService $inquiries, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('setStatus', $inquiry);

        $data = $request->validate([
            'action' => ['required', Rule::in(['visited', 'revision', 'hold', 'resume', 'cancel'])],
            'reason' => ['nullable', Rule::requiredIf(in_array($request->input('action'), ['revision', 'hold', 'cancel'], true)), 'string', 'max:1000'],
        ]);
        $user = $request->user();

        if ($data['action'] === 'cancel') {
            Gate::authorize('cancel', $inquiry);
        }

        match ($data['action']) {
            'visited' => $visits->markVisited($this->visitToMark($inquiry), $user),
            'revision' => $inquiries->askForRevision($inquiry, $user, $data['reason']),
            'hold' => $inquiries->hold($inquiry, $user, $data['reason']),
            'resume' => $inquiries->resume($inquiry, $user),
            default => $inquiries->cancelUnpaid($inquiry, $user, $data['reason']),
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is now at {$inquiry->refresh()->status->label()}."]);

        return back();
    }

    public function storeNote(Request $request, Inquiry $inquiry, InquiryService $inquiries): RedirectResponse
    {
        Gate::authorize('addNote', $inquiry);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $inquiries->addNote($inquiry, $request->user(), $data['body']);

        return back();
    }

    private function visitToMark(Inquiry $inquiry): SiteVisit
    {
        return $inquiry->siteVisits->first(fn (SiteVisit $visit): bool => $visit->canBeMarkedVisited())
            ?? throw new ActionBlocked('The client has to confirm a site visit, and it has to have started.');
    }

    /** @return Builder<Inquiry> */
    private function tab(User $user, string $tab): Builder
    {
        $mine = Inquiry::query()->assignedTo($user);

        return match ($tab) {
            'completed' => $mine->where('status', InquiryStatus::Completed),
            'cancelled' => $mine->where('status', InquiryStatus::Cancelled),
            default => $mine->whereIn('status', InquiryStatus::open()),
        };
    }
}
