<?php

namespace App\Http\Controllers\Sales;

use App\Enums\QuotationState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\QuotationPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Http\Requests\Sales\QuotationRequest;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Queries\SalesWork;
use App\Services\PrivateFiles;
use App\Services\QuotationLetter;
use App\Services\QuotationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Quotations: priced by project, sent to the owner, and revised. */
class QuotationController extends Controller
{
    /** The tabs of the list, and the states each one holds. */
    private const array TABS = [
        'drafts' => [QuotationState::Draft, QuotationState::Withdrawn, QuotationState::Returned],
        'owner' => [QuotationState::Waiting],
        'client' => [QuotationState::WithClient, QuotationState::ChangesAsked, QuotationState::Expired],
        'closed' => [QuotationState::Accepted, QuotationState::Declined],
    ];

    /** The latest revision of every inquiry. Older ones are on the inquiry's own page. */
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'all';

        $quotations = Inquiry::query()
            ->assignedTo($request->user())
            ->whereHas('quotations')
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with(['client', 'projects', 'quotations.approval.decidedBy', 'quotations.response', 'quotations.letters', 'quotations.drawings', 'quotations.createdBy'])
            ->get()
            ->map(fn (Inquiry $inquiry): Quotation => $inquiry->quotations->firstOrFail())
            ->sortByDesc('updated_at');
        $inTab = fn (string $key): callable => fn (Quotation $quotation): bool => in_array($quotation->state(), self::TABS[$key], true);

        return Inertia::render('sales/quotations', [
            'tab' => $tab,
            'search' => $search,
            'counts' => ['all' => $quotations->count(), ...collect(self::TABS)->map(fn (array $states, string $key): int => $quotations->filter($inTab($key))->count())->all()],
            'quotations' => ($tab === 'all' ? $quotations : $quotations->filter($inTab($tab)))
                ->map(fn (Quotation $quotation): array => QuotationPresenter::summary($quotation))
                ->values(),
        ]);
    }

    /** Picking the inquiry to quote. */
    public function create(Request $request, SalesWork $work): Response
    {
        return Inertia::render('sales/new-quotation', [
            'inquiries' => $work->openInquiries($request->user())->with(SalesWork::STEP)->get()
                ->map(fn (Inquiry $inquiry): array => [
                    ...InquiryPresenter::salesRow($inquiry),
                    'quote' => SalesInquiryPresenter::quote($inquiry, $inquiry->latestQuotation()),
                ]),
        ]);
    }

    public function store(Request $request, Inquiry $inquiry, QuotationService $quotations): RedirectResponse
    {
        Gate::authorize('quote', $inquiry);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $quotation = $quotations->open($inquiry, $request->user(), $data['reason'] ?? null);

        return to_route('sales.quotations.edit', [$inquiry, $quotation]);
    }

    /** The page that prices a quotation. One already sent is shown, and cannot be changed. */
    public function edit(Inquiry $inquiry, Quotation $quotation): Response
    {
        Gate::authorize('view', $inquiry);
        $quotation = QuotationPresenter::load($inquiry)->quotations->firstOrFail('id', $quotation->id);

        return Inertia::render('sales/quotation', ['quotation' => QuotationPresenter::detail($quotation)]);
    }

    public function update(QuotationRequest $request, Inquiry $inquiry, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        $quotation = $quotations->save($quotation, $request->user(), $request->validated());

        if (! $request->isSubmitting()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => "{$quotation->name()} is saved."]);

            return back();
        }

        $quotations->submit($quotation, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$quotation->name()} is with the owner. The client sees it once it is approved."]);

        return to_route('sales.inquiries.show', $inquiry);
    }

    /** The letter as it would be sent now, from what was last saved. */
    public function letter(Inquiry $inquiry, Quotation $quotation, QuotationLetter $letter): HttpResponse
    {
        Gate::authorize('view', $inquiry);

        return response($letter->render($quotation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.QuotationLetter::name($quotation).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function withdraw(Request $request, Inquiry $inquiry, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        Gate::authorize('quote', $inquiry);
        $quotations->withdraw($quotation, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$quotation->name()} is withdrawn. You can change it and send it again."]);

        return back();
    }

    public function storeDrawings(Request $request, Inquiry $inquiry, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        Gate::authorize('quote', $inquiry);
        $room = PrivateFiles::MAX_FILES - $quotation->drawings()->count();
        $data = $request->validate(
            ['files' => ['required', 'array', "max:{$room}"], 'files.*' => PrivateFiles::RULES],
            ['files.max' => 'A quotation can have up to '.PrivateFiles::MAX_FILES.' drawings.'],
            ['files.*' => 'file'],
        );
        $quotations->addDrawings($quotation, $request->user(), array_values($data['files']));

        return back();
    }

    public function destroyDrawing(Request $request, Inquiry $inquiry, Quotation $quotation, File $file, QuotationService $quotations): RedirectResponse
    {
        Gate::authorize('quote', $inquiry);
        abort_unless($quotation->inquiry_id === $inquiry->id, 404);
        $quotations->removeDrawing($quotation, $request->user(), $file);

        return back();
    }
}
