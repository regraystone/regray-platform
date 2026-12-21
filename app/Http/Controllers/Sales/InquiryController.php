<?php

namespace App\Http\Controllers\Sales;

use App\Enums\InquiryStatus;
use App\Exceptions\ActionBlocked;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Services\InquiryService;
use App\Services\SiteVisitService;
use App\Support\Paging;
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
    /** The pages of an inquiry, by their name in the address. */
    private const array TABS = ['overview', 'projects', 'quotations', 'documents', 'activity'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());

        $isPayment = in_array($status, InquiryStatus::payments(), true);
        $options = fn (array $cases): array => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], array_values($cases));

        $inquiries = Inquiry::query()->assignedTo($user)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            // Completed and cancelled ones show only when asked for.
            ->when($status === null, fn (Builder $query) => $query->whereIn('status', InquiryStatus::open()))
            ->when($status !== null && $isPayment, fn (Builder $query) => $query->withPaymentStatus($status))
            // Quoted stays beside the payment status until the order moves on.
            ->when($status !== null && ! $isPayment, fn (Builder $query) => $query->whereIn('status', $status === InquiryStatus::Quoted ? [$status, ...InquiryStatus::payments()] : [$status]));

        $rows = Paging::of($inquiries->with([...SalesWork::STEP, ...SalesInquiryPresenter::ROW])->latest()->latest('id'));

        return Inertia::render('sales/inquiries', [
            'filters' => ['q' => $search, 'status' => $status?->value],
            'statuses' => $options(array_filter([...InquiryStatus::open(), InquiryStatus::Completed, InquiryStatus::Cancelled], fn (InquiryStatus $case): bool => ! in_array($case, InquiryStatus::payments(), true))),
            'payments' => $options(InquiryStatus::payments()),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => SalesInquiryPresenter::row($inquiry, $user)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE]);

        return Inertia::render('sales/inquiry', [
            'tab' => in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : self::TABS[0],
            'inquiry' => InquiryPresenter::detail($inquiry),
            'sales' => SalesInquiryPresenter::of($inquiry),
            'can' => [
                'edit' => $request->user()->can('edit', $inquiry),
                'note' => $request->user()->can('addNote', $inquiry),
            ],
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
        ]);
    }

    /** The statuses Sales sets. The system sets the others when a step is finished. */
    public function status(Request $request, Inquiry $inquiry, InquiryService $inquiries, SiteVisitService $visits): RedirectResponse
    {
        Gate::authorize('setStatus', $inquiry);

        $data = $request->validate([
            'action' => ['required', Rule::in(['visited', 'revision', 'hold', 'resume', 'cancel'])],
            'reason' => ['nullable', Rule::requiredIf(in_array($request->input('action'), ['revision', 'hold', 'cancel'], true)), 'string', 'max:500'],
        ]);
        $note = $data['reason'] ?? null;
        $user = $request->user();

        if ($data['action'] === 'cancel') {
            Gate::authorize('cancel', $inquiry);
        }

        match ($data['action']) {
            'visited' => $visits->markVisited($this->visitToMark($inquiry), $user, $note),
            'revision' => $inquiries->askForRevision($inquiry, $user, $data['reason']),
            'hold' => $inquiries->hold($inquiry, $user, $data['reason']),
            'resume' => $inquiries->resume($inquiry, $user, $note),
            default => $inquiries->cancelUnpaid($inquiry, $user, $data['reason']),
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} moved to {$inquiry->refresh()->status->label()}."]);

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
}
