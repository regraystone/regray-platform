<?php

namespace App\Http\Controllers\Supply;

use App\Http\Controllers\Controller;
use App\Http\Presenters\SupplyPresenter;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\ProjectSupply;
use App\Models\StockItem;
use App\Queries\SupplyWork;
use App\Services\MaterialReleaseService;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Supply Operations hands each order's stone and supplies to its projects. */
class ReleaseController extends Controller
{
    private const array TABS = ['todo' => 'To release', 'supplies' => 'More supplies', 'returns' => 'Returns', 'all' => 'All'];

    public function __construct(private readonly SupplyWork $work) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'todo';

        $rows = Paging::of($this->tab($tab)
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with(SupplyPresenter::LOAD)
            ->orderByRaw(SupplyWork::READY_AT.($tab === 'all' ? ' desc' : ' asc').' nulls last')->orderBy('id'));

        return Inertia::render('supply/releases', [
            'filters' => ['tab' => $tab, 'q' => $search],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'paging' => Paging::present($rows),
            'releases' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => SupplyPresenter::row($inquiry, $tab === 'returns')),
        ]);
    }

    public function show(Inquiry $inquiry): Response
    {
        $this->open($inquiry);

        return Inertia::render('supply/release', [
            'order' => SupplyPresenter::order($inquiry),
            'locations' => MaterialReleaseService::locations(),
            'inquiry_url' => route('supply.inquiries.show', $inquiry, absolute: false),
        ]);
    }

    public function slabs(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'slabs' => ['required', 'array', 'min:1'],
            'slabs.*' => ['integer'],
        ], ['slabs.required' => 'Pick the slabs to release.', 'slabs.min' => 'Pick the slabs to release.']);

        $item = InquiryItem::query()->findOrFail($request->integer('item_id'));
        $slabs = array_values(array_map('intval', $data['slabs']));
        $release->releaseSlabs($inquiry, $item, $slabs, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => count($slabs).' '.str('slab')->plural(count($slabs))." of {$item->product->name} released."]);

        return back(303);
    }

    public function quantity(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'stock_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ], ['stock_item_id.required' => 'Choose the stock to release from.', 'quantity.required' => 'Enter how much.', 'quantity.gt' => 'Enter how much.']);

        $item = InquiryItem::query()->findOrFail($request->integer('item_id'));
        $from = StockItem::query()->findOrFail($request->integer('stock_item_id'));
        $release->releaseQuantity($inquiry, $item, $from, (float) $data['quantity'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => StockItem::number((float) $data['quantity'])." {$from->unit?->value} of {$item->product->name} released."]);

        return back(303);
    }

    public function supply(Request $request, Inquiry $inquiry, ProjectSupply $supply, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $release->releaseSupply($inquiry, $supply, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$supply->product->name} released to {$supply->project->name}."]);

        return back(303);
    }

    public function takeBack(Request $request, Inquiry $inquiry, ProjectSupply $supply, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0', 'max:999999']], ['quantity.required' => 'Enter how many came back.', 'quantity.gt' => 'Enter how many came back.']);

        $release->takeBack($inquiry, $supply, (float) $data['quantity'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => StockItem::number((float) $data['quantity'])." × {$supply->product->name} back in the inventory."]);

        return back(303);
    }

    public function damaged(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'stock_item_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:500'],
            'expected_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['reason.required' => 'Say what happened.', 'expected_at.after_or_equal' => 'Pick today or a later date.']);

        $item = InquiryItem::query()->findOrFail($request->integer('item_id'));
        $stock = StockItem::query()->findOrFail($request->integer('stock_item_id'));
        $release->damaged($inquiry, $item, $stock, (float) ($data['quantity'] ?? 1), trim($data['reason']), $request->user(), $data['expected_at'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => ($stock->code ?? $stock->product->name).' marked damaged.']);

        return back(303);
    }

    public function confirm(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $release->confirmNothingLeft($inquiry, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} moved to Not started."]);

        return to_route('supply.releases');
    }

    /** @return Builder<Inquiry> */
    private function tab(string $tab): Builder
    {
        return match ($tab) {
            'supplies' => $this->work->suppliesLeft(),
            'returns' => $this->work->returns(),
            'all' => $this->work->reached(),
            default => $this->work->toRelease(),
        };
    }

    private function open(Inquiry $inquiry): void
    {
        $inquiry->load('statusHistory');
        Gate::authorize('view', $inquiry);
        abort_unless(MaterialReleaseService::reached($inquiry), 404);
        $inquiry->load(SupplyPresenter::LOAD);
    }
}
