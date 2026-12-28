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
 * with photos, and the order is Completed when every project is and nothing
 * on it is still being settled.
 */
class ProgressService
{
    /** What it reads. */
    public const array LOAD = [...ScheduleService::LOAD, ...MaterialReleaseService::LOAD, 'projects.photos', 'conversation'];

    /** The statuses that need a reason. */
    public const array WITH_REASON = [InquiryStatus::Delayed, InquiryStatus::OnHold];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly WorkNotifier $notifier,
        private readonly PrivateFiles $files,
        private readonly ConversationService $chats,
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

    /** Why no work can begin or move on until the client pays a raised initial payment, or null. Needs LOAD. */
    public static function unpaid(Inquiry $inquiry): ?string
    {
        return ScheduleService::locked($inquiry) === null ? PaymentService::initialLeft($inquiry) : null;
    }

    /** Why nothing can be started, finished or completed while it is on hold, or null. */
    public static function paused(Inquiry $inquiry): ?string
    {
        return $inquiry->status === InquiryStatus::OnHold ? "{$inquiry->reference} is on hold. Resume it first." : null;
    }

    /** Why it cannot be completed though its projects are finished, or null when it can. Needs LOAD. */
    public static function unsettled(Inquiry $inquiry): ?string
    {
        $deciding = JobOrderService::decidingRevision($inquiry);
        $outstanding = MaterialReleaseService::outstanding($inquiry);

        return self::paused($inquiry) ?? self::unpaid($inquiry) ?? match (true) {
            $deciding !== null => "Revision {$deciding->name()} is being decided. Complete the inquiry after that.",
            JobOrderService::needsUpdate($inquiry) => "{$inquiry->jobOrder?->number} has to be updated for {$inquiry->acceptedQuotation()?->name()} first. The Operations Coordinator does this.",
            $outstanding !== [] => implode('. ', $outstanding).'. Complete the inquiry once Supply Operations releases everything.',
            default => null,
        };
    }

    /** The status that Delayed or On hold goes back to, or null at any other status. Reads statusHistory. */
    public static function before(Inquiry $inquiry): ?InquiryStatus
    {
        return in_array($inquiry->status, self::WITH_REASON, true) ? $inquiry->statusBefore($inquiry->status) : null;
    }

    /**
     * What the Project Coordinator can move it to now. For Installation and
     * Ongoing, only when a project is installed on site. Needs LOAD.
     *
     * @return list<InquiryStatus>
     */
    public static function choices(Inquiry $inquiry): array
    {
        if (ScheduleService::locked($inquiry) !== null) {
            return [];
        }

        // Before the client approves the dates, an order can only be late.
        if ($inquiry->approvedSchedule() === null) {
            return match ($inquiry->status) {
                InquiryStatus::NotStarted => [InquiryStatus::Delayed],
                InquiryStatus::Delayed => [InquiryStatus::NotStarted],
                default => [],
            };
        }

        $installed = InstallerService::projects($inquiry)->isNotEmpty();
        $before = self::before($inquiry);
        $unpaid = self::unpaid($inquiry) !== null;

        return array_values(array_filter([
            ...($before === InquiryStatus::NotStarted ? [$before] : []),
            InquiryStatus::Production,
            InquiryStatus::ForDelivery,
            ...($installed ? [InquiryStatus::ForInstallation, InquiryStatus::Ongoing] : []),
            InquiryStatus::Delayed,
            InquiryStatus::OnHold,
        ], fn (InquiryStatus $status): bool => $status !== $inquiry->status
            && (! $unpaid || $status === $before || in_array($status, self::WITH_REASON, true))));
    }

    public function setStatus(Inquiry $inquiry, User $by, InquiryStatus $status, ?string $reason): void
    {
        DB::transaction(function () use ($inquiry, $by, $status, $reason): void {
            $inquiry = $this->lock($inquiry);
            $reason = trim((string) $reason) ?: null;

            if (! in_array($status, self::choices($inquiry), true)) {
                throw new ActionBlocked(self::locked($inquiry) ?? self::unpaid($inquiry) ?? "{$inquiry->reference} cannot move to {$status->label()} now.");
            }

            if ($reason === null && in_array($status, self::WITH_REASON, true)) {
                throw ValidationException::withMessages(['reason' => $status === InquiryStatus::Delayed ? 'Say why a target date will be missed.' : 'Say why the work pauses.']);
            }

            $this->inquiries->changeStatus($inquiry, $status, $by, $reason);
            $this->chats->join($inquiry->conversation, $by, 'Project');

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
            $blocked = self::paused($inquiry) ?? self::unpaid($inquiry);

            if ($blocked !== null) {
                throw new ActionBlocked($blocked);
            }

            if ($project->started_at !== null) {
                throw new ActionBlocked("{$project->name} has already started.");
            }

            $project->update(['started_at' => now()]);
            $this->audit->record($by, 'project.started', $inquiry, ['project' => [null, $project->name]]);
            $this->chats->join($inquiry->conversation, $by, 'Project');
        });
    }

    /** The project was started by mistake. */
    public function undoStart(Inquiry $inquiry, InquiryProject $project, User $by, string $reason): void
    {
        DB::transaction(function () use ($inquiry, $project, $by, $reason): void {
            [$inquiry, $project] = $this->project($inquiry, $project);

            if ($project->started_at === null || $project->finished_at !== null) {
                throw new ActionBlocked($project->started_at === null ? "{$project->name} has not started." : "{$project->name} is finished. Undo that first.");
            }

            $project->update(['started_at' => null]);
            $this->audit->record($by, 'project.start_undone', $inquiry, ['project' => [null, $project->name]], $reason);
            $this->chats->join($inquiry->conversation, $by, 'Project');
        });
    }

    /**
     * A project is done, with photos of the finished work. Those kept from
     * a finish that was undone count too.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function finish(Inquiry $inquiry, InquiryProject $project, User $by, array $photos): void
    {
        DB::transaction(function () use ($inquiry, $project, $by, $photos): void {
            [$inquiry, $project] = $this->project($inquiry, $project);
            // Finishing one that never started would skip the block on starting.
            $blocked = self::paused($inquiry) ?? ($project->started_at === null ? self::unpaid($inquiry) : null);

            if ($blocked !== null) {
                throw new ActionBlocked($blocked);
            }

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
            $this->chats->join($inquiry->conversation, $by, 'Project');
        });
    }

    /** The project was finished by mistake, so it is in progress again. Its photos stay on it. */
    public function undoFinish(Inquiry $inquiry, InquiryProject $project, User $by, string $reason): void
    {
        DB::transaction(function () use ($inquiry, $project, $by, $reason): void {
            [$inquiry, $project] = $this->project($inquiry, $project);

            if ($project->finished_at === null) {
                throw new ActionBlocked("{$project->name} is not finished.");
            }

            $project->update(['finished_at' => null]);
            $this->audit->record($by, 'project.finish_undone', $inquiry, ['project' => [null, $project->name]], $reason);
            $this->chats->join($inquiry->conversation, $by, 'Project');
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

            $unsettled = self::unsettled($inquiry);

            if ($unsettled !== null) {
                throw new ActionBlocked($unsettled);
            }

            $this->inquiries->changeStatus($inquiry, InquiryStatus::Completed, $by);
            $this->chats->join($inquiry->conversation, $by, 'Project');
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
