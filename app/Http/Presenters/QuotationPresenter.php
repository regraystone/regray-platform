<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\PaymentStepType;
use App\Enums\QuotationFeeType;
use App\Enums\QuotationSource;
use App\Enums\QuotationState;
use App\Enums\QuotationUnit;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Quotation;
use App\Models\QuotationFee;
use App\Models\QuotationItem;
use App\Models\QuotationPaymentStep;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\QuotationTotals;
use Illuminate\Support\Str;

/** Quotations as the staff pages show them. */
class QuotationPresenter
{
    /** @return array{label: string, tone: string} */
    public static function status(Quotation $quotation): array
    {
        return ['label' => $quotation->state()->label(), 'tone' => $quotation->state()->tone()];
    }

    /**
     * One revision in a list. Needs inquiry.client, inquiry.projects, letters,
     * drawings and approval.decidedBy.
     *
     * @return array<string, mixed>
     */
    public static function summary(Quotation $quotation): array
    {
        $letter = $quotation->submitted_at === null && $quotation->source !== QuotationSource::Upload ? null : $quotation->letters->first();

        return [
            'id' => $quotation->id,
            'reference' => $quotation->inquiry->reference,
            'title' => $quotation->inquiry->title(),
            'client' => $quotation->inquiry->client->full_name,
            'revision' => $quotation->revision,
            'name' => $quotation->name(),
            'status' => self::status($quotation),
            'total' => Money::pesos($quotation->total),
            'initial' => self::initial($quotation),
            'valid_until' => $quotation->submitted_at === null ? null : $quotation->valid_until?->format('M j, Y'),
            'effect' => self::effect($quotation),
            'sent' => $quotation->submitted_at === null ? null : ucfirst(LocalTime::since($quotation->submitted_at)),
            'when' => $quotation->submitted_at === null ? 'Saved '.LocalTime::since($quotation->updated_at) : 'Sent '.LocalTime::since($quotation->submitted_at),
            'by' => $quotation->createdBy?->name,
            'said' => self::said($quotation),
            'reason' => $quotation->response->reason ?? ($quotation->state() === QuotationState::Returned ? $quotation->approval?->reason : null),
            'letter' => $letter === null ? null : PrivateFiles::present($letter),
            'drawings' => self::files($quotation->drawings->all()),
            'withdraw' => $quotation->state() === QuotationState::Waiting ? self::withdrawNote($quotation) : null,
        ];
    }

    /** Who gave the reason, for the owner's return or the client's answer: "Andrea on R1, Dec 15" */
    private static function said(Quotation $quotation): ?string
    {
        [$name, $at] = match (true) {
            $quotation->response?->reason !== null => [$quotation->inquiry->client->full_name, $quotation->response->responded_at],
            $quotation->state() === QuotationState::Returned => [$quotation->approval?->decidedBy->name ?? 'The owner', $quotation->approval?->decided_at],
            default => [null, null],
        };

        return $name === null || $at === null ? null : Str::before($name, ' ')." on {$quotation->name()}, ".LocalTime::shortDay($at);
    }

    /** What happens when a quotation is taken back before the owner decides. */
    private static function withdrawNote(Quotation $quotation): string
    {
        $inquiry = $quotation->inquiry;
        $shown = $inquiry->quotations->first(fn (Quotation $other): bool => $other->isApprovedByOwner());

        return 'The owner can no longer approve it'
            .($inquiry->status === InquiryStatus::ForApproval ? ", and {$inquiry->reference} goes back to {$inquiry->statusBefore(InquiryStatus::ForApproval)->label()}." : '.')
            .($shown === null ? '' : " The client still sees {$shown->name()}.");
    }

