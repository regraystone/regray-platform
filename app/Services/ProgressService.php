<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Project Coordinator moves an order from Production to Completed once
 * the client approves its schedule. Delayed and On hold need a reason, and
 * the order goes back to where it was after them. Each project is finished
 * with photos, and the order is Completed when every project is.
 */
class ProgressService
{
    /** What it reads. */
    public const array LOAD = [...ScheduleService::LOAD, 'projects.photos'];

    /** The statuses that need a reason. */
    public const array WITH_REASON = [InquiryStatus::Delayed, InquiryStatus::OnHold];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly WorkNotifier $notifier,
        private readonly PrivateFiles $files,
    ) {}

    /** Why its progress cannot change now, or null when it can. Needs LOAD. */
    public static function locked(Inquiry $inquiry): ?string
    {
        return match (true) {
            ScheduleService::locked($inquiry) !== null => ScheduleService::locked($inquiry),
            $inquiry->approvedSchedule() === null => 'Work starts once the client approves the schedule.',
            default => null,
        };
    }

    /**
     * What the Project Coordinator can move it to now. For Installation and
     * Ongoing, only when a project is installed on site. Needs LOAD.
     *
     * @return list<InquiryStatus>
     */
    public static function choices(Inquiry $inquiry): array
    {
        if (self::locked($inquiry) !== null) {
            return [];
        }

        $installed = InstallerService::projects($inquiry)->isNotEmpty();

        return array_values(array_filter([
            InquiryStatus::Production,
            InquiryStatus::ForDelivery,
            ...($installed ? [InquiryStatus::ForInstallation, InquiryStatus::Ongoing] : []),
            InquiryStatus::Delayed,
            InquiryStatus::OnHold,
        ], fn (InquiryStatus $status): bool => $status !== $inquiry->status));
    }

    public function setStatus(Inquiry $inquiry, User $by, InquiryStatus $status, ?string $reason): void
    {
        DB::transaction(function () use ($inquiry, $by, $status, $reason): void {
            $inquiry = $this->lock($inquiry);
            $reason = trim((string) $reason) ?: null;

            if (! in_array($status, self::choices($inquiry), true)) {
                throw new ActionBlocked(self::locked($inquiry) ?? "{$inquiry->reference} cannot move to {$status->label()} now.");
            }

            if ($reason === null && in_array($status, self::WITH_REASON, true)) {
                throw ValidationException::withMessages(['reason' => $status === InquiryStatus::Delayed ? 'Say why a target date will be missed.' : 'Say why the work pauses.']);
            }

            $this->inquiries->changeStatus($inquiry, $status, $by, $reason);

            if ($status === InquiryStatus::Delayed) {
                $this->notifier->inquiryDelayed($inquiry, $by, (string) $reason);
            }
        });
    }

    /** The work on a project began. */
    public function start(Inquiry $inquiry, InquiryProject $project, User $by): void
    {
        DB::transaction(function () use ($inquiry, $project, $by): void {
            [$inquiry, $project] = $this->project($inquiry, $project);

            if ($project->started_at !== null) {
                throw new ActionBlocked("{$project->name} has already started.");
            }

            $project->update(['started_at' => now()]);
            $this->audit->record($by, 'project.started', $inquiry, ['project' => [null, $project->name]]);
        });
    }

    /**
     * A project is done, with photos of the finished work.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function finish(Inquiry $inquiry, InquiryProject $project, User $by, array $photos): void
    {
        DB::transaction(function () use ($inquiry, $project, $by, $photos): void {
            [$inquiry, $project] = $this->project($inquiry, $project);

            if ($project->finished_at !== null) {
                throw new ActionBlocked("{$project->name} is already finished.");
            }

            if ($photos === [] && $project->photos->isEmpty()) {
                throw ValidationException::withMessages(['photos' => 'Add at least one photo of the finished work.']);
            }

            foreach ($photos as $upload) {
                $file = $this->files->store($upload, 'finished', $by);
                $project->photos()->attach($file, ['type' => InquiryProject::FINISHED_PHOTO]);
                $this->audit->record($by, 'file.added', $inquiry, ['file' => [null, $file->original_name]]);
            }

            $project->update(['started_at' => $project->started_at ?? now(), 'finished_at' => now()]);
            $this->audit->record($by, 'project.finished', $inquiry, [
                'project' => [null, $project->name],
                'photos' => [null, (string) $project->photos()->count()],
            ]);
        });
    }

    /** Every project is finished, so the order is Completed. Accounting then asks for any balance. */
    public function complete(Inquiry $inquiry, User $by): void
    {
        DB::transaction(function () use ($inquiry, $by): void {
            $inquiry = $this->lock($inquiry);
            $locked = self::locked($inquiry);

            if ($locked !== null) {
                throw new ActionBlocked($locked);
            }

            $left = $inquiry->projects->whereNull('finished_at');

            if ($left->isNotEmpty()) {
                throw new ActionBlocked("Finish {$left->pluck('name')->join(', ', ' and ')} first.");
            }

            $this->inquiries->changeStatus($inquiry, InquiryStatus::Completed, $by);
        });
    }

    private function lock(Inquiry $inquiry): Inquiry
    {
        return Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($inquiry->id);
    }

    /** @return array{0: Inquiry, 1: InquiryProject} */
    private function project(Inquiry $inquiry, InquiryProject $project): array
    {
        $inquiry = $this->lock($inquiry);
        $locked = self::locked($inquiry);

        if ($locked !== null) {
            throw new ActionBlocked($locked);
        }

        $project = $inquiry->projects->firstWhere('id', $project->id) ?? abort(404);

        return [$inquiry, $project];
    }
}
