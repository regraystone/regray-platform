<?php

namespace App\Http\Presenters;

use App\Models\LoyaltyEntry;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Settings;

/** Points as the pages show them. */
class LoyaltyPresenter
{
    /** @return array{value: float, minimum: int} */
    public static function rules(Settings $settings): array
    {
        return ['value' => $settings->pointValue(), 'minimum' => $settings->fewestPoints()];
    }

    /**
     * One change to a client's points. Needs its inquiry.
     *
     * @return array<string, mixed>
     */
    public static function entry(LoyaltyEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'type' => ['value' => $entry->type->value, 'label' => $entry->type->label(), 'tone' => $entry->type->tone()],
            'points' => $entry->points,
            'worth' => Money::pesos(abs($entry->points) * (float) $entry->point_value),
            'point_value' => Money::pesos($entry->point_value),
            'inquiry' => $entry->inquiry?->reference,
            'date' => LocalTime::from($entry->created_at)->format('M j, Y'),
            'at' => LocalTime::from($entry->created_at)->format('M j, Y, g:i A'),
        ];
    }

    /** "1.5" from "1.50". */
    public static function rate(string $rate): string
    {
        return rtrim(rtrim($rate, '0'), '.');
    }
}
