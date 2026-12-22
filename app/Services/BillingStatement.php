<?php

namespace App\Services;

use App\Models\File;
use App\Models\Inquiry;
use App\Models\PaymentRequest;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;

/** The billing statement that goes with a payment request, as a PDF. */
class BillingStatement
{
    public function __construct(private readonly PdfRenderer $pdf) {}

    public function store(PaymentRequest $request, Inquiry $inquiry, PaymentLedger $ledger): File
    {
        $inquiry->loadMissing(['client', 'projects', 'address.barangay.city.province']);

        $bytes = $this->pdf->render('pdf.billing-statement', [
            'inquiry' => $inquiry,
            'request' => $request,
            'quotation' => $ledger->quotation,
            'ledger' => $ledger,
            'amount' => Money::centavos($request->amount),
            'location' => $inquiry->address?->line() ?? 'For pickup at the Regray showroom',
            'date' => LocalTime::now()->format('F j, Y'),
            'due' => $request->dueOn()?->format('F j, Y'),
        ]);

        return $this->pdf->store($bytes, 'payments', "{$inquiry->reference} Billing statement, ".strtolower($request->type->label()).'.pdf');
    }
}
