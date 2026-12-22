<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Money from a client. It counts once it is confirmed, unless a correction
 * took its place. Written only by App\Services\PaymentService and
 * App\Services\OnlinePayments.
 *
 * @property int $id
 * @property int $payment_request_id
 * @property PaymentMethod $method
 * @property string $amount
 * @property string|null $reference_number
 * @property Carbon|null $received_at
 * @property Carbon|null $confirmed_at
 * @property int|null $recorded_by
 * @property int|null $receipt_file_id
 * @property int|null $invoice_file_id
 * @property int|null $corrects_payment_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PaymentRequest $request
 * @property-read User|null $recordedBy
 * @property-read File|null $receipt
 * @property-read File|null $invoice
 * @property-read Payment|null $correction
 * @property-read PaymentCheckout|null $checkout
 * @property-read Collection<int, RefundPayment> $refunds
 */
#[Fillable(['payment_request_id', 'method', 'amount', 'reference_number', 'received_at', 'confirmed_at', 'recorded_by', 'receipt_file_id', 'invoice_file_id', 'corrects_payment_id'])]
class Payment extends Model
{
    /** The moment it counts from: a check when it cleared, and the rest when the money came in. */
    public const string COUNTED = "case when payments.method = 'check' then payments.confirmed_at else payments.received_at end";

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'received_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PaymentRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<File, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(File::class, 'receipt_file_id');
    }

    /** @return BelongsTo<File, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(File::class, 'invoice_file_id');
    }

    /**
     * The entry that took the place of this one.
     *
     * @return HasOne<Payment, $this>
     */
    public function correction(): HasOne
    {
        return $this->hasOne(self::class, 'corrects_payment_id');
    }

    /** @return HasOne<PaymentCheckout, $this> */
    public function checkout(): HasOne
    {
        return $this->hasOne(PaymentCheckout::class);
    }

    /** @return HasMany<RefundPayment, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(RefundPayment::class);
    }

    /** What has not gone back and is not on its way, in centavos. */
    public function unreturned(): int
    {
        return Money::centavos($this->amount) - (int) $this->refunds->whereNull('failed_at')->sum(fn (RefundPayment $row): int => Money::centavos($row->amount));
    }

    /** "Visa ending 4242", "GCash" or "Bank transfer" */
    public function howPaid(): string
    {
        return $this->checkout?->card_last4 === null
            ? $this->method->label()
            : ucfirst($this->checkout->card_brand ?? 'card')." ending {$this->checkout->card_last4}";
    }

    /**
     * Those that count: confirmed, and not replaced by a correction.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNotNull('payments.confirmed_at')->where('payments.amount', '>', 0)->whereDoesntHave('correction');
    }
}
