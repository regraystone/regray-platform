<?php

namespace App\Models;

use App\Enums\PaymentRequestType;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What Accounting asked a client to pay. An inquiry has one open request at a
 * time, which App\Support\PaymentLedger finds.
 *
 * @property int $id
 * @property int $quotation_id
 * @property int|null $quotation_payment_step_id
 * @property PaymentRequestType $type
 * @property string $amount
 * @property int|null $requested_by
 * @property int|null $billing_file_id
 * @property Carbon|null $reminded_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Quotation $quotation
 * @property-read QuotationPaymentStep|null $paymentStep
 * @property-read User|null $requestedBy
 * @property-read File|null $billingFile
 * @property-read Collection<int, Payment> $payments
 */
#[Fillable(['quotation_id', 'quotation_payment_step_id', 'type', 'amount', 'requested_by', 'billing_file_id', 'reminded_at', 'cancelled_at'])]
class PaymentRequest extends Model
{
    /** A step after the initial payment is overdue when it is not paid a week after it was billed. */
    public const int DUE_DAYS = 7;

    protected function casts(): array
    {
        return [
            'type' => PaymentRequestType::class,
            'amount' => 'decimal:2',
            'reminded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<QuotationPaymentStep, $this> */
    public function paymentStep(): BelongsTo
    {
        return $this->belongsTo(QuotationPaymentStep::class, 'quotation_payment_step_id');
    }

    /** "Initial payment", "Upon delivery" or "Added initial payment". */
    public function name(): string
    {
        return $this->type === PaymentRequestType::AddedInitial ? 'Added initial payment' : ($this->paymentStep->name ?? 'Payment');
    }

    /** The initial payment, or what a revision added to it: work waits for it, and its quotation expires instead of a due day. */
    public function isInitial(): bool
    {
        return $this->type === PaymentRequestType::AddedInitial || $this->paymentStep?->position === 1;
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<File, $this> */
    public function billingFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'billing_file_id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id')->chaperone('request');
    }

    /** The last day to pay a later step. An initial payment has none: its quotation expires instead. */
    public function dueOn(): ?CarbonImmutable
    {
        return $this->isInitial() ? null : LocalTime::from($this->created_at)->startOfDay()->addDays(self::DUE_DAYS);
    }

    /** How many days past its last day it is. Zero when it is not late. */
    public function daysLate(): int
    {
        $due = $this->dueOn();

        return $due === null ? 0 : max(0, (int) $due->diffInDays(LocalTime::now()->startOfDay()));
    }
}
