<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the Installation Coordinator works on: orders whose job order is out and that wait for their installers. */
class InstallationWork
{
    /** When its job order went out. */
    public const string ISSUED_AT = '(select j.issued_at from job_orders j where j.inquiry_id = inquiries.id)';

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * Orders at Assigning installers, the longest waiting first.
     *
     * @return Builder<Inquiry>
     */
    public function toAssign(): Builder
    {
        return Inquiry::query()
            ->where('status', InquiryStatus::AssigningInstallers)
            ->orderByRaw(self::ISSUED_AT.' asc nulls last')
            ->orderBy('id');
    }

    /** @return array{assignments: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'assignments' => $this->toAssign()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
