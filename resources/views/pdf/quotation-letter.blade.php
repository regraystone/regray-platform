@php
    use App\Enums\PaymentStepType;
    use App\Enums\QuotationFeeType;
    use App\Support\Money;
    use App\Support\QuotationTotals;

    $number = fn (string $value): string => rtrim(rtrim($value, '0'), '.');
    $steps = $quotation->paymentSteps->values();
    $isSet = $steps->isNotEmpty() && ($steps->count() === 1 || $steps->first()->value !== null);
    $share = fn (int $amount): string => $totals->total === 0 ? '0' : $number(number_format($amount * 100 / $totals->total, 2, '.', ''));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Quotation {{ $quotation->name() }}, {{ $inquiry->reference }}</title>
    <style>
        @page { margin: 92pt 46pt 58pt; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; line-height: 1.45; color: #171717; }
        .top { position: fixed; top: -92pt; left: -46pt; width: 612pt; height: 62pt; background: #171717; color: #fafafa; }
        .top td { padding: 18pt 46pt 0; font-size: 14pt; letter-spacing: 2pt; }
        .top .kind { text-align: right; font-size: 9pt; letter-spacing: 1pt; }
        .bottom { position: fixed; bottom: -36pt; left: 0; right: 0; font-size: 7.5pt; color: #737373; border-top: 0.5pt solid #d4d4d4; padding-top: 5pt; }
        .bottom .page:after { content: counter(page); }
        table { width: 100%; border-collapse: collapse; }
        h1 { font-size: 17pt; margin: 0 0 14pt; }
        h2 { font-size: 11.5pt; margin: 16pt 0 8pt; padding-bottom: 4pt; border-bottom: 1pt solid #171717; }
        h3 { font-size: 10pt; margin: 0 0 2pt; }
        p { margin: 0 0 7pt; }
        .facts td { padding: 3.5pt 0; vertical-align: top; }
        .facts .label { width: 92pt; color: #737373; }
        .project { margin-bottom: 14pt; page-break-inside: auto; }
        .photo { width: 92pt; padding-right: 12pt; vertical-align: top; }
        .photo img { width: 92pt; }
        .prices th { text-align: left; font-size: 7.5pt; letter-spacing: 0.5pt; border-bottom: 0.7pt solid #171717; padding: 4pt 4pt 4pt 0; }
        .prices td { border-bottom: 0.4pt solid #d4d4d4; padding: 5pt 4pt 5pt 0; vertical-align: top; }
        .prices tr { page-break-inside: avoid; }
        .right, .prices th.right { text-align: right; white-space: nowrap; }
        .quiet { color: #737373; font-size: 8pt; }
        .strong { font-weight: bold; }
        .sums td { padding: 4.5pt 0; border-bottom: 0.4pt solid #d4d4d4; }
        .sums .total td { border-bottom: 0; border-top: 1pt solid #171717; font-weight: bold; font-size: 11pt; padding-top: 7pt; }
        .why { margin-top: 18pt; padding: 10pt 18pt; background: #f5f5f5; text-align: center; page-break-inside: avoid; }
        .why p { margin: 0 0 6pt; }
        ol.terms { margin: 0; padding-left: 15pt; }
        ol.terms li { margin-bottom: 4pt; }
        ol.terms ul { margin: 2pt 0 0; padding-left: 12pt; }
        ol.terms ul li { margin-bottom: 2pt; }
        .sign { margin-top: 16pt; page-break-inside: avoid; }
        .sign td { width: 50%; vertical-align: top; padding-right: 24pt; }
        .line { border-bottom: 0.7pt solid #171717; height: 36pt; margin-bottom: 4pt; }
    </style>
</head>
<body>
    <table class="top"><tr><td>REGRAY STONE</td><td class="kind">QUOTATION LETTER</td></tr></table>
    <div class="bottom">{{ $inquiry->reference }}, quotation {{ $quotation->name() }}. Page <span class="page"></span></div>

    {{-- Cover --}}
    <h1>Quotation {{ $quotation->name() }}</h1>
    <table class="facts">
        <tr><td class="label">To</td><td class="strong">{{ $inquiry->client->full_name }}@if ($inquiry->client->company)<br>{{ $inquiry->client->company }}@endif</td></tr>
        <tr><td class="label">Subject</td><td>{{ $quotation->letter_subject ?: $inquiry->title() }}</td></tr>
        <tr><td class="label">Reference</td><td>{{ $inquiry->reference }}</td></tr>
        <tr><td class="label">Date</td><td>{{ $date }}</td></tr>
        <tr><td class="label">Location</td><td>{{ $location }}</td></tr>
        @if ($sales)<tr><td class="label">Sales person</td><td>{{ $sales }}</td></tr>@endif
        @if ($draftsman)<tr><td class="label">Draftsman</td><td>{{ $draftsman }}</td></tr>@endif
    </table>
    @if ($quotation->opening_message)
        <p style="margin-top: 14pt">{!! nl2br(e($quotation->opening_message)) !!}</p>
    @endif

    {{-- Scope --}}
    <h2>Scope</h2>
    @foreach ($projects as $projectId => $items)
        <table class="project">
            <tr>
                @if ($photos[$projectId] ?? null)
                    <td class="photo"><img src="{{ $photos[$projectId] }}" alt=""></td>
                @endif
                <td style="vertical-align: top">
                    <h3>{{ $loop->iteration }}. {{ $items->first()->project_name }}</h3>
                    <table class="prices">
                        <thead>
                            <tr><th>ITEM</th><th class="right">QTY</th><th class="right">UNIT PRICE</th><th class="right">AMOUNT</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td>
                                        <span class="strong">{{ $item->name }}</span>
                                        @if ($item->details)<br><span class="quiet">{{ $item->details }}</span>@endif
                                        @if ($item->is_preorder)<br><span class="quiet">Preorder{{ $item->expected_on ? ', expected '.$item->expected_on->format('F j, Y') : '' }}</span>@endif
                                    </td>
                                    <td class="right">{{ $number($item->quantity) }} {{ $item->unit->value }}</td>
                                    <td class="right">{{ Money::pesos($item->unit_price ?? 0) }}</td>
                                    <td class="right">{{ Money::pesos(Money::decimal(QuotationTotals::amount($item))) }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td class="strong" colspan="3">Subtotal</td>
                                <td class="right strong">{{ Money::pesos(Money::decimal($items->sum(fn ($item) => QuotationTotals::amount($item)))) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
    @endforeach

    {{-- Cost summary --}}
    <div style="page-break-inside: avoid">
        <h2>Cost summary</h2>
        <table class="sums">
            <tr><td>{{ $projects->count() === 1 ? 'Project' : 'Projects' }}</td><td class="right">{{ Money::pesos(Money::decimal($totals->subtotal)) }}</td></tr>
            @if ($totals->discount > 0)
                <tr><td>Discount, {{ $number($quotation->discount) }}%</td><td class="right">-{{ Money::pesos(Money::decimal($totals->discount)) }}</td></tr>
            @endif
            @foreach ($quotation->fees as $fee)
                <tr>
                    <td>{{ $fee->type === QuotationFeeType::Other ? $fee->description : ucfirst($fee->type->value) }}</td>
                    <td class="right">{{ Money::pesos($fee->amount) }}</td>
                </tr>
            @endforeach
            <tr><td>VAT, {{ $number($quotation->vat_rate) }}%</td><td class="right">{{ Money::pesos(Money::decimal($totals->vat)) }}</td></tr>
            <tr class="total"><td>Total</td><td class="right">{{ Money::pesos(Money::decimal($totals->total)) }}</td></tr>
        </table>
    </div>

    {{-- Payment scheme --}}
    <div style="page-break-inside: avoid">
        <h2>Payment scheme</h2>
        @if (! $isSet)
            <p>The payment terms are not entered yet.</p>
        @else
            <p>
                @foreach ($steps as $index => $step)
                    @php
                        $amount = $totals->steps[$index] ?? 0;
                    @endphp
                    @if ($steps->count() === 1)
                        Full payment upon approval of this quotation, {{ Money::pesos(Money::decimal($amount)) }}.
                    @elseif ($index === 0)
                        {{ $step->value_type === PaymentStepType::Percent ? $number($step->value).'% '.lcfirst($step->name) : $step->name }} upon approval of this quotation, {{ Money::pesos(Money::decimal($amount)) }}.<br>
                    @elseif ($loop->last)
                        The remaining {{ $share($amount) }}% {{ lcfirst($step->name) }}, {{ Money::pesos(Money::decimal($amount)) }}.
                    @else
                        {{ $step->value_type === PaymentStepType::Percent ? $number($step->value).'% '.lcfirst($step->name) : $step->name }}, {{ Money::pesos(Money::decimal($amount)) }}.<br>
                    @endif
                @endforeach
            </p>
            @if ($change)
                <p style="margin-top: 8pt">
                    We have received {{ Money::signed($change['paid']) }} from you.
                    @if ($change['back'] > 0)
                        This revision costs less, so you get {{ Money::signed($change['back']) }} back after you approve it.
                    @elseif ($change['add'] > 0)
                        This revision adds {{ Money::signed($change['add']) }} to the initial payment, and leaves a balance of {{ Money::signed($change['balance']) }}.
                    @else
                        There is nothing to add now, and the balance becomes {{ Money::signed($change['balance']) }}.
                    @endif
                </p>
            @endif
        @endif
    </div>

    {{-- Other terms --}}
    <h2>Other terms</h2>
    <ol class="terms">
        <li>This quotation is valid for {{ $quotation->valid_days }} {{ $quotation->valid_days === 1 ? 'day' : 'days' }}.</li>
        @foreach ($quotation->terms as $term)
            @php
                [$points, $lines] = collect(preg_split('/\R/', trim($term->body)))->partition(fn (string $line): bool => str_starts_with($line, '- '));
            @endphp
            <li>
                {!! nl2br(e($lines->implode("\n"))) !!}
                @if ($points->isNotEmpty())
                    <ul>@foreach ($points as $point)<li>{{ substr($point, 2) }}</li>@endforeach</ul>
                @endif
            </li>
        @endforeach
    </ol>

    <p style="margin-top: 12pt">Should you have any questions or require additional clarification on any part of our proposal, please feel free to contact us. We look forward to our next step and thank you again for the opportunity.</p>

    {{-- Signatures --}}
    <table class="sign">
        <tr>
            <td><span class="strong">BEST REGARDS,</span><div class="line"></div><span class="strong">{{ $owner ?? 'Owner' }}</span><br><span class="quiet">Owner, Regray Stone</span></td>
            <td><span class="strong">CONFORME</span><div class="line"></div><span class="strong">{{ $inquiry->client->full_name }}</span><br><span class="quiet">Signature over printed name, and date</span></td>
        </tr>
    </table>

    <div class="why">
        <p class="strong">WHY REGRAY STONE?</p>
        <p><span class="strong">The collection.</span> An exquisite library of natural stone, hand-picked.</p>
        <p><span class="strong">Bespoke by default.</span> If you can dream it in stone, we can carve it to life.</p>
        <p style="margin: 0"><span class="strong">Enduring design.</span> We create functional art designed to last a lifetime, literally.</p>
    </div>
</body>
</html>
