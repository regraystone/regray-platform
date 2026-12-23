<?php

namespace App\Http\Presenters;

use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Services\OrderVerificationService;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * The Records Coordinator's checklist for one paid order. Each line says what
 * the system found, and warns when something looks missing. They only check:
 * what Sales and Accounting entered is taken as correct.
 */
class OrderCheckPresenter
{
    public const array LOAD = [
        ...OrderVerificationService::LOAD,
        'client.contacts', 'client.user', 'address.barangay.city.province', 'statusHistory',
        'projects.files', 'projects.service', 'projects.items.product.images.file',
        'quotations.items.inquiryItem.product.images.file', 'quotations.response.recordedBy', 'quotations.response.proof',
        'paymentRequests.payments.receipt', 'paymentRequests.payments.invoice',
    ];

    /**
     * One order in the list of those that wait. Needs client, statusHistory
     * and PaymentLedger::LOAD.
     *
     * @return array<string, string|null>
     */
    public static function card(Inquiry $inquiry): array
    {
        return [
            'url' => route('records.checks.show', $inquiry, absolute: false),
            'kind' => InquiryPresenter::status($inquiry)['label'],
            'waiting' => self::waiting(self::paidAt($inquiry)),
            'heading' => $inquiry->reference,
            'who' => $inquiry->client->full_name,
            'amount' => Money::signed(PaymentLedger::of($inquiry)->total),
        ];
    }

