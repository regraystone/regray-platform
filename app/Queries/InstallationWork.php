<?php

namespace App\Queries;

use App\Enums\Fulfillment;
use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the Installation Coordinator works on: orders whose job order is out and that wait for their installers. */
class InstallationWork
{
    /** When its job order went out. */
    public const string ISSUED_AT = '(select j.issued_at from job_orders j where j.inquiry_id = inquiries.id)';

    /** When what the installer checked last changed. */
    private const string CHANGED_AT = "(select max(l.created_at) from audit_logs l where l.subject_type = ? and l.subject_id = inquiries.id and l.event in ('job_order.updated', 'installer.reassigned', 'installer.unchecked'))";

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

    /**
     * Orders whose list is with Supply Operations and whose installer has to
     * check a project again. See InstallerService::needsCheck. Carries changed_at.
     *
     * @return Builder<Inquiry>
     */
    public function toCheckAgain(): Builder
    {
        return Inquiry::query()
            ->select('inquiries.*')
            ->selectRaw(self::CHANGED_AT.' as changed_at', [(new Inquiry)->getMorphClass()])
            ->withCasts(['changed_at' => 'datetime'])
            ->whereNotIn('status', [InquiryStatus::AssigningInstallers, InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund])
            ->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::AssigningInstallers))
            ->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::PreparingMaterials))
            ->whereHas('installerAssignments', fn (Builder $row) => $row->whereNull('removed_at'))
            ->whereHas('projects', fn (Builder $project) => $project->whereNull('checked_assignment_id')
                ->whereHas('service', fn (Builder $service) => $service->where('fulfillment', Fulfillment::Installed)))
            ->orderByRaw('changed_at asc nulls last')
            ->orderBy('id');
    }

    /**
     * Orders whose installer the Project Coordinator asked to reassign.
     *
     * @return Builder<Inquiry>
     */
    public function toReassign(): Builder
    {
        return Inquiry::query()
            ->whereIn('status', InquiryStatus::open())
            ->where('status', '!=', InquiryStatus::ForRefund)
            ->whereHas('installerAssignments', fn (Builder $one) => $one->whereNull('removed_at')
                ->whereHas('changeRequests', fn (Builder $request) => $request->whereNull('resolved_at')))
            ->orderBy('id');
    }

    /** @return array{assignments: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            // One can wait for both a new installer and a check.
            'assignments' => $this->toReassign()->pluck('id')->concat($this->toCheckAgain()->pluck('id'))->concat($this->toAssign()->pluck('id'))->unique()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
