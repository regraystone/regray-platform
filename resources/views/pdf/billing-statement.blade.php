@php
    use App\Enums\PaymentRequestType;
    use App\Support\Money;

    $isAll = $amount >= $ledger->balance();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Billing statement, {{ $inquiry->reference }}</title>
    <style>
        @page { margin: 92pt 46pt 58pt; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; line-height: 1.45; color: #171717; }
        .top { position: fixed; top: -92pt; left: -46pt; width: 612pt; height: 62pt; background: #171717; color: #fafafa; }
        .top td { padding: 18pt 46pt 0; font-size: 14pt; letter-spacing: 2pt; }
        .top .kind { text-align: right; font-size: 9pt; letter-spacing: 1pt; }
        .bottom { position: fixed; bottom: -36pt; left: 0; right: 0; font-size: 7.5pt; color: #737373; border-top: 0.5pt solid #d4d4d4; padding-top: 5pt; }
        table { width: 100%; border-collapse: collapse; }
        h1 { font-size: 17pt; margin: 0 0 14pt; }
        h2 { font-size: 11.5pt; margin: 18pt 0 8pt; padding-bottom: 4pt; border-bottom: 1pt solid #171717; }
        p { margin: 0 0 7pt; }
        .facts td { padding: 3.5pt 0; vertical-align: top; }
        .facts .label { width: 92pt; color: #737373; }
        .right { text-align: right; white-space: nowrap; }
        .quiet { color: #737373; font-size: 8pt; }
        .strong { font-weight: bold; }
        .sums td { padding: 5pt 0; border-bottom: 0.4pt solid #d4d4d4; }
        .due { margin-top: 14pt; background: #f5f5f5; }
        .due td { padding: 12pt 14pt; font-size: 12pt; font-weight: bold; }
        ul { margin: 0; padding-left: 14pt; }
        li { margin-bottom: 4pt; }
    </style>
</head>
<body>
    <table class="top"><tr><td>REGRAY STONE</td><td class="kind">BILLING STATEMENT</td></tr></table>
    <div class="bottom">{{ $inquiry->reference }}. This is a request for payment, not an official receipt or invoice.</div>

    <h1>{{ $request->type->label() }}</h1>
    <table class="facts">
        <tr><td class="label">To</td><td class="strong">{{ $inquiry->client->full_name }}@if ($inquiry->client->company)<br>{{ $inquiry->client->company }}@endif</td></tr>
        <tr><td class="label">Reference</td><td>{{ $inquiry->reference }}, quotation {{ $quotation->name() }}</td></tr>
        <tr><td class="label">For</td><td>{{ $inquiry->projects->pluck('name')->implode(', ') }}</td></tr>
        <tr><td class="label">Location</td><td>{{ $location }}</td></tr>
        <tr><td class="label">Date</td><td>{{ $date }}</td></tr>
        @if ($due)<tr><td class="label">Pay by</td><td>{{ $due }}</td></tr>@endif
    </table>

    <h2>Amount</h2>
    <table class="sums">
        <tr><td>Total of the approved quotation, VAT included</td><td class="right">{{ Money::signed($ledger->total) }}</td></tr>
        <tr><td>Received so far</td><td class="right">{{ Money::signed(-$ledger->net()) }}</td></tr>
        <tr><td>Remaining</td><td class="right strong">{{ Money::signed($ledger->balance()) }}</td></tr>
    </table>
    <table class="due"><tr><td>To pay now</td><td class="right">{{ Money::signed($amount) }}</td></tr></table>

    @unless ($isAll)
        <p style="margin-top: 12pt">You can also pay the full {{ Money::signed($ledger->balance()) }} now, and no balance will be left after your project is completed.</p>
    @endunless

    <h2>How to pay</h2>
    <ul>
        <li>Online with a card, GCash, Maya or QR Ph, from your Regray account. QR Ph takes up to {{ Money::signed(\App\Enums\PaymentMethod::QR_PH_MOST) }} for each payment.</li>
        <li>In person with cash, a bank transfer or a check. A check counts once it clears.</li>
    </ul>
    @if ($request->type === PaymentRequestType::Initial)
        <p style="margin-top: 10pt">Work starts after this payment is confirmed{{ $quotation->valid_until ? ', and the quotation is valid until '.$quotation->valid_until->format('F j, Y') : '' }}.</p>
    @elseif ($request->type === PaymentRequestType::AddedInitial)
        <p style="margin-top: 10pt">Your approved quotation {{ $quotation->name() }} has a higher initial payment. Work continues to its next step after this payment is confirmed.</p>
    @endif
</body>
</html>
