<?php

namespace App\Http\Controllers\Supply;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SupplyPresenter;
use App\Models\Preorder;
use App\Queries\SupplyWork;
use App\Services\MaterialReleaseService;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Stone and finished furniture on the way for a client. Only stone goes into the inventory when it arrives. */
class PreorderController extends Controller
{
    private const array TABS = ['order' => 'To order', 'coming' => 'On the way', 'arrived' => 'Arrived'];

    public function __construct(private readonly SupplyWork $work) {}

    public function index(Request $request, MaterialReleaseService $release): Response
    {
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'coming';
        $rows = Paging::of($this->tab($tab)
            ->with(['inquiryItem.product.stone', 'inquiryItem.product.brand', 'inquiryItem.finish', 'inquiryItem.edgeProfile', 'inquiryItem.project.inquiry.client', 'inquiryItem.project.inquiry.statusHistory'])
            ->when($tab === 'arrived', fn (Builder $query) => $query->latest('arrived_at'), fn (Builder $query) => $query->orderByRaw('expected_at asc nulls last'))
            ->orderBy('id'));

        return Inertia::render('supply/preorders', [
            'filters' => ['tab' => $tab],
            'tabs' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'count' => $this->tab($value)->count()], array_keys(self::TABS), self::TABS),
            'paging' => Paging::present($rows),
            'preorders' => $rows->getCollection()->map(fn (Preorder $preorder): array => SupplyPresenter::preorder($preorder, $release)),
            'locations' => MaterialReleaseService::locations(),
        ]);
    }

    public function ordered(Request $request, Preorder $preorder, MaterialReleaseService $release): RedirectResponse
    {
        $release->ordered($preorder, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$preorder->inquiryItem->product->name} marked as ordered."]);

        return back(303);
    }

    public function date(Request $request, Preorder $preorder, MaterialReleaseService $release): RedirectResponse
    {
        $data = $request->validate([
            'expected_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'expected_at.required' => 'Pick the new date.',
            'expected_at.after_or_equal' => 'Pick today or a later date.',
            'reason.required' => 'Say why the date changed. Sales and the client read it.',
        ]);

        $release->changeDate($preorder, $request->user(), $data['expected_at'], trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'New date saved. Sales and the client were told.']);

        return back(303);
    }

    public function arrived(Request $request, Preorder $preorder, MaterialReleaseService $release): RedirectResponse
    {
        $data = $request->validate([
            'width' => ['nullable', 'numeric', 'gt:0', 'max:99'],
            'length' => ['nullable', 'numeric', 'gt:0', 'max:99'],
            'thickness' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'location' => ['nullable', 'string', 'max:60'],
            'checked' => [$preorder->inquiryItem->product->type === ProductType::Furniture ? 'accepted' : 'nullable'],
        ], ['checked.accepted' => 'Check the piece before you mark it as arrived.']);

        $release->arrived($preorder, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => $preorder->inquiryItem->product->type === ProductType::Furniture
            ? "{$preorder->inquiryItem->product->name} arrived. It goes straight to its project."
            : "{$preorder->inquiryItem->product->name} arrived and is held for its order."]);

        return back(303);
    }

    public function reorder(Request $request, Preorder $preorder, MaterialReleaseService $release): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say what is damaged.']);

        $release->reorder($preorder, $request->user(), trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$preorder->inquiryItem->product->name} is to be ordered again."]);

        return back(303);
    }

    /** @return Builder<Preorder> */
    private function tab(string $tab): Builder
    {
        return match ($tab) {
            'order' => $this->work->waitingPreorders()->whereNull('ordered_at'),
            'arrived' => Preorder::query()->whereNotNull('arrived_at'),
            default => $this->work->waitingPreorders()->whereNotNull('ordered_at'),
        };
    }
}
