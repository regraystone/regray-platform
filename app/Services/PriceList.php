<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\QuotationUnit;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The prices of the product size rows and of the services, set on their own
 * forms. Clients never see them. A changed price adds a row from today on, and
 * a quotation keeps the price it was made with on its own lines.
 */
class PriceList
{
    /** What a form's price field accepts. It can be left empty. */
    public const array PRICE_RULES = ['nullable', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The price fields of the inventory's Add windows. Only someone who
     * manages the catalog sets a price; Supply Operations never sees one.
     *
     * @return array<string, list<mixed>>
     */
    public static function rulesFor(User $by): array
    {
        return $by->can(Permission::CatalogManage->value)
            ? ['price' => self::PRICE_RULES, 'unit' => ['nullable', 'required_with:price', Rule::enum(QuotationUnit::class)]]
            : ['price' => ['missing'], 'unit' => ['missing']];
    }

    /**
     * Puts the price a form was saved with in force from today. An empty one
     * takes the item's prices off. Call it inside the save's transaction, with
     * the product or service locked.
     *
     * @return bool Whether the price changed.
     */
    public function set(User $by, ProductVariant|Service $item, ?string $price, ?string $unit): bool
    {
        $prices = $item->prices()->get();
        $current = self::current($prices);

        if (blank($price) || $unit === null) {
            if ($current !== null) {
                $this->audit->record($by, 'price.removed', $current, [
                    'price' => [Money::pesos($current->price), null],
                    'unit' => [strtolower($current->unit->label()), null],
                ]);
                $item->prices()->delete();
            }

            return $current !== null;
        }

        $unit = QuotationUnit::from($unit);

        if ($current !== null && $current->unit === $unit && Money::centavos($current->price) === Money::centavos($price)) {
            return false;
        }

        $old = $current === null ? [null, null] : [Money::pesos($current->price), strtolower($current->unit->label())];
        $today = LocalTime::now();
        $day = $today->format('Y-m-d');
        // A price corrected on the day it started changes its own row.
        $row = $current?->effective_from->format('Y-m-d') === $day ? $current : $item->prices()->make(['effective_from' => $day]);
        // Only the one on the form counts, not another unit's or one planned for later.
        $item->prices()->where('effective_from', '>=', $day)->whereKeyNot($row->getKey() ?? 0)->delete();
        $row->fill(['unit' => $unit, 'price' => $price, 'created_by' => $by->id])->save();

        $this->audit->record($by, 'price.added', $row, [
            'price' => [$old[0], Money::pesos($price)],
            'unit' => [$old[1], strtolower($unit->label())],
            'effective_from' => [null, $today->format('M j, Y')],
        ]);

        return true;
    }

    /**
     * The price in force today, of all those an item has had.
     *
     * @param  Collection<int, ProductPrice>|Collection<int, ServicePrice>  $prices
     */
    public static function current(Collection $prices): ProductPrice|ServicePrice|null
    {
        $today = LocalTime::now()->format('Y-m-d');

        return $prices->filter(fn (ProductPrice|ServicePrice $price): bool => $price->effective_from->format('Y-m-d') <= $today)
            ->sortBy(fn (ProductPrice|ServicePrice $price): array => [$price->effective_from->format('Y-m-d'), $price->id])
            ->last();
    }

    /** "₱1,650.50 per square metre" */
    public static function text(ProductPrice|ServicePrice|null $price): ?string
    {
        return $price === null ? null : Money::pesos($price->price).' per '.strtolower($price->unit->label());
    }

    /** "₱1,650.50 per sqm", for a list, where there is little room. */
    public static function short(ProductPrice|ServicePrice|null $price): ?string
    {
        return $price?->unit === QuotationUnit::SquareMetre ? Money::pesos($price->price).' per sqm' : self::text($price);
    }

    /** @return list<array{value: string, label: string}> The units a price can be set in. */
    public static function units(): array
    {
        return array_map(fn (QuotationUnit $unit): array => ['value' => $unit->value, 'label' => $unit->label()], QuotationUnit::cases());
    }
}
