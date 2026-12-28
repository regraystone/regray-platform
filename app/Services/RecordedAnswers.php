<?php

namespace App\Services;

use App\Enums\QuotationResponseDecision;
use App\Enums\ScheduleDecision;
use App\Enums\SiteVisitDecision;
use App\Models\Quotation;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * A yes that a client gave by phone, on paper or by email,
 * recorded by the Records Coordinator with proof. It counts as the client's
 * own answer, and the log shows who recorded it.
 */
class RecordedAnswers
{
    public function __construct(
        private readonly PrivateFiles $files,
        private readonly AuditLogger $audit,
        private readonly QuotationService $quotations,
        private readonly SiteVisitService $siteVisits,
        private readonly ScheduleService $schedules,
    ) {}

    public function record(Quotation|SiteVisit|Schedule $subject, User $by, CarbonInterface $at, UploadedFile $proof): void
    {
        // Before the transaction, which would take back the notice to Sales when it stops.
        if ($subject instanceof Quotation) {
            $this->quotations->checkStock($subject);
        }

        DB::transaction(function () use ($subject, $by, $at, $proof): void {
            $file = $this->files->store($proof, 'answers', $by);

            if ($subject instanceof Quotation) {
                $this->quotations->respond($subject, $by, QuotationResponseDecision::Approved, proof: $file, at: $at);
            } elseif ($subject instanceof Schedule) {
                $this->schedules->respond($subject, $by, ScheduleDecision::Approved, proof: $file, at: $at);
            } else {
                $this->siteVisits->respond($subject, $by, SiteVisitDecision::Confirmed, proof: $file, at: $at);
            }

            $this->audit->record($by, 'file.added', $subject, ['file' => [null, $file->original_name]]);
        });
    }
}
