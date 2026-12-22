<?php

namespace App\Models;

use App\Enums\CheckoutStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PayMongo's side of an online payment.
 *
 * @property int $id
 * @property int $payment_id
 * @property string|null $checkout_session_id
 * @property string|null $checkout_url
 * @property CheckoutStatus $status
 * @property string|null $card_brand
 * @property string|null $card_last4
 * @property Carbon $expires_at
 * @property Carbon $updated_at
 * @property-read Payment $payment
 */
#[Fillable(['payment_id', 'checkout_session_id', 'checkout_url', 'status', 'card_brand', 'card_last4', 'expires_at'])]
class PaymentCheckout extends Model
{
    protected function casts(): array
    {
        return ['status' => CheckoutStatus::class, 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
