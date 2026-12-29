<?php

namespace App\Services;

use App\Enums\QuotationUnit;
use App\Exceptions\ActionBlocked;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The prices of the product size rows and of the services. Clients never see
 * them. A new price adds a row from its day on, so a quotation keeps the price
 * it was made with, and the AI quotation draft reads the one in force.
 */
class PriceList
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function add(User $by, ProductVariant|Service $item, QuotationUnit $unit, string $price, CarbonImmutable $from): ProductPrice|ServicePrice
    {
        return DB::transaction(function () use ($by, $item, $unit, $price, $from): ProductPrice|ServicePrice {
            $key = $item instanceof ProductVariant ? ['product_variant_id' => $item->id] : ['service_id' => $item->id];
            $model = $item instanceof ProductVariant ? ProductPrice::class : ServicePrice::class;

            if ($model::query()->where($key)->where('unit', $unit)->whereDate('effective_from', $from->format('Y-m-d'))->exists()) {
                throw new ActionBlocked('A price per '.strtolower($unit->label()).' already starts on that day. Choose another day.');
            }

            $row = $model::create([...$key, 'unit' => $unit, 'price' => $price, 'effective_from' => $from->format('Y-m-d'), 'created_by' => $by->id]);

            $this->audit->record($by, 'price.added', $row, [
                'price' => [null, Money::pesos($price)],
                'unit' => [null, strtolower($unit->label())],
                'effective_from' => [null, $from->format('M j, Y')],
            ]);

            return $row;
        });
    }
}
