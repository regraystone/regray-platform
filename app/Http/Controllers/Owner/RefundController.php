<?php

namespace App\Http\Controllers\Owner;

use App\Enums\Permission;
use App\Enums\RefundDecision;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ApprovalPresenter;
use App\Models\Refund;
use App\Services\RefundService;
use App\Support\PaymentLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The refunds that wait for the owner, or for their backup. */
class RefundController extends Controller
{
    public function show(Request $request, Refund $refund, ApprovalController $approvals): Response|RedirectResponse
    {
        Gate::authorize('decide', $refund);
        $inquiry = $refund->quotation->inquiry;

        // From an old notification or another tab.
        if ($refund->decision !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => "The refund for {$inquiry->client->full_name} is not waiting any more."]);

            return $request->user()->can(Permission::InquiriesViewAll->value)
                ? to_route('owner.inquiries.show', $inquiry)
                : to_route('owner.approvals');
        }

        $inquiry->load([...PaymentLedger::LOAD, 'projects', 'client', 'statusHistory', 'staff.user']);

        return $approvals->page($request->user(), refund: ApprovalPresenter::refund($refund));
    }

    public function decide(Request $request, Refund $refund, RefundService $refunds): RedirectResponse
    {
        Gate::authorize('decide', $refund);

        $data = $request->validate([
            'decision' => ['required', Rule::enum(RefundDecision::class)],
            'reason' => ['nullable', 'required_if:decision,'.RefundDecision::Declined->value, 'string', 'max:1000'],
        ], ['reason.required_if' => 'Write why you decline it.']);

        $decision = RefundDecision::from($data['decision']);
        $isApproved = $decision === RefundDecision::Approved;
        $refunds->decide($refund, $request->user(), $decision, $isApproved ? null : $data['reason']);

        $name = $refund->quotation->inquiry->client->full_name;
        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            ! $isApproved => "The refund for {$name} is declined, and the work continues.",
            (float) $refund->amount > 0 => "The refund for {$name} is approved, and Accounting pays it.",
            default => "{$refund->quotation->inquiry->reference} is cancelled, with nothing to pay back.",
        }]);

        return to_route($request->user()->isAdministrator() ? 'admin.approvals' : 'owner.approvals');
    }
}
