<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\QuotationDecision;
use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\RecordedAnswers;
use App\Services\SiteVisitService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The Records Coordinator's demo data, on top of the Accounting demo: orders
 * already checked, paid orders waiting for their check, and clients with no
 * account whose answers wait to be recorded. Never run in production.
 */
class RecordsDemoSeeder extends AccountingDemoSeeder
{
    private const array STONE = [0, 'Imperial Gold', '20 mm', 'sqm'];

    protected User $tess;

    public function run(): void
    {
        parent::run();
        $this->tess = User::query()->where('email', 'records@example.com')->firstOrFail();

        $this->checkThoseMovedOn();

        if ($this->isNew('Nora Castro')) {
            $this->withoutAccount();
        }

        DB::table('notifications')->whereNull('read_at')->where('created_at', '<', now()->subDays(2))->update(['read_at' => now()]);
    }

    /** The demo moved some paid orders past their check, so the check is added the day they moved on. */
    private function checkThoseMovedOn(): void
    {
        $inquiries = Inquiry::query()
            ->whereNotIn('status', [...InquiryStatus::paidAndWaiting(), InquiryStatus::Cancelled, InquiryStatus::ForRefund])
            ->whereHas('statusHistory', fn ($row) => $row->whereIn('status', InquiryStatus::paidAndWaiting()))
            ->whereDoesntHave('orderVerification')
            ->with('statusHistory')
            ->get();

        foreach ($inquiries as $inquiry) {
            $paid = $inquiry->statusHistory->last(fn (InquiryStatusHistory $row): bool => in_array($row->status, InquiryStatus::paidAndWaiting(), true));
            $after = $inquiry->statusHistory->first(fn (InquiryStatusHistory $row): bool => $row->id > $paid->id);
            $at = ($after->changed_at ?? now())->copy()->subHours(2)->max($paid->changed_at);

            Date::setTestNow($at);

            try {
                $note = $inquiry->id % 2 === 0 ? 'Deliveries only from 9 PM to 5 AM. Ask the building admin for a gate pass two days before.' : null;
                $inquiry->orderVerification()->create(['verified_by' => $this->tess->id, 'verified_at' => $at, 'note' => $note]);
                app(AuditLogger::class)->record($this->tess, 'order.verified', $inquiry, ['note' => [null, $note]]);
            } finally {
                Date::setTestNow();
            }
        }
    }

    /** Clients with no account: a quotation and a site visit waiting to be recorded, and one recorded before. */
    private function withoutAccount(): void
    {
        $nora = $this->qualified('Nora Castro', '09175550501', ['Bathroom floor', 'Vanity top'], 12, account: false, sales: $this->kim);
        $quotation = $this->quote($nora, 6, [[...self::STONE, 9.5, 7800], [1, 'Glacier White', '20 mm', 'sqm', 1.2, 18500]], ['delivery' => 4500, 'installation' => 33000]);
        $this->decide($quotation, QuotationDecision::Approved, 5);

        $fe = $this->qualified('Fe Ramos', '09185550502', ['Kitchen island'], 20, account: false);
        $paid = $this->quote($fe, 14, [[...self::STONE, 3.6, 24800]], ['delivery' => 3500, 'installation' => 12000]);
        $this->decide($paid, QuotationDecision::Approved, 13);
        // Fe signed it the day before Tess recorded it.
        $signed = $this->time(10, '16:40');
        $this->on(9, '13:15', fn () => app(RecordedAnswers::class)->record($paid->refresh(), $this->tess, $signed, $this->paper('Quotation R1 signed by Fe Ramos', $paid->total)));

        $celine = $this->qualified('Celine Ang', '09195550503', ['Stair treads'], 4, account: false);
        $this->on(2, '10:20', fn () => app(SiteVisitService::class)->book($celine->refresh(), $this->paolo, $this->time(-3, '09:00'), 120));
    }
}
