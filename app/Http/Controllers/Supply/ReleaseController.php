<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SupplyPresenter;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\ProjectSupply;
use App\Models\StockItem;
use App\Queries\SupplyWork;
use App\Services\MaterialReleaseService;
use App\Support\SlabSizes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Supply Operations hands each order's stone and supplies to its projects. */
class ReleaseController extends Controller
{
    public function __construct(private readonly SupplyWork $work) {}

    /** The first order of the list, or none. */
    public function index(): Response
    {
        return $this->page(null);
    }

    public function show(Inquiry $inquiry): Response|RedirectResponse
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);

        // Its preorder arrived early, so a notice about it still has something to open.
        if (! MaterialReleaseService::reached($inquiry) && $inquiry->projects()->whereHas('items.preorders')->exists() && ! $this->work->onPreorder()->whereKey($inquiry->id)->exists()) {
            return to_route('supply.inquiries.show', $inquiry);
        }

        // A preorder can arrive before the order gets here.
        abort_unless(MaterialReleaseService::reached($inquiry) || $this->work->onPreorder()->whereKey($inquiry->id)->exists(), 404);

        return $this->page($inquiry);
    }

    /** Releases everything picked in the window, at once. */
    public function release(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'slabs' => ['array'],
            'slabs.*.item_id' => ['required', 'integer', 'distinct'],
            'slabs.*.slabs' => ['required', 'array', 'min:1'],
            'slabs.*.slabs.*' => ['integer', 'distinct'],
            'quantities' => ['array'],
            'quantities.*.item_id' => ['required', 'integer'],
            'quantities.*.stock_item_id' => ['required', 'integer'],
            'quantities.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'supplies' => ['array'],
            'supplies.*' => ['integer', 'distinct'],
        ], ['quantities.*.quantity.*' => 'Enter how much to release.']);
        $slabs = array_map(fn (array $row): array => ['item_id' => (int) $row['item_id'], 'slabs' => array_values(array_map('intval', $row['slabs']))], array_values($data['slabs'] ?? []));
        $quantities = array_map(fn (array $row): array => ['item_id' => (int) $row['item_id'], 'stock_item_id' => (int) $row['stock_item_id'], 'quantity' => (float) $row['quantity']], array_values($data['quantities'] ?? []));
        $supplies = array_values(array_map('intval', $data['supplies'] ?? []));

        if ($slabs === [] && $quantities === [] && $supplies === []) {
            throw ValidationException::withMessages(['slabs' => 'Pick what to release.']);
        }

        $release->release($inquiry, $slabs, $quantities, $supplies, $request->user());
        $hasFurniture = InquiryItem::query()->whereKey(array_column($slabs, 'item_id'))->whereRelation('product', 'type', ProductType::Furniture)->exists();
        $count = fn (int $n, string $one): ?string => $n === 0 ? null : "{$n} ".str($one)->plural($n);
        $what = implode(' and ', array_filter([
            $count(array_sum(array_map(fn (array $row): int => count($row['slabs']), $slabs)), $hasFurniture ? 'piece' : 'slab'),
            $count(count($quantities), 'other stone'),
            $count(count($supplies), 'supply'),
        ]));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$what} released to {$inquiry->reference}."]);

        return self::stay($inquiry);
    }

    public function takeBack(Request $request, Inquiry $inquiry, ProjectSupply $supply, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0', 'max:999999']], ['quantity.required' => 'Enter how many came back.', 'quantity.gt' => 'Enter how many came back.']);

        $release->takeBack($inquiry, $supply, (float) $data['quantity'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => StockItem::number((float) $data['quantity'])." × {$supply->product->name} back in the inventory."]);

        return self::stay($inquiry);
    }

    /** Released stone that a revision made extra. */
    public function takeBackStone(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'stock_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ], ['quantity.required' => 'Enter how much came back.', 'quantity.gt' => 'Enter how much came back.']);

        $item = InquiryItem::query()->findOrFail($request->integer('item_id'));
        $stock = StockItem::query()->with('product')->findOrFail($request->integer('stock_item_id'));
        $release->takeBackStone($inquiry, $item, $stock, (float) $data['quantity'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => $stock->title().' is back in the inventory.']);

        return self::stay($inquiry);
    }

    public function damaged(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'stock_item_id' => ['required', 'integer'],
            'quantity' => [StockItem::query()->find($request->integer('stock_item_id'))?->isPiece() === false ? 'required' : 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:500'],
            'expected_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['quantity.required' => 'Enter how much is damaged.', 'reason.required' => 'Say what happened.', 'expected_at.after_or_equal' => 'Pick today or a later date.']);

        $item = InquiryItem::query()->findOrFail($request->integer('item_id'));
        $stock = StockItem::query()->findOrFail($request->integer('stock_item_id'));
        $release->damaged($inquiry, $item, $stock, (float) ($data['quantity'] ?? 1), trim($data['reason']), $request->user(), $data['expected_at'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => $stock->title().' marked damaged.']);

        return self::stay($inquiry);
    }

    public function confirm(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $release->confirmNothingLeft($inquiry, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} moved to Not started."]);

        return self::stay($inquiry);
    }

    /** Back to the order that was open, even when it left the queue. */
    public static function stay(Inquiry $inquiry): RedirectResponse
    {
        // A preorder that arrived before its order got here leaves nothing to open.
        $isOpen = MaterialReleaseService::reached($inquiry->load('statusHistory')) || $inquiry->projects()->whereHas('items.preorders', fn (Builder $preorder) => $preorder->whereNull('arrived_at'))->exists();

        return $isOpen ? to_route('supply.releases.show', $inquiry, 303) : to_route('supply.releases', [], 303);
    }

    private function page(?Inquiry $inquiry): Response
    {
        $rows = $this->work->waiting()->with(SupplyPresenter::LOAD)
            ->orderByRaw(SupplyWork::READY_AT.' asc nulls last')->orderBy('id')->get();
        $inquiry ??= $rows->first();
        $inquiry?->load(SupplyPresenter::LOAD);
        $returns = $inquiry !== null && MaterialReleaseService::returnsWaiting($inquiry);

        return Inertia::render('supply/release', [
            'waiting' => $rows->map(fn (Inquiry $row): array => SupplyPresenter::card($row))->all(),
            'url' => $inquiry === null ? null : route('supply.releases.show', $inquiry, absolute: false),
            'order' => $inquiry === null ? null : SupplyPresenter::order($inquiry),
            'slabs' => SlabSizes::choices(),
            'returns' => $returns ? SupplyPresenter::returns($inquiry) : null,
            'inquiry_url' => $inquiry === null ? null : route(request()->user()?->isAdministrator() ? 'owner.inquiries.show' : 'supply.inquiries.show', $inquiry, absolute: false),
        ]);
    }
}
