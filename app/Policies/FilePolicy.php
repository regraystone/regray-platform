<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\QuotationState;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\JobOrder;
use App\Models\Message;
use App\Models\Quotation;
use App\Models\QuotationResponse;
use App\Models\ScheduleResponse;
use App\Models\SiteVisitResponse;
use App\Models\StockItemPhoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** A private file opens for whoever can open what it belongs to. */
class FilePolicy
{
    public function view(User $user, File $file): bool
    {
        $has = fn (Builder $query) => $query->whereKey($file->id);

        // The client's own files, and the photos of the finished work.
        $project = InquiryProject::query()->where(fn (Builder $any) => $any->whereHas('files', $has)->orWhereHas('photos', $has))->with('inquiry.lead')->first();

        if ($project !== null) {
            return $user->can('view', $project->inquiry);
        }

        $quotation = Quotation::query()
            ->whereHas('letters', $has)
            ->with(['inquiry.lead', 'inquiry.staff.user', 'approval'])
            ->first();

        if ($quotation !== null) {
            // The owner's backup reads the letter of what waits for them, and the
            // Records Coordinator that of a quotation they may record the client's answer to.
            return $user->can('view', $quotation->inquiry)
                || ($quotation->state() === QuotationState::Waiting && $user->can('decide', $quotation))
                || ($quotation->state() === QuotationState::WithClient && $user->can('recordAnswer', $quotation->inquiry));
        }

        // The proof of an answer recorded for a client with no account.
        $answer = QuotationResponse::query()->where('proof_file_id', $file->id)->with('quotation.inquiry')->first()?->quotation->inquiry
            ?? SiteVisitResponse::query()->where('proof_file_id', $file->id)->with('visit.inquiry')->first()?->visit->inquiry
            ?? ScheduleResponse::query()->where('proof_file_id', $file->id)->with('schedule.inquiry')->first()?->schedule->inquiry;

        if ($answer !== null) {
            return $user->can(Permission::ApprovalsRecord->value) || $user->can('view', $answer);
        }

        // The job order is internal: staff who can open the inquiry read it, never the client.
        $jobOrder = JobOrder::query()->where('file_id', $file->id)->with(['inquiry.lead', 'inquiry.staff.user', 'inquiry.statusHistory', 'inquiry.quotations.response'])->first();

        if ($jobOrder !== null) {
            return $user->isStaff() && $user->can('view', $jobOrder->inquiry);
        }

        $paidFor = Inquiry::query()
            ->where(fn (Builder $any) => $any
                ->whereHas('paymentRequests', fn (Builder $request) => $request->where('billing_file_id', $file->id)
                    ->orWhereHas('payments', fn (Builder $payment) => $payment->where(fn (Builder $one) => $one->where('receipt_file_id', $file->id)->orWhere('invoice_file_id', $file->id))))
                ->orWhereHas('refunds.payments', fn (Builder $payment) => $payment->where('proof_file_id', $file->id)))
            ->with(['lead', 'staff.user', 'quotations.response'])
            ->first();

        if ($paidFor !== null) {
            return $user->can('view', $paidFor);
        }

        if (StockItemPhoto::query()->where('file_id', $file->id)->exists()) {
            return $user->can(Permission::InventoryManage->value);
        }

        $message = Message::query()->whereHas('files', $has)->with('conversation')->first();

        return $message !== null && $user->can('view', $message->conversation);
    }
}
