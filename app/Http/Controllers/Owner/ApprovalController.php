<?php

namespace App\Http\Controllers\Owner;

use App\Enums\Permission;
use App\Enums\QuotationDecision;
use App\Enums\QuotationState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ApprovalPresenter;
use App\Http\Presenters\QuotationPresenter;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\User;
use App\Queries\ApprovalWork;
use App\Services\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What waits for the owner, or for their backup. App\Http\Controllers\Owner\RefundController decides on the refunds. */
class ApprovalController extends Controller
{
    public function __construct(private readonly ApprovalWork $work) {}

    /** Opens the one that has waited longest. */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $quotation = $this->work->waiting($user)->first();
        $refund = $this->work->refunds($user)->first();

        return $refund !== null && ($quotation === null || $refund->created_at->lt($quotation->submitted_at))
            ? app(RefundController::class)->show($request, $refund, $this)
            : $this->page($user, $quotation);
    }

    public function show(Request $request, Quotation $quotation): Response|RedirectResponse
    {
        Gate::authorize('decide', $quotation);
        QuotationPresenter::load($quotation->inquiry);

        // From an old notification or another tab.
        if ($quotation->state() !== QuotationState::Waiting) {
            Inertia::flash('toast', ['type' => 'info', 'message' => "{$quotation->name()} for {$quotation->inquiry->client->full_name} is not waiting any more."]);

            return $request->user()->can(Permission::InquiriesViewAll->value)
                ? to_route('owner.inquiries.show', $quotation->inquiry)
                : to_route('owner.approvals');
        }

        return $this->page($request->user(), $quotation);
    }

    public function decide(Request $request, Quotation $quotation, QuotationService $quotations): RedirectResponse
    {
        Gate::authorize('decide', $quotation);

        $data = $request->validate([
            'decision' => ['required', Rule::enum(QuotationDecision::class)],
            'reason' => ['nullable', 'required_if:decision,'.QuotationDecision::Returned->value, 'string', 'max:1000'],
            'version' => ['required', 'integer'],
        ], ['reason.required_if' => 'Write what Sales has to change.']);

        $decision = QuotationDecision::from($data['decision']);
        $isApproved = $decision === QuotationDecision::Approved;
        $quotations->decide($quotation, $request->user(), $decision, $isApproved ? null : $data['reason'], (int) $data['version']);

        $name = "{$quotation->name()} for {$quotation->inquiry->client->full_name}";
        Inertia::flash('toast', ['type' => 'success', 'message' => $isApproved ? "{$name} is approved, and the client can see it." : "{$name} went back to Sales."]);

        return to_route($request->user()->isAdministrator() ? 'admin.approvals' : 'owner.approvals');
    }

    /** @param  array<string, mixed>|null  $refund */
    public function page(User $user, ?Quotation $selected = null, ?array $refund = null): Response
    {
        return Inertia::render('owner/approvals', [
            'waiting' => $this->waiting($user),
            'refund' => $refund,
            'quotation' => $selected === null ? null : ApprovalPresenter::detail($selected),
        ]);
    }

    /**
     * Quotations and refunds in one list, the longest waiting first.
     *
     * @return list<array<string, mixed>>
     */
    private function waiting(User $user): array
    {
        $quotations = $this->work->waiting($user)->with(['inquiry.client', 'createdBy'])->get()
            ->map(fn (Quotation $quotation): array => ['since' => $quotation->submitted_at, 'card' => ApprovalPresenter::card($quotation)]);
        $refunds = $this->work->refunds($user)->with(['quotation.inquiry.client', 'requestedBy'])->get()
            ->map(fn (Refund $refund): array => ['since' => $refund->created_at, 'card' => ApprovalPresenter::refundCard($refund)]);

        return array_values(collect([...$quotations, ...$refunds])->sortBy('since')->pluck('card')->all());
    }
}
