<?php

namespace App\Policies;

use App\Models\File;
use App\Models\InquiryProject;
use App\Models\Message;
use App\Models\User;

/** A private file opens for whoever may see the inquiry or the chat it is in. */
class FilePolicy
{
    public function view(User $user, File $file): bool
    {
        $project = InquiryProject::query()
            ->whereHas('files', fn ($query) => $query->whereKey($file->id))
            ->with('inquiry.lead')
            ->first();

        if ($project !== null) {
            return $user->can('view', $project->inquiry);
        }

        $message = Message::query()
            ->whereHas('files', fn ($query) => $query->whereKey($file->id))
            ->with('conversation')
            ->first();

        return $message !== null && $user->can('view', $message->conversation);
    }
}
