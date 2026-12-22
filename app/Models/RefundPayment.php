<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Part of a refund, and the payment it goes back from. PayMongo takes a while
 * to send one, so until then it is neither paid nor failed.
 *
 * @property int $id
 * @property int $refund_id
 * @property int $payment_id
 * @property PaymentMethod $method
 * @property string $amount
 * @property string|null $reference_number
 * @property int|null $paid_by
 * @property Carbon|null $paid_at
 * @property Carbon|null $failed_at
 * @property int|null $proof_file_id
 * @property Carbon $created_at
 * @property-read Refund $refund
 * @property-read Payment $payment
 * @property-read User|null $paidBy
 * @property-read File|null $proof
 */
#[Fillable(['refund_id', 'payment_id', 'method', 'amount', 'reference_number', 'paid_by', 'paid_at', 'failed_at', 'proof_file_id'])]
class RefundPayment extends Model
{
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Refund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** @return BelongsTo<File, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(File::class, 'proof_file_id');
    }
}
