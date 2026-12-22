<?php

namespace App\Models;

use App\Enums\RefundDecision;
use App\Enums\RefundType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money to give back. The owner decides, then Accounting pays it. Written only
 * by App\Services\RefundService.
 *
 * @property int $id
 * @property int $quotation_id
 * @property RefundType $type
 * @property string $amount
 * @property string|null $reason
 * @property int|null $requested_by
 * @property RefundDecision|null $decision
 * @property string|null $decision_reason
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Quotation $quotation
 * @property-read User|null $requestedBy
 * @property-read User|null $decidedBy
 * @property-read Collection<int, RefundPayment> $payments
 */
#[Fillable(['quotation_id', 'type', 'amount', 'reason', 'requested_by', 'decision', 'decision_reason', 'decided_by', 'decided_at'])]
class Refund extends Model
{
    private const string PAID = '(select coalesce(sum(back.amount), 0) from refund_payments as back where back.refund_id = refunds.id and back.paid_at is not null)';

    protected function casts(): array
    {
        return [
            'type' => RefundType::class,
            'amount' => 'decimal:2',
            'decision' => RefundDecision::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return HasMany<RefundPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(RefundPayment::class)->orderBy('id');
    }

    /** What has reached the client, in centavos. */
    public function paid(): int
    {
        return (int) $this->payments->whereNotNull('paid_at')->sum(fn (RefundPayment $row): int => Money::centavos($row->amount));
    }

    /** What nobody has started to send, in centavos. What PayMongo is sending is not counted. */
    public function left(): int
    {
        return Money::centavos($this->amount) - (int) $this->payments->whereNull('failed_at')->sum(fn (RefundPayment $row): int => Money::centavos($row->amount));
    }

    public function isPaid(): bool
    {
        return $this->decision === RefundDecision::Approved && $this->paid() >= Money::centavos($this->amount);
    }

    /**
     * Those the owner decides on now.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('refunds.decision');
    }

    /**
     * Approved, with some of it not yet with the client.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnpaid(Builder $query): void
    {
        $query->where('refunds.decision', RefundDecision::Approved)->whereRaw('refunds.amount > '.self::PAID);
    }

    /**
     * Paid back in full.
     *
     * @param  Builder<self>  $query
     */
    public function scopePaidBack(Builder $query): void
    {
        $query->where('refunds.decision', RefundDecision::Approved)->where('refunds.amount', '>', 0)->whereRaw('refunds.amount <= '.self::PAID);
    }
}
