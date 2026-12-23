<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\JobOrderService;
use App\Services\OrderVerificationService;
use App\Services\PrivateFiles;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The Operations Coordinator's demo data, on top of the Records demo: job
 * orders for the orders already past that step, a checked order waiting for
 * one, a draft, and a job order that a revision changed. Never run in
 * production.
 */
class OperationsDemoSeeder extends RecordsDemoSeeder
{
    protected User $dennis;

    public function run(): void
    {
        parent::run();
        $this->dennis = User::query()->where('email', 'operations@example.com')->firstOrFail();

        $this->issueThoseMovedOn();

        if ($this->isNew('Ramon Villa')) {
            $this->waiting();
        }

        DB::table('notifications')->whereNull('read_at')->where('created_at', '<', now()->subDays(2))->update(['read_at' => now()]);
    }

    /** The demo moved some checked orders past the job order, so each gets one, out an hour after its check. */
    private function issueThoseMovedOn(): void
    {
        $inquiries = Inquiry::query()
            ->whereNotIn('status', [InquiryStatus::ForJobOrder, InquiryStatus::Cancelled, InquiryStatus::ForRefund])
            ->whereHas('orderVerification')
            ->whereDoesntHave('jobOrder')
            ->with(['orderVerification', 'statusHistory', ...JobOrderService::LOAD])
            ->get();

        foreach ($inquiries as $inquiry) {
            $checked = $inquiry->orderVerification->verified_at;

            // Every checked order passed through For job order.
            if (! $inquiry->statusHistory->contains('status', InquiryStatus::ForJobOrder)) {
                $inquiry->statusHistory()->create(['status' => InquiryStatus::ForJobOrder, 'changed_by' => $this->tess->id, 'changed_at' => $checked]);
            }

            $this->issued($inquiry, $checked->copy()->addHour());
        }
    }

    /** Made and submitted at that time, as the Operations Coordinator would. */
    private function issued(Inquiry $inquiry, mixed $at): JobOrder
    {
        Date::setTestNow($at);

        try {
            $id = (int) DB::scalar("select nextval(pg_get_serial_sequence('job_orders', 'id'))");
            $number = JobOrder::numberFor($id);
            $file = app(PrivateFiles::class)->store($this->paper("Job order {$number}", (string) $inquiry->acceptedQuotation()?->total), 'job-orders', $this->dennis);
            $jobOrder = new JobOrder(['inquiry_id' => $inquiry->id, 'number' => $number, 'file_id' => $file->id, 'created_by' => $this->dennis->id, 'issued_at' => now()]);
            $jobOrder->id = $id;
            $jobOrder->save();
            $jobOrder->items()->createMany(JobOrderService::lines($inquiry)->map(fn (QuotationItem $line): array => [
                'quotation_item_id' => $line->id,
                'inquiry_item_id' => $line->inquiry_item_id,
                'quantity' => $line->quantity,
                'cutting_notes' => $line->is_preorder ? 'Cut once the preorder arrives. Check the slab for cracks first.' : null,
            ])->all());

            $audit = app(AuditLogger::class);
            $audit->record($this->dennis, 'job_order.created', $inquiry, ['number' => [null, $number]]);
            $audit->record($this->dennis, 'file.added', $inquiry, ['file' => [null, "Job order {$number}: {$file->original_name}"]]);
            $audit->record($this->dennis, 'job_order.issued', $inquiry, ['number' => [null, $number]]);

            return $jobOrder;
        } finally {
            Date::setTestNow();
        }
    }

    /** Checked orders that wait for a job order, a draft, and one a revision changed. */
    private function waiting(): void
    {
        $lines = [[0, 'Arabescato White', '20 mm, Polished', 'sqm', 14.4, 9800], [1, 'Golden Black Marquina', '20 mm, Polished', 'sqm', 4.8, 14500, 18]];
        $fees = ['delivery' => 6500, 'installation' => 42000];

        // Checked yesterday, with the building's rule for deliveries.
        $ramon = $this->checked('Ramon Villa', '09175550601', ['Lobby wall', 'Elevator frames'], $lines, $fees, 1, 'Building admin allows deliveries from 9 PM to 5 AM only. Ask for the gate pass two days before.');

        // A draft with its first notes and no file yet.
        $grace = $this->checked('Grace Tan', '09185550602', ['Kitchen counter'], [[0, 'Calacatta Gold', '30 mm, Honed', 'sqm', 3.2, 21500]], ['delivery' => 3500, 'installation' => 14000], 2, null);
        $this->on(1, '14:10', fn () => app(JobOrderService::class)->save($grace, $this->dennis, [
            JobOrderService::lines($grace->load(JobOrderService::LOAD))->firstOrFail()->id => 'Two cut-outs for the undermount sink and the cooktop. Measure on site before cutting.',
        ], null, false));

        // Out a week ago, then the client approved more stone.
        $leo = $this->checked('Leo Santos', '09195550603', ['Bathroom walls'], [[0, 'Glacier White', '20 mm, Polished', 'sqm', 18, 7800]], ['delivery' => 4500, 'installation' => 36000], 9, null);
        $this->on(8, '11:00', fn () => app(JobOrderService::class)->save($leo, $this->dennis, [], $this->paper('Job order for Leo Santos', '0'), true));
        $revision = $this->on(3, '10:30', function () use ($leo) {
            $quotation = $this->quotations->open($leo->refresh(), $this->paolo, 'The shower wall goes up to the ceiling, so it needs more stone.');
            $this->quotations->save($quotation, $this->paolo, $this->pricing($quotation, [[0, 'Glacier White', '20 mm, Polished', 'sqm', 21.6, 7800]], ['delivery' => 4500, 'installation' => 40000]));
            $this->quotations->submit($quotation, $this->paolo);

            return $quotation->refresh();
        });
        $this->decide($revision, QuotationDecision::Approved, 2);
        $this->on(1, '17:45', fn () => $this->quotations->respond($revision->refresh(), $leo->client->user ?? $this->paolo, QuotationResponseDecision::Approved));
    }

    /**
     * A client who approved, paid the initial payment and had the order checked that day.
     *
     * @param  list<string>  $projects
     * @param  list<array{0: int, 1: string, 2: string|null, 3: string, 4: int|float, 5: int, 6?: int}>  $lines
     * @param  array<string, mixed>  $fees
     */
    protected function checked(string $name, string $phone, array $projects, array $lines, array $fees, int $daysAgo, ?string $note): Inquiry
    {
        $inquiry = $this->qualified($name, $phone, $projects, $daysAgo + 8);
        $this->accepted($inquiry, $daysAgo + 6, $lines, $fees);
        $this->pay($inquiry, $daysAgo + 2, PaymentMethod::BankTransfer);
        $this->on($daysAgo, '10:15', fn () => app(OrderVerificationService::class)->approve($inquiry->refresh(), $this->tess, $note));

        return $inquiry->refresh();
    }
}