    /**
     * The lines and costs of one revision, to read. A finished file has only its total.
     *
     * @return array{notes: list<array{label: string, text: string}>, items: list<array<string, mixed>>, costs: list<array{label: string, value: string}>}
     */
    public static function breakdown(Quotation $quotation): array
    {
        $totals = QuotationTotals::of($quotation);
        $row = fn (string $label, int $centavos): array => ['label' => $label, 'value' => ($centavos < 0 ? '−' : '').Money::pesos(Money::decimal(abs($centavos)))];
        $isUpload = $quotation->source === QuotationSource::Upload;

        return [
            'notes' => array_values(array_filter([
                filled($quotation->revision_reason) ? ['label' => 'Why it was revised', 'text' => $quotation->revision_reason] : null,
                filled($quotation->owner_note) ? ['label' => $quotation->revision > 1 ? 'What changed' : 'Note for the owner', 'text' => $quotation->owner_note] : null,
            ])),
            'items' => $isUpload ? [] : array_values($quotation->items->map(fn (QuotationItem $item): array => [
                'project' => $item->project_name,
                'details' => implode(', ', array_filter([$item->name, $item->details, $item->is_preorder ? 'preorder' : null])),
                'quantity' => self::input($item->quantity)." {$item->unit->value}",
                'price' => $item->unit_price === null ? null : Money::pesos($item->unit_price),
                'amount' => Money::pesos(Money::decimal(QuotationTotals::amount($item))),
            ])->all()),
            'costs' => $isUpload ? [] : [
                $row('Items', $totals->subtotal),
                ...($totals->discount > 0 ? [$row('Discount, '.self::input($quotation->discount).'%', -$totals->discount)] : []),
                ...$quotation->fees->map(fn (QuotationFee $fee): array => $row($fee->type === QuotationFeeType::Other ? (string) $fee->description : ucfirst($fee->type->value), Money::centavos($fee->amount)))->all(),
                $row('VAT, '.self::input($quotation->vat_rate).'%', $totals->vat),
            ],
        ];
    }

    /**
     * What a revision means for a client who already paid, while nobody has
     * answered it yet.
     *
     * @return array{label: string, amount: string, paid: string, balance: string}|null
     */
    public static function effect(Quotation $quotation): ?array
    {
        $change = $quotation->response === null && $quotation->inquiry->latestQuotation()?->is($quotation) ? PaymentLedger::of($quotation->inquiry)->changeTo($quotation) : null;

        if ($change === null) {
            return null;
        }

        [$label, $amount] = match (true) {
            $change['back'] > 0 => ['Client gets back', $change['back']],
            $change['add'] > 0 => ['Client adds now', $change['add']],
            default => ['Client adds now', 0],
        };

        return ['label' => $label, 'amount' => Money::signed($amount), 'paid' => Money::signed($change['paid']), 'balance' => Money::signed($change['balance'])];
    }

