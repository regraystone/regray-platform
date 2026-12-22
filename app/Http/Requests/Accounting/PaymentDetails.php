<?php

namespace App\Http\Requests\Accounting;

use App\Services\PrivateFiles;
use App\Support\LocalTime;

/** What every form of Accounting asks for in the same way. */
final class PaymentDetails
{
    /** @return list<mixed> */
    public static function amount(string $least = 'gt:0'): array
    {
        return ['required', 'numeric', 'decimal:0,2', $least, 'max:999999999'];
    }

    /** @return list<mixed> */
    public static function number(): array
    {
        return ['required', 'string', 'max:100'];
    }

    /**
     * A day that has come.
     *
     * @return list<mixed>
     */
    public static function day(): array
    {
        return ['date_format:Y-m-d', 'before_or_equal:'.LocalTime::now()->format('Y-m-d')];
    }

    /** @return list<string> */
    public static function file(): array
    {
        return PrivateFiles::RULES;
    }

    /** @return array<string, string> */
    public static function names(): array
    {
        return [
            'reference_number' => 'number',
            'received_on' => 'date received',
            'cleared_on' => 'date cleared',
            'paid_on' => 'date sent',
            'invoice' => 'BIR invoice',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'before_or_equal' => 'Choose today or a day before it.',
            'cleared_on.after_or_equal' => 'A check clears on or after the day it was received.',
            'receipt.required' => 'Attach the receipt.',
            'receipt.required_with' => 'Attach the receipt.',
            'proof.required' => 'Attach the proof.',
        ];
    }
}
