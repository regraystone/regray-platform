<?php

namespace App\Models;

use App\Models\Ph\PhBarangay;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The site address as it was when the inquiry was sent.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property string $barangay_code
 * @property string|null $postal_code
 * @property string|null $house_number
 * @property string $street
 * @property string|null $landmark
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property-read PhBarangay $barangay
 */
#[Fillable(['inquiry_id', 'barangay_code', 'postal_code', 'house_number', 'street', 'landmark', 'latitude', 'longitude', 'contact_name', 'contact_phone'])]
class InquiryAddress extends Model
{
    /** @return BelongsTo<PhBarangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(PhBarangay::class, 'barangay_code', 'code');
    }

    /** "12 Rizal St, San Antonio, City of Makati, 1203". Needs barangay.city.province. */
    public function line(): string
    {
        $city = $this->barangay->city;

        return implode(', ', array_filter([
            trim("{$this->house_number} {$this->street}"),
            $this->barangay->name,
            $city->name,
            $city->province?->name,
            $this->postal_code,
        ]));
    }
}
