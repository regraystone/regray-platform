<?php

namespace App\Policies;

use App\Enums\QuotationState;
use App\Models\File;
use App\Models\InquiryProject;
use App\Models\Message;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** A private file opens for whoever can open what it belongs to. */
class FilePolicy
{
    public function view(User $user, File $file): bool
    {
        $has = fn (Builder $query) => $query->whereKey($file->id);

        $project = InquiryProject::query()->whereHas('files', $has)->with('inquiry.lead')->first();

        if ($project !== null) {
            return $user->can('view', $project->inquiry);
        }

        $quotation = Quotation::query()
            ->where(fn (Builder $query) => $query->whereHas('drawings', $has)->orWhereHas('letters', $has))
            ->with(['inquiry.lead', 'inquiry.staff.user', 'approval'])
            ->first();

        if ($quotation !== null) {
            // The owner's backup reads the letter and drawings of what waits for them.
            return $user->can('view', $quotation->inquiry)
                || ($quotation->state() === QuotationState::Waiting && $user->can('decide', $quotation));
        }

        $message = Message::query()->whereHas('files', $has)->with('conversation')->first();

        return $message !== null && $user->can('view', $message->conversation);
    }
}
