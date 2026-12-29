<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Http\Controllers\Controller;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Services\PriceList;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Product and service prices. Clients never see this list. */
class PriceController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $today = LocalTime::now()->format('Y-m-d');
        $like = '%'.addcslashes($search, '%_\\').'%';

        $variants = ProductVariant::query()
            ->whereHas('product', fn (Builder $product) => $product->where('type', ProductType::Stone)->where('is_active', true)
                ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', $like)))
            ->with(['product', 'size', 'thickness', 'prices' => fn ($query) => $query->orderBy('effective_from')])
            ->get()
            ->sortBy(fn (ProductVariant $variant): string => $variant->product->name.' '.$variant->position)
            ->values();

        $services = Service::query()->where('is_active', true)->whereNull('archived_at')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', $like))
            ->with(['prices' => fn ($query) => $query->orderBy('effective_from')])
            ->orderBy('name')
            ->get();

        $stones = $variants->map(fn (ProductVariant $variant): array => [
            'key' => "product-{$variant->id}",
            'name' => $variant->product->name,
            'detail' => self::variantLabel($variant),
            ...self::prices($variant->prices, $today),
        ]);
        $work = $services->map(fn (Service $service): array => [
            'key' => "service-{$service->id}",
            'name' => $service->name,
            'detail' => null,
            ...self::prices($service->prices, $today),
        ]);

        return Inertia::render('admin/prices', [
            'filters' => ['q' => $search],
            'stones' => self::page($stones->values(), 'stones_page'),
            'work' => self::page($work->values(), 'work_page'),
            // Every row, for the price picker and the first one with no price.
            'items' => $stones->concat($work)->values(),
            'missing' => $stones->concat($work)->whereNull('price')->whereNull('next')->count(),
            'units' => array_map(fn (QuotationUnit $unit): array => ['value' => $unit->value, 'label' => $unit->label()], QuotationUnit::cases()),
            'today' => $today,
        ]);
    }

    public function store(Request $request, PriceList $prices): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'regex:/^(product|service)-\d+$/'],
            'unit' => ['required', Rule::enum(QuotationUnit::class)],
            'price' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::now()->format('Y-m-d')],
        ], [
            'item.*' => 'Choose a stone or a service.',
            'price.required' => 'Enter the price.',
            'effective_from.after_or_equal' => 'A new price starts today or later. Prices already used stay as they are.',
        ]);

        [$kind, $id] = explode('-', $data['item']);
        $item = $kind === 'product' ? ProductVariant::query()->findOrFail((int) $id) : Service::query()->findOrFail((int) $id);
        $prices->add($request->user(), $item, QuotationUnit::from($data['unit']), (string) $data['price'], LocalTime::parse($data['effective_from']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Price saved. New quotations use it from '.LocalTime::day(LocalTime::parse($data['effective_from'])).'.']);

        return back(303);
    }

    /**
     * One page of a table, 10 rows at a time like the other lists.
     *
     * @template TRow
     *
     * @param  Collection<int, TRow>  $rows
     * @return array{rows: list<TRow>, paging: array{page: int, last: int, from: int|null, to: int|null, total: int}}
     */
    private static function page(Collection $rows, string $name): array
    {
        $page = Paging::slice($rows, $name);

        return ['rows' => array_values($page->items()), 'paging' => Paging::present($page)];
    }

    private static function variantLabel(ProductVariant $variant): string
    {
        return collect([$variant->size?->label(), $variant->thickness?->label()])->filter()->implode(', ') ?: 'Any size';
    }

    /**
     * The price in force today, the next one, and every one before.
     *
     * @param  Collection<int, ProductPrice>|Collection<int, ServicePrice>  $prices
     * @return array<string, mixed>
     */
    private static function prices(Collection $prices, string $today): array
    {
        $now = $prices->filter(fn (ProductPrice|ServicePrice $price): bool => $price->effective_from->format('Y-m-d') <= $today)->last();
        $next = $prices->first(fn (ProductPrice|ServicePrice $price): bool => $price->effective_from->format('Y-m-d') > $today);
        $show = fn (ProductPrice|ServicePrice $price): array => [
            'price' => Money::pesos($price->price),
            'unit' => strtolower($price->unit->label()),
            'unit_value' => $price->unit->value,
            'from' => LocalTime::shortDay($price->effective_from),
        ];

        return [
            'price' => $now === null ? null : $show($now),
            'next' => $next === null ? null : $show($next),
            'history' => $prices->reverse()->map($show)->values()->all(),
        ];
    }
}