    /**
     * One revision on the page where it is priced.
     *
     * @return array<string, mixed>
     */
    public static function detail(Quotation $quotation): array
    {
        $inquiry = $quotation->inquiry;
        $before = $inquiry->quotations->first(fn (Quotation $other): bool => $other->revision < $quotation->revision);
        $fee = fn (QuotationFeeType $type): string => self::input($quotation->fees->firstWhere('type', $type)?->amount);

        return [
            ...self::summary($quotation),
            'editable' => $quotation->state()->isEditable(),
            'replaces' => $before?->name(),
            'revision_reason' => $quotation->revision_reason,
            'returned' => $quotation->state() === QuotationState::Returned ? ['by' => $quotation->approval?->decidedBy?->name, 'reason' => $quotation->approval?->reason] : null,
            'source' => $quotation->source->value,
            'projects' => array_values($inquiry->projects->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'service' => $project->application->name ?? $project->service->name,
                'photo' => self::photo($project),
                // What can be added back after its line was removed.
                'items' => array_values($project->items->map(fn (InquiryItem $item): array => ['id' => $item->id, 'name' => $item->product->name, 'details' => $item->details()])->all()),
            ])->all()),
            'items' => array_values($quotation->items->map(fn (QuotationItem $item): array => [
                'inquiry_project_id' => $item->inquiry_project_id,
                'inquiry_item_id' => $item->inquiry_item_id,
                'project_name' => $item->project_name,
                'name' => $item->name,
                'details' => (string) $item->details,
                'unit' => $item->unit->value,
                'quantity' => self::input($item->quantity),
                'unit_price' => self::input($item->unit_price),
                'is_preorder' => $item->is_preorder,
                'expected_on' => $item->expected_on?->format('Y-m-d') ?? '',
                'expected' => $item->expected_on?->format('M j, Y'),
                'was' => self::was($item, $before),
            ])->all()),
            'discount' => self::input($quotation->discount),
            'vat_rate' => (float) $quotation->vat_rate,
            'delivery' => $fee(QuotationFeeType::Delivery),
            'installation' => $fee(QuotationFeeType::Installation),
            'other_fees' => array_values($quotation->fees->where('type', QuotationFeeType::Other)->map(fn (QuotationFee $row): array => ['description' => (string) $row->description, 'amount' => self::input($row->amount)])->all()),
            'total_value' => self::input($quotation->total),
            'payment_steps' => array_values($quotation->paymentSteps->map(fn (QuotationPaymentStep $step): array => [
                'name' => $step->name,
                'value_type' => $step->value_type->value,
                'value' => self::input($step->value),
            ])->all()),
            'valid_days' => (string) $quotation->valid_days,
            'letter_subject' => (string) $quotation->letter_subject,
            'opening_message' => (string) $quotation->opening_message,
            'terms' => $quotation->terms->pluck('body')->all(),
            'owner_note' => (string) $quotation->owner_note,
            'units' => array_map(fn (QuotationUnit $unit): array => ['value' => $unit->value, 'label' => $unit->label()], QuotationUnit::cases()),
        ];
    }

    /** The first photo of the project's stones or furniture. */
    public static function photo(InquiryProject $project): ?string
    {
        return $project->items->map(fn (InquiryItem $item): ?string => $item->product->images->first()?->file->url())->filter()->first();
    }

    /** "50%" or "₱100,000.00": what the first step of the payment schedule asks for. Null until it is set. */
    public static function initial(Quotation $quotation): ?string
    {
        $first = $quotation->paymentSteps->first();

        return match (true) {
            $first === null => null,
            $quotation->paymentSteps->count() === 1 => '100%',
            $first->value === null => null,
            $first->value_type === PaymentStepType::Amount => Money::pesos($first->value),
            default => self::input($first->value).'%',
        };
    }

    /** "Was 7 sqm in R1", when a line changed since the revision before. */
    private static function was(QuotationItem $item, ?Quotation $before): ?string
    {
        $old = $before?->items->first(fn (QuotationItem $row): bool => $item->inquiry_item_id !== null
            ? $row->inquiry_item_id === $item->inquiry_item_id
            : $row->inquiry_project_id === $item->inquiry_project_id && $row->name === $item->name);

        if ($before === null || $old === null) {
            return null;
        }

        return match (true) {
            $old->quantity !== $item->quantity || $old->unit !== $item->unit => 'Was '.self::input($old->quantity)." {$old->unit->value} in {$before->name()}",
            $old->unit_price !== $item->unit_price && $old->unit_price !== null => 'Was '.Money::pesos($old->unit_price)." in {$before->name()}",
            default => null,
        };
    }

    /**
     * @param  array<int, File>  $files
     * @return list<array<string, mixed>>
     */
    private static function files(array $files): array
    {
        return array_values(array_map(fn (File $file): array => PrivateFiles::present($file), $files));
    }

    /** "28500.00" as a field shows it: "28500". */
    public static function input(?string $value): string
    {
        return $value === null ? '' : rtrim(rtrim($value, '0'), '.');
    }

    /** What the page of one quotation reads. */
    public static function load(Inquiry $inquiry): Inquiry
    {
        return $inquiry->loadMissing([
            'client', 'statusHistory', 'projects.service', 'projects.application', 'projects.items.product.images.file', 'projects.items.finish', 'projects.items.edgeProfile',
            ...PaymentLedger::LOAD, 'quotations.approval.decidedBy', 'quotations.response', 'quotations.items', 'quotations.fees', 'quotations.paymentSteps', 'quotations.terms', 'quotations.drawings', 'quotations.letters', 'quotations.createdBy',
        ]);
    }
}