    /**
     * @param  callable(string): string  $tab  The address of a page of the inquiry.
     * @return array<string, mixed>
     */
    public static function of(Inquiry $inquiry, callable $tab): array
    {
        $ledger = PaymentLedger::of($inquiry);
        $quotation = $ledger->quotation;
        $paidAt = self::paidAt($inquiry);
        $check = $inquiry->orderVerification;

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'paid' => $paidAt === null ? null : LocalTime::since($paidAt).' at '.LocalTime::clock($paidAt),
            'waiting' => $check === null ? self::waiting($paidAt) : null,
            'url' => $tab('overview'),
            'checks' => $quotation === null ? [] : self::checks($inquiry, $quotation, $ledger, $tab),
            'items' => $quotation === null ? [] : self::items($inquiry, $quotation),
            'money' => [
                'total' => Money::signed($ledger->total),
                'received' => Money::signed($ledger->net()),
                'balance' => Money::signed($ledger->balance()),
                'status' => $ledger->status()?->label(),
            ],
            'blocker' => $check === null ? OrderVerificationService::blocker($inquiry) : null,
            'verified' => $check === null ? null : [
                'by' => $check->verifiedBy->name,
                'when' => LocalTime::day($check->verified_at).' at '.LocalTime::clock($check->verified_at),
                'note' => $check->note,
            ],
        ];
    }

    /**
     * @param  callable(string): string  $tab
     * @return list<array{key: string, title: string, detail: string, warning: string|null, link: array{label: string, url: string}}>
     */
    private static function checks(Inquiry $inquiry, Quotation $quotation, PaymentLedger $ledger, callable $tab): array
    {
        $line = fn (string $key, string $title, string $detail, ?string $warning, string $label, string $url): array => [
            'key' => $key,
            'title' => $title,
            'detail' => $detail,
            'warning' => $warning,
            'link' => ['label' => $label, 'url' => $url],
        ];

        $quoted = $quotation->items->pluck('inquiry_project_id')->filter()->unique();
        $unquoted = $inquiry->projects->reject(fn (InquiryProject $project): bool => $quoted->contains($project->id));
        $projects = $inquiry->projects->count();

        $response = $quotation->response;
        $answered = $response === null ? null : LocalTime::shortDay($response->responded_at).' at '.LocalTime::clock($response->responded_at);
        $recorded = $response?->recordedBy === null ? '' : ". Recorded by {$response->recordedBy->name}".($response->proof === null ? '' : ', with proof');

        $payments = $ledger->payments->filter(fn (Payment $payment): bool => (float) $payment->amount > 0);
        $noReceipt = $payments->filter(fn (Payment $payment): bool => $payment->receipt === null && ! $payment->method->isOnline())->count();
        $noInvoice = $payments->filter(fn (Payment $payment): bool => $payment->invoice === null)->count();
        $initial = Money::signed($ledger->initial);
        $share = str_ends_with((string) QuotationPresenter::initial($quotation), '%')
            ? QuotationPresenter::initial($quotation).' of the total is '.$initial
            : "The initial payment is {$initial}";

        $client = $inquiry->client;
        $phone = $client->contact(ContactType::Phone);
        $email = $client->contact(ContactType::Email) ?? $client->user?->email;
        $needsAddress = $inquiry->delivery_method !== DeliveryMethod::Pickup;
        $address = $inquiry->address?->line();

        $photos = $inquiry->projects->sum(fn (InquiryProject $project): int => $project->files->count());

        $preorders = $quotation->items->where('is_preorder', true);
        $undated = $preorders->whereNull('expected_on');

        return [
            $line(
                'quotation',
                'The approved quotation matches the inquiry',
                "{$quotation->name()}, {$projects} ".Str::plural('project', $projects).', total '.Money::pesos($quotation->total),
                $unquoted->isEmpty() ? null : $unquoted->pluck('name')->join(', ', ' and ').' '.($unquoted->count() === 1 ? 'has' : 'have')." no line in {$quotation->name()}.",
                'Quotation',
                $tab('quotations'),
            ),
            $line(
                'approval',
                'The client approved this revision',
                "{$client->full_name} approved {$quotation->name()} on {$answered}{$recorded}",
                $response?->recordedBy !== null && $response->proof === null ? 'The approval was recorded without proof.' : null,
                $response?->proof === null ? 'Approval' : 'Proof',
                $response?->proof === null ? $tab('quotations') : PrivateFiles::link($response->proof),
            ),
            $line(
                'payments',
                'Payments match the initial payment',
                "{$share}. Received ".Money::signed($ledger->net()).' in '.$payments->count().' '.Str::plural('payment', $payments->count()),
                match (true) {
                    $noReceipt > 0 => "{$noReceipt} ".Str::plural('payment', $noReceipt).' '.($noReceipt === 1 ? 'has' : 'have').' no receipt.',
                    $noInvoice > 0 => "{$noInvoice} ".Str::plural('payment', $noInvoice).' '.($noInvoice === 1 ? 'has' : 'have').' no BIR invoice yet.',
                    default => null,
                },
                'Receipts',
                $tab('payments'),
            ),
            $line(
                'client',
                'Client, contact and site address are complete',
                collect([$client->full_name, $phone === null ? null : PhoneNumber::display($phone), $email])->filter()->join(', ').'. '.($address ?? ($needsAddress ? 'No site address' : 'Picked up by the client')),
                match (true) {
                    $phone === null && $email === null => 'The client has no phone or email.',
                    $needsAddress && $address === null => 'There is no site address.',
                    default => null,
                },
                'Site',
                $tab('overview'),
            ),
            $line(
                'files',
                'The needed files are attached',
                "{$photos} ".Str::plural('file', $photos).' from the client',
                null,
                'Files',
                $tab('documents'),
            ),
            $line(
                'preorders',
                'Preorder items are marked with a date',
                $preorders->isEmpty()
                    ? 'No preorder items'
                    : $preorders->map(fn (QuotationItem $item): string => $item->name.($item->expected_on === null ? ', no date yet' : ', promised for '.$item->expected_on->format('M j, Y')))->join('. '),
                $undated->isEmpty() ? null : $undated->pluck('name')->join(', ', ' and ').' '.($undated->count() === 1 ? 'has' : 'have').' no arrival date.',
                'Items',
                '#items',
            ),
        ];
    }

    /** When the initial payment came in. */
    private static function paidAt(Inquiry $inquiry): ?CarbonInterface
    {
        return $inquiry->statusHistory->last(fn ($row): bool => in_array($row->status, InquiryStatus::paidAndWaiting(), true))?->changed_at;
    }

    private static function waiting(?CarbonInterface $since): ?string
    {
        return $since?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE);
    }

    /** @return list<array<string, mixed>> */
    private static function items(Inquiry $inquiry, Quotation $quotation): array
    {
        return array_values($quotation->items->sortBy('position')->map(function (QuotationItem $item) use ($inquiry): array {
            $project = $inquiry->projects->firstWhere('id', $item->inquiry_project_id);

            return [
                'id' => $item->id,
                'project' => $item->project_name,
                'service' => $project?->service->name,
                'name' => $item->name,
                'details' => $item->details,
                'quantity' => QuotationPresenter::input($item->quantity).' '.$item->unit->value,
                'photo' => $item->inquiryItem?->product->images->first()?->file->url() ?? ($project === null ? null : QuotationPresenter::photo($project)),
                'stock' => $item->is_preorder
                    ? ['label' => 'Preorder', 'tone' => 'green', 'note' => $item->expected_on?->format('M j, Y') ?? 'No date yet']
                    : ['label' => 'In stock', 'tone' => 'blue', 'note' => null],
            ];
        })->all());
    }
}
