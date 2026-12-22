<?php

namespace Database\Seeders;

use App\Enums\CheckoutStatus;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\QuotationDecision;
use App\Enums\RefundDecision;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\PdfRenderer;
use App\Services\RefundService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Payments and refunds for Carla Mendoza (accounting@example.com), on top of
 * the Sales demo data. Only for a local computer, where `--seed` adds it.
 */
class AccountingDemoSeeder extends SalesDemoSeeder
{
    private const array STONE = [0, 'Imperial Gold', '20 mm', 'sqm'];

    private User $carla;

    public function run(): void
    {
        parent::run();
        $this->carla = User::query()->where('email', 'accounting@example.com')->firstOrFail();

        $this->payTheStarted();

        if ($this->isNew('Luis Ferrer')) {
            $this->unpaid();
            $this->refunds();
        }

        DB::table('notifications')->whereNull('read_at')->where('created_at', '<', now()->subDays(2))->update(['read_at' => now()]);
    }

    /** What the inquiries of the Sales demo data, past their payment, were paid. */
    private function payTheStarted(): void
    {
        foreach ([
            ['Marco Reyes', 21, PaymentMethod::BankTransfer, null],
            ['Victor Chua', 28, PaymentMethod::Check, null],
            ['Joy Mendoza', 31, PaymentMethod::Cash, null],
            ['Paula Santos', 33, PaymentMethod::GCash, null],
            // Completed: one is fully paid, and the balance of the other is late.
            ['Leo Bautista', 64, PaymentMethod::BankTransfer, 40],
            ['Rina Flores', 79, PaymentMethod::BankTransfer, 19],
        ] as [$name, $paid, $method, $balance]) {
            $inquiry = Inquiry::query()->accepted()
                ->whereHas('client', fn ($client) => $client->where('full_name', $name))
                ->whereDoesntHave('paymentRequests')
                ->first();

            if ($inquiry === null) {
                continue;
            }

            // They were moved on without a payment, so back to the day before it.
            $status = $inquiry->status;
            $inquiry->statusHistory()->whereIn('status', [InquiryStatus::PartiallyPaid, $status])->delete();
            $inquiry->update(['status' => InquiryStatus::AwaitingPayment]);
            $this->pay($inquiry, $paid, $method);

            if ($status !== InquiryStatus::PartiallyPaid) {
                $this->on($paid - 2, '11:00', fn () => $this->inquiries->changeStatus($inquiry->refresh(), $status, null));
            }

            if ($balance !== null) {
                $this->ask($inquiry, $balance);
            }

            if ($name === 'Leo Bautista') {
                $this->pay($inquiry, 36, PaymentMethod::Check);
            }
        }
    }

    /** Clients who have to pay: a check that clears, a balance to ask for, and one who has not paid yet. */
    private function unpaid(): void
    {
        $luis = $this->qualified('Luis Ferrer', '09175550401', ['Bar top'], 16);
        $this->accepted($luis, 9, [[...self::STONE, 6.4, 24800]], ['delivery' => 5500]);
        $this->ask($luis, 6);
        $this->on(3, '14:20', fn (): Payment => $this->record($luis, PaymentMethod::Check, isCleared: false));

        $alma = $this->qualified('Alma Roque', '09185550402', ['Shower walls'], 13);
        $this->accepted($alma, 8, [[...self::STONE, 7.5, 19800]], ['delivery' => 5500, 'installation' => 16000]);
        $this->ask($alma, 5);

        $ben = $this->qualified('Ben Co', '09195550403', ['Lobby floor', 'Reception wall'], 60);
        $this->accepted($ben, 54, [[...self::STONE, 32, 14200], [1, 'Glacier White', '12 mm', 'sqm', 9, 12600]], ['delivery' => 9500, 'installation' => 64000]);
        $this->pay($ben, 50, PaymentMethod::BankTransfer);
        $this->on(1, '15:10', fn () => $this->inquiries->changeStatus($ben->refresh(), InquiryStatus::Completed, null));
    }

