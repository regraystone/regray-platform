<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Enums\StockState;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InventoryPresenter;
use App\Models\FurnitureType;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Queries\InventoryList;
use App\Services\StockService;
use App\Support\Paging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The inventory in one table, and what is done to any stock in it: materials added, counts and damage. */
class InventoryController extends Controller
{
    public function index(Request $request, InventoryList $list): Response
    {
        $show = $request->string('show')->toString();
        $show = isset(InventoryList::SHOWS[$show]) ? $show : 'all';
        $types = match ($show) {
            'stones' => InventoryList::options(StoneType::query()->orderBy('sort_order')->get()),
            'furniture' => InventoryList::options(FurnitureType::query()->orderBy('sort_order')->get()),
            default => [],
        };
        $states = self::states($show);
        $filters = [
            'show' => $show,
            'search' => trim($request->string('search')->toString()),
            'type' => self::known($request->string('type')->toString(), $types),
            'state' => self::known($request->string('state')->toString(), $states),
        ];
        $rows = Paging::of($list->rows($filters));

        return Inertia::render('supply/inventory', [
            'filters' => $filters,
            'shows' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(InventoryList::SHOWS), InventoryList::SHOWS),
            'types' => $types,
            'states' => $states,
            'paging' => Paging::present($rows),
            'rows' => array_map(fn (array $row): array => InventoryPresenter::row($row['pieces'], $row['edits']), $list->pieces($rows->getCollection())),
            'choices' => fn (): array => $list->choices(),
        ]);
    }

    /** Adds to a material, or adds a new one with its first stock. */
    public function material(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required_without:name', 'nullable', 'integer', Rule::exists('products', 'id')->where('type', ProductType::Supply->value)->where('is_active', true)],
            'name' => ['nullable', 'string', 'max:150'],
            'low_stock_level' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'product_id.required_without' => 'Choose the material, or enter a new one.',
            'quantity.required' => 'Enter how much came in.',
            'quantity.*' => 'Enter an amount above 0, with 2 decimals at most.',
            'low_stock_level.*' => 'Enter a whole number, 0 or more.',
        ]);
        $by = $request->user();

        [$product, $item] = DB::transaction(function () use ($data, $by, $stock): array {
            $product = isset($data['product_id'])
                ? Product::query()->findOrFail((int) $data['product_id'])
                : $stock->newSupply($by, trim($data['name']), isset($data['low_stock_level']) ? (int) $data['low_stock_level'] : null);

            return [$product, $stock->addQuantity($product, $by, ['quantity' => (string) $data['quantity'], 'reason' => $data['reason'] ?? null])];
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => $stock->amount($item, (float) $data['quantity'])." of {$product->name} added."]);

        return back(303);
    }

    /** Puts right the stock after a count of everything in the warehouse. */
    public function count(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'counted' => ['required', 'numeric', 'min:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['counted.required' => 'Enter what you counted.', 'counted.*' => 'Enter a number, 0 or more.', 'reason.required' => 'Say why it is different.']);

        $stock->count($stockItem, $request->user(), (float) $data['counted'], trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Count saved.']);

        return back(303);
    }

    public function damaged(Request $request, StockItem $stockItem, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => [$stockItem->isPiece() ? 'nullable' : 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['quantity.required' => 'Enter how much is damaged.', 'quantity.*' => 'Enter an amount above 0, with 2 decimals at most.', 'reason.required' => 'Say what happened.']);

        $stock->damage($stockItem, $request->user(), (float) ($data['quantity'] ?? 1), trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => $stockItem->title().' marked damaged.']);

        return back(303);
    }

    /** A supply's low-stock level. */
    public function supply(Request $request, Product $product, StockService $stock): RedirectResponse
    {
        abort_unless($product->type === ProductType::Supply, 404);
        $data = $request->validate(['low_stock_level' => ['nullable', 'integer', 'min:0', 'max:99999']], ['low_stock_level.*' => 'Enter a whole number, 0 or more.']);

        $stock->setLowStock($product, $request->user(), isset($data['low_stock_level']) ? (int) $data['low_stock_level'] : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Low-stock level of {$product->name} saved."]);

        return back(303);
    }

    /** @return list<array{value: string, label: string}> */
    private static function states(string $show): array
    {
        $states = array_map(fn (StockState $state): array => ['value' => $state->value, 'label' => $state->label()], StockState::cases());
        $low = ['value' => 'low', 'label' => 'Low stock'];

        return match ($show) {
            'all' => [...array_slice($states, 0, 2), $low, ...array_slice($states, 2)],
            'materials' => [$states[0], $low],
            default => $states,
        };
    }

    /** @param  list<array{value: string, label: string}>  $options */
    private static function known(string $value, array $options): string
    {
        return in_array($value, array_column($options, 'value'), true) ? $value : '';
    }
}