    /** One for the owner to decide, one to pay, one that waits for the client, and one that is done. */
    private function refunds(): void
    {
        $rosa = $this->qualified('Rosa Valdez', '09205550404', ['Powder room vanity'], 24);
        $this->accepted($rosa, 18, [[...self::STONE, 3.2, 21500]], ['delivery' => 5500]);
        $this->pay($rosa, 14, PaymentMethod::Cash);
        $this->refund($rosa, 1, 0.7, 'We are moving abroad, so the renovation stops. Only the drawings were made.');

        $oscar = $this->qualified('Oscar Lim', '09175550405', ['Foyer floor', 'Console table'], 34, sales: $this->kim);
        $this->accepted($oscar, 28, [[...self::STONE, 5.8, 21500], [1, 'Glacier White', '20 mm', 'sqm', 1.4, 14900]], ['delivery' => 5500]);
        $this->pay($oscar, 24, PaymentMethod::BankTransfer);
        $this->on(20, '10:00', fn () => $this->inquiries->changeStatus($oscar->refresh(), InquiryStatus::Production, null));
        $this->approveRefund($this->refund($oscar, 2, 0.55, 'We sold the house, so we cannot continue with the foyer and the console table. One slab is already cut.'), 1);

        $carmen = $this->qualified('Carmen Uy', '09185550406', ['Kitchen counter', 'Backsplash'], 26);
        $this->accepted($carmen, 20, [[...self::STONE, 4.2, 24800], [1, 'Imperial Gold', '12 mm', 'sqm', 3.1, 19800]], ['delivery' => 5500]);
        $this->pay($carmen, 16, PaymentMethod::BankTransfer, full: true);
        $lower = $this->on(4, '10:30', function () use ($carmen) {
            $quotation = $this->quotations->open($carmen->refresh(), $this->paolo, 'The client removed the backsplash.');
            $this->quotations->save($quotation, $this->paolo, $this->pricing($quotation, [[...self::STONE, 4.2, 24800]], ['delivery' => 5500]));
            $this->quotations->submit($quotation, $this->paolo);

            return $quotation->refresh();
        });
        $this->on(3, '09:40', fn () => $this->quotations->decide($lower, $this->owner, QuotationDecision::Approved));

        $ivy = $this->qualified('Ivy Chan', '09195550407', ['Side tables'], 40);
        $this->accepted($ivy, 34, [[...self::STONE, 2.4, 19800]], []);
        $this->pay($ivy, 30, PaymentMethod::Check);
        $refund = $this->refund($ivy, 14, 1, 'The client chose furniture without stone.');
        $this->approveRefund($refund, 13);
        $this->on(12, '11:30', fn () => app(RefundService::class)->recordPaid($refund->refresh(), $this->carla, [
            'method' => PaymentMethod::BankTransfer,
            'reference_number' => 'TRF-73310',
            'paid_on' => LocalTime::now()->format('Y-m-d'),
            'proof' => $this->paper('Proof of transfer', $refund->amount),
        ]));
    }

    private function ask(Inquiry $inquiry, int $daysAgo): void
    {
        $this->on($daysAgo, '09:15', fn () => app(PaymentService::class)->request($inquiry->refresh(), $this->carla));
    }

    /** Asks for what is due, and gets it the same day. */
    protected function pay(Inquiry $inquiry, int $daysAgo, PaymentMethod $method, bool $full = false): void
    {
        if (PaymentLedger::of($inquiry->refresh())->request === null) {
            $this->ask($inquiry, $daysAgo);
        }

        $this->on($daysAgo, '15:30', fn () => $method->isOnline()
            ? $this->payOnline($inquiry, $method)
            : $this->record($inquiry, $method, $full));
    }

    private function record(Inquiry $inquiry, PaymentMethod $method, bool $full = false, bool $isCleared = true): Payment
    {
        $ledger = PaymentLedger::of($inquiry->refresh());
        $request = $ledger->request ?? throw new LogicException('Nothing was asked for.');
        $amount = $full ? $ledger->balance() : $ledger->payable()[0];
        $today = LocalTime::now()->format('Y-m-d');

        return app(PaymentService::class)->record($request, $this->carla, [
            'method' => $method,
            'amount' => $amount,
            'reference_number' => match ($method) {
                PaymentMethod::Check => '004'.(8200 + $inquiry->id),
                PaymentMethod::Cash => 'OR-'.(1200 + $inquiry->id),
                default => 'TRF-'.(60100 + $inquiry->id * 7),
            },
            'received_on' => $today,
            'cleared_on' => $method === PaymentMethod::Check && $isCleared ? $today : null,
            'receipt' => $method === PaymentMethod::Check && ! $isCleared ? null : $this->paper('Official receipt', Money::decimal($amount)),
            'invoice' => $method === PaymentMethod::BankTransfer ? $this->paper('BIR invoice', Money::decimal($amount)) : null,
        ]);
    }

    /** As if PayMongo had confirmed it. */
    private function payOnline(Inquiry $inquiry, PaymentMethod $method): void
    {
        $payments = app(PaymentService::class);
        $inquiry = $payments->locked($inquiry);
        $before = PaymentLedger::of($inquiry);
        $payment = Payment::create([
            'payment_request_id' => $before->request?->id,
            'method' => $method,
            'amount' => Money::decimal($before->payable()[0]),
            'reference_number' => "pay_demo{$inquiry->id}",
            'received_at' => now(),
            'confirmed_at' => now(),
        ]);
        $payment->checkout()->create(['checkout_session_id' => "cs_demo{$inquiry->id}", 'status' => CheckoutStatus::Paid, 'expires_at' => now()]);
        $payments->confirmed($payment, $inquiry, $before, null);
    }

    /** Sales asks to give back a share of what the client paid. */
    private function refund(Inquiry $inquiry, int $daysAgo, float $share, string $reason): Refund
    {
        return $this->on($daysAgo, '12:45', function () use ($inquiry, $share, $reason): Refund {
            $paid = PaymentLedger::of($inquiry->refresh())->refundable();

            return app(RefundService::class)->request($inquiry, $inquiry->assigned(Role::Sales) ?? $this->paolo, min($paid, (int) round($paid * $share, -5)), $reason);
        });
    }

    private function approveRefund(Refund $refund, int $daysAgo): void
    {
        $this->on($daysAgo, '14:50', fn () => app(RefundService::class)->decide($refund, $this->owner, RefundDecision::Approved));
    }

    /** A sample PDF to stand in for a photo or scan. */
    protected function paper(string $title, string $amount): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, app(PdfRenderer::class)->render('pdf.demo-paper', ['title' => $title, 'amount' => Money::pesos($amount)]));

        return new UploadedFile($path, "{$title}.pdf", 'application/pdf', test: true);
    }
}
