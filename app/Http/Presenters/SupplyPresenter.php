<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Enums\StockMovementType;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Preorder;
use App\Models\ProjectSupply;
use App\Models\QuotationItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Services\MaterialReleaseService;
use App\Services\StockService;
use App\Support\LocalTime;
use App\Support\StockLevels;
use Illuminate\Support\Collection;

/**
 * Supply Operations' pages: an order's materials and how far they are
 * released, and the returns of a cancelled order.
 */
class SupplyPresenter
{
    public const array LOAD = [...MaterialReleaseService::LOAD, 'jobOrder.file', 'projects.supplies.addedBy', 'projects.items.product.images.file'];

    /**
     * An order in the queue. Needs LOAD.
     *
     * @return array<string, mixed>
     */
    public static function card(Inquiry $inquiry): array
    {
        $summary = self::summary($inquiry);
        $figure = $summary['box']['figure'];

        return [
            'url' => route('supply.releases.show', $inquiry, absolute: false),
            'kind' => $summary['kind']['label'],
            'waiting' => $summary['kind']['label'] === 'Returns' ? 'Cancelled' : self::days($inquiry),
            'heading' => $inquiry->reference.($inquiry->jobOrder === null ? '' : " · {$inquiry->jobOrder->number}"),
            'who' => "{$inquiry->client->full_name}, {$inquiry->title()}",
            'amount' => $figure === 'Nothing left' ? $figure : match ($summary['kind']['label']) {
                'Returns' => "{$figure} to check",
                'Preorder' => "{$figure} to arrive",
                'Take back' => "{$figure} to take back",
                InquiryStatus::OnHold->label(), InquiryStatus::ForRefund->label(), InquiryStatus::Cancelled->label(), InquiryStatus::Completed->label() => "{$figure} not released",
                default => "{$figure} to release",
            },
        ];
    }

    /**
     * What an order waits for, and its box: the figure, how far it is and its dates. Needs LOAD.
     *
     * @return array{kind: array{label: string, tone: string}, heading: string, box: array{title: string, figure: string, note: string, rows: list<array{string, string}>, facts: list<array{string, string}>}}
     */
    private static function summary(Inquiry $inquiry): array
    {
        $lines = MaterialReleaseService::lines($inquiry);
        $out = MaterialReleaseService::suppliesReleased($inquiry);
        $supplies = $inquiry->projects->flatMap(fn (InquiryProject $project): Collection => $project->neededSupplies());
        $preorders = $lines->flatMap(fn (array $row): Collection => $row['waiting']);
        $jobOrder = $inquiry->jobOrder === null ? [] : [['Job order', $inquiry->jobOrder->number]];

        if (MaterialReleaseService::returnsWaiting($inquiry)) {
            $stone = $lines->filter(fn (array $row): bool => $row['released'] > 0);
            $back = collect($out)->filter(fn (float $quantity): bool => $quantity > 0)->count();
            $figure = self::amount($stone->every(fn (array $row): bool => $row['kind'] === 'slab') && $back === 0
                ? [(float) $stone->sum('released'), self::noun($stone)] : [(float) ($stone->count() + $back), 'material']);

            return [
                'kind' => ['label' => 'Returns', 'tone' => 'amber'],
                'heading' => "{$inquiry->reference}, returns to check",
                'box' => [
                    'title' => 'Returns to check',
                    'figure' => $figure,
                    'note' => 'From a cancelled order',
                    'rows' => [['Released', $figure], ['Checked', 'None yet']],
                    'facts' => [['Refund', 'Paid'], ...$jobOrder],
                ],
            ];
        }

        $stoneLeft = $lines->reject(fn (array $row): bool => self::isDone($row));
        $suppliesLeft = $supplies->filter(fn (ProjectSupply $supply): bool => $supply->stillNeeded() - ($out[$supply->id] ?? 0) > 0.001);
        // Slabs are counted one by one. Anything else, or a mix, counts how many materials.
        [$total, $done, $unit] = match (true) {
            $supplies->isEmpty() && $lines->isNotEmpty() && $lines->every(fn (array $row): bool => $row['kind'] === 'slab') => [(float) $lines->sum('need'), (float) $lines->sum(fn (array $row): float => min($row['need'], $row['released'])), self::noun($lines)],
            $lines->isEmpty() => [(float) $supplies->count(), (float) ($supplies->count() - $suppliesLeft->count()), 'supply'],
            default => [(float) ($lines->count() + $supplies->count()), (float) ($lines->count() + $supplies->count() - $stoneLeft->count() - $suppliesLeft->count()), 'material'],
        };
        $left = $total - $done;
        $expected = $preorders->pluck('expected_at')->filter()->min();
        $extra = self::extraNames($inquiry, $out);
        // What was ordered can still arrive while the order is on hold.
        $isStopped = in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Cancelled], true)
            || $inquiry->status === InquiryStatus::OnHold && $preorders->isEmpty()
            || $inquiry->status === InquiryStatus::Completed && $left > 0.001;
        $kind = match (true) {
            $isStopped => ['label' => $inquiry->status->label(), 'tone' => 'slate'],
            $preorders->isNotEmpty() => ['label' => 'Preorder', 'tone' => 'violet'],
            $left <= 0.001 && $extra !== [] => ['label' => 'Take back', 'tone' => 'amber'],
            $left <= 0.001 && ! ($inquiry->status === InquiryStatus::PreparingMaterials) => ['label' => 'Released', 'tone' => 'green'],
            $stoneLeft->isEmpty() && $suppliesLeft->isNotEmpty() => ['label' => 'Supplies', 'tone' => 'green'],
            default => ['label' => 'Release', 'tone' => 'blue'],
        };
        $slabsOnly = $lines->filter(fn (array $row): bool => $row['waiting']->isNotEmpty())->every(fn (array $row): bool => $row['kind'] === 'slab');
        $coming = $lines->filter(fn (array $row): bool => $row['waiting']->isNotEmpty())->map(fn (array $row): string => $row['item']->product->name)->unique()->join(', ', ' and ');
        $projects = $stoneLeft->pluck('project.id')->merge($suppliesLeft->pluck('inquiry_project_id'))->unique();

        return [
            'kind' => $kind,
            'heading' => $inquiry->reference.', '.match ($kind['label']) {
                'Preorder' => 'waiting on a preorder',
                'Supplies' => 'supplies to release',
                'Released' => 'materials released',
                'Take back' => 'materials to take back',
                InquiryStatus::OnHold->label(), InquiryStatus::ForRefund->label(), InquiryStatus::Cancelled->label(), InquiryStatus::Completed->label() => mb_strtolower($kind['label']),
                default => 'materials to release',
            },
            'box' => [
                'title' => match (true) {
                    $isStopped => 'Not released',
                    $kind['label'] === 'Preorder' => 'Waiting to arrive',
                    $kind['label'] === 'Take back' => 'To take back',
                    default => 'To release',
                },
                'figure' => match (true) {
                    $kind['label'] === 'Preorder' => self::amount($slabsOnly ? [(float) $preorders->sum('quantity'), 'slab'] : [(float) $preorders->count(), 'preorder']),
                    $kind['label'] === 'Take back' => self::amount([(float) count($extra), 'material']),
                    $left <= 0.001 => 'Nothing left',
                    // A line that is partly released still counts as one material.
                    default => self::amount([$left, $unit]),
                },
                'note' => match (true) {
                    $isStopped => 'Nothing can be released now',
                    $kind['label'] === 'Take back' => implode(', ', $extra),
                    $kind['label'] === 'Preorder' => $coming.($expected === null ? '' : ", expected {$expected->format('M j, Y')}"),
                    $left <= 0.001 => $total > 0 ? 'Everything is released' : 'Nothing on it is kept in the inventory',
                    default => $projects->count() === 1 ? 'For '.$inquiry->projects->firstWhere('id', $projects->first())?->name : "For {$projects->count()} projects",
                },
                'rows' => [
                    ['Released', $total > 0 ? StockItem::number($done).' of '.self::amount([$total, $unit]) : 'None'],
                    ['Left', $left <= 0.001 ? 'None' : self::amount([$left, $unit])],
                    ['Preorders waiting', $preorders->isEmpty() ? 'None' : (string) $preorders->count()],
                    ...($extra === [] ? [] : [['To take back', self::amount([(float) count($extra), 'material'])]]),
                ],
                'facts' => [
                    ['Target date', $inquiry->target_date?->format('M j, Y') ?? 'Not set'],
                    ...$jobOrder,
                    ...($preorders->isEmpty() ? [] : [['Preorder expected', $expected?->format('M j, Y') ?? 'Not set']]),
                ],
            ],
        ];
    }

    /**
     * The released materials the order needs no more, by name.
     *
     * @param  array<int, float>  $out
     * @return list<string>
     */
    private static function extraNames(Inquiry $inquiry, array $out): array
    {
        $items = $inquiry->projects->flatMap->items->keyBy('id');
        $stone = array_map(fn (int $id): string => $items[$id]->product->name, array_keys(MaterialReleaseService::extraStone($inquiry)));
        $supplies = $inquiry->projects->flatMap->supplies->filter(fn (ProjectSupply $supply): bool => ($out[$supply->id] ?? 0) - $supply->stillNeeded() > 0.001)
            ->map(fn (ProjectSupply $supply): string => $supply->product->name)->values()->all();

        return [...$stone, ...$supplies];
    }

    /**
     * What these lines are counted in: slabs, or pieces with returned furniture among them.
     *
     * @param  Collection<int, covariant array{item: InquiryItem, ...}>  $lines
     */
    private static function noun(Collection $lines): string
    {
        return $lines->every(fn (array $row): bool => $row['item']->product->type === ProductType::Stone) ? 'slab' : 'piece';
    }

    /**
     * "3 slabs".
     *
     * @param  array{float, string}  $of
     */
    private static function amount(array $of): string
    {
        return StockItem::number($of[0]).' '.str($of[1])->plural((int) ceil($of[0]));
    }

    /** How far its target date is: "60 days", "Today" or "3 days late". */
    private static function days(Inquiry $inquiry): ?string
    {
        if ($inquiry->target_date === null) {
            return null;
        }

        $days = (int) today()->diffInDays($inquiry->target_date->startOfDay());

        return match (true) {
            $days === 0 => 'Today',
            $days < 0 => abs($days).' '.str('day')->plural(abs($days)).' late',
            default => "{$days} ".str('day')->plural($days),
        };
    }

    /** @return array<string, mixed> */
    public static function order(Inquiry $inquiry): array
    {
        $lines = MaterialReleaseService::lines($inquiry);
        $releasedSupplies = MaterialReleaseService::suppliesReleased($inquiry);
        $supplies = $inquiry->projects->flatMap(fn (InquiryProject $project): Collection => $project->neededSupplies());
        $itemIds = $inquiry->projects->flatMap->items->pluck('id')->all();
        $extra = MaterialReleaseService::extraStone($inquiry);
        $removed = $inquiry->projects->flatMap->items->whereIn('id', array_keys($extra))->whereNotIn('id', $lines->pluck('item.id'));
        $held = collect(StockLevels::forInquiryItems($itemIds));
        $stock = StockItem::query()->with(['product', 'finish'])->whereKey($held->pluck('stock_item_id'))->get()->keyBy('id');
        $releases = StockMovement::query()->with('user')->where('type', StockMovementType::Released)->whereIn('inquiry_item_id', $itemIds)
            ->orderBy('moved_at')->get()->groupBy(fn (StockMovement $movement): string => $movement->inquiry_item_id.':'.$movement->stock_item_id);
        $inStock = self::suppliesInStock($supplies->pluck('product_id')->unique()->values()->all());
        $short = self::shortSupplies($supplies, $releasedSupplies, $inStock);
        $suppliesOut = StockMovement::query()->with('user')->where('type', StockMovementType::Released)->whereIn('project_supply_id', $inquiry->projects->flatMap->supplies->pluck('id'))
            ->orderBy('moved_at')->get()->keyBy('project_supply_id');
        $outstanding = MaterialReleaseService::outstanding($inquiry);
        $blocker = MaterialReleaseService::blocker($inquiry);
        $summary = self::summary($inquiry);
        $days = self::days($inquiry);
        $done = $lines->filter(fn (array $row): bool => self::isDone($row))->count()
            + $supplies->filter(fn (ProjectSupply $supply): bool => $supply->stillNeeded() - ($releasedSupplies[$supply->id] ?? 0) <= 0.001)->count();

        $projects = $inquiry->projects->map(fn (InquiryProject $project): array => [
            'id' => $project->id,
            'name' => $project->name,
            'service' => $project->service->name,
            'lines' => [
                ...$lines->where('project.id', $project->id)
                    ->map(fn (array $row): array => self::line($row, $held->where('inquiry_item_id', $row['item']->id), $stock, $releases, $extra[$row['item']->id] ?? 0))->values()->all(),
                // Stone a revision took out stays here until all of it is back.
                ...$removed->where('inquiry_project_id', $project->id)
                    ->map(fn (InquiryItem $item): array => self::removedLine($item, $held->where('inquiry_item_id', $item->id), $stock, $releases, $extra[$item->id]))->values()->all(),
            ],
            // One removed from the list stays here until all of it is back.
            'supplies' => $project->supplies->filter(fn (ProjectSupply $supply): bool => $supply->isNeeded() || ($releasedSupplies[$supply->id] ?? 0) > 0)->map(fn (ProjectSupply $supply): array => [
                'id' => $supply->id,
                'product_id' => $supply->product_id,
                'name' => $supply->product->name,
                'need' => StockItem::number((float) $supply->quantity),
                'released' => StockItem::number($releasedSupplies[$supply->id] ?? 0),
                'left' => round(max(0, $supply->stillNeeded() - ($releasedSupplies[$supply->id] ?? 0)), 2),
                'extra' => round(max(0, ($releasedSupplies[$supply->id] ?? 0) - $supply->stillNeeded()), 2),
                'out' => round($releasedSupplies[$supply->id] ?? 0, 2),
                'in_stock' => round($inStock[$supply->product_id] ?? 0, 2),
                'short' => $short[$supply->id] ?? 0,
                'state' => self::supplyState($supply, $releasedSupplies[$supply->id] ?? 0, $short[$supply->id] ?? 0),
                'added_by' => $supply->addedBy->name,
                'added' => LocalTime::shortDay($supply->created_at),
                'released_by' => ($last = $suppliesOut->get($supply->id)) === null ? null : "Released by {$last->user?->name}, ".LocalTime::shortDay($last->moved_at).', '.LocalTime::clock($last->moved_at),
            ])->values()->all(),
        ])->filter(fn (array $project): bool => $project['lines'] !== [] || $project['supplies'] !== [])->values()->all();

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'kind' => $summary['kind'],
            'heading' => $summary['heading'],
            'box' => $summary['box'],
            'days' => match (true) {
                $days === null => null,
                $days === 'Today' => 'Target today',
                str_ends_with($days, 'late') => $days,
                default => "{$days} to target",
            },
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'job_order' => $inquiry->jobOrder === null ? null : [
                'number' => $inquiry->jobOrder->number,
                'file' => $inquiry->jobOrder->file === null ? null : JobOrderPresenter::file($inquiry->jobOrder->file),
            ],
            'blocker' => $blocker,
            'can_release' => $blocker === null && collect($projects)->contains(fn (array $project): bool => collect($project['lines'])->contains(fn (array $line): bool => $line['left'] > 0 && $line['options'] !== [] && ($line['preorders'] === [] || in_array(true, array_column($line['options'], 'held'), true)))
                || collect($project['supplies'])->contains(fn (array $supply): bool => $supply['left'] > 0 && $supply['short'] <= 0)),
            'outstanding' => $outstanding,
            'can_arrive' => ! in_array($inquiry->status, [InquiryStatus::Cancelled, InquiryStatus::ForRefund, InquiryStatus::Completed], true),
            'can_correct' => MaterialReleaseService::reached($inquiry) && MaterialReleaseService::stopped($inquiry) === null,
            // Tools and leftovers come back after the work is done too.
            'can_take_back' => MaterialReleaseService::reached($inquiry),
            'can_confirm' => $blocker === null && MaterialReleaseService::isPreparing($inquiry) && $outstanding === [],
            'progress' => ['done' => $done, 'total' => $lines->count() + $supplies->count()],
            'projects' => $projects,
        ];
    }

    /**
     * @param  Collection<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}>  $held
     * @param  Collection<int, StockItem>  $stock
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, StockMovement>>  $releases
     * @param  array{item: InquiryItem, line: QuotationItem, project: InquiryProject, kind: string, need: float, reserved: float, released: float, waiting: Collection<int, Preorder>}  $row
     * @return array<string, mixed>
     */
    private static function line(array $row, Collection $held, Collection $stock, Collection $releases, float $extra): array
    {
        $item = $row['item'];
        $line = $row['line'];
        $left = round(max(0, $row['need'] - $row['released']), 2);
        $mine = $held->where('reserved', '>', 0)->pluck('stock_item_id')->all();
        $spare = $row['kind'] === 'furniture' ? collect() : StockService::candidates($item, $line, $row['kind'] === 'quantity');
        $candidates = $row['waiting']->isNotEmpty() && $left > 0 && $mine === [] ? collect() : $spare;
        $options = StockItem::query()->with(['finish', 'product'])
            ->whereKey([...$candidates->keys()->all(), ...$mine])->get()
            // What it holds first, then the best fit.
            ->sortBy(fn (StockItem $one): int => in_array($one->id, $mine, true) ? -1 : (int) $candidates->keys()->search($one->id))->values();
        $quantity = QuotationPresenter::input($line->quantity).' '.$line->unit->value;

        return [
            'item_id' => $item->id,
            'name' => $item->product->name,
            'details' => $item->details(),
            'photo' => $item->product->images->first()?->file->url(),
            'kind' => $row['kind'],
            'returned' => self::isReturned($item),
            'need' => match ($row['kind']) {
                'slab' => self::amount([$row['need'], StockItem::noun($item->product)]).($item->product->type === ProductType::Stone && $line->unit !== QuotationUnit::Piece ? ", {$quantity}" : ''),
                default => $quantity,
            },
            'unit' => $line->unit->value,
            'left' => $left,
            'extra' => $extra,
            'spare' => round((float) $spare->sum(), 2),
            'surplus' => round($row['released'] + $row['reserved'] + (float) $row['waiting']->sum('quantity') - $row['need'], 2),
            'state' => match (true) {
                self::isDone($row) => ['label' => $row['kind'] === 'furniture' ? 'Made by Regray' : 'Released', 'tone' => $row['kind'] === 'furniture' ? 'slate' : 'green'],
                $row['waiting']->isNotEmpty() => ['label' => 'Preorder', 'tone' => 'violet'],
                $row['released'] > 0 => ['label' => StockItem::number($row['released']).' of '.StockItem::number($row['need']).' released', 'tone' => 'blue'],
                $options->isEmpty() => ['label' => 'Not in stock', 'tone' => 'rose'],
                default => ['label' => 'To release', 'tone' => 'amber'],
            },
            'released' => self::released($item, $held, $stock, $releases),
            'options' => $options->map(fn (StockItem $one): array => [
                'id' => $one->id,
                'label' => $one->isPiece() ? $one->title() : ($one->finish->name ?? $one->product->name),
                'size' => $one->size(),
                'finish' => $one->finish?->name,
                'held' => in_array($one->id, $mine, true),
                'available' => round(($candidates[$one->id] ?? 0) + (float) $held->where('stock_item_id', $one->id)->sum('reserved'), 2),
            ])->all(),
            'preorders' => $row['waiting']->map(fn (Preorder $preorder): array => self::preorder($preorder, $item, $row['kind'] === 'quantity' ? $line->unit->value : null))->values()->all(),
        ];
    }

    /**
     * What went out of a line, per slab or stock row.
     *
     * @param  Collection<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}>  $held
     * @param  Collection<int, StockItem>  $stock
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, StockMovement>>  $releases
     * @return array<int, array<string, mixed>>
     */
    private static function released(InquiryItem $item, Collection $held, Collection $stock, Collection $releases): array
    {
        return $held->where('released', '>', 0)->map(function (array $one) use ($stock, $releases, $item): array {
            $slab = $stock[$one['stock_item_id']];
            $last = $releases->get($item->id.':'.$slab->id)?->last();

            return [
                'stock_item_id' => $slab->id,
                'label' => $slab->title(),
                'amount' => $slab->isPiece() ? null : StockItem::number($one['released']).($slab->unit === null ? '' : " {$slab->unit->value}"),
                'by' => $last?->user?->name,
                'when' => $last === null ? null : LocalTime::shortDay($last->moved_at).', '.LocalTime::clock($last->moved_at),
                'max' => round($one['released'], 2),
            ];
        })->values()->all();
    }

    /**
     * Released stone that is no longer on the order.
     *
     * @param  Collection<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}>  $held
     * @param  Collection<int, StockItem>  $stock
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, StockMovement>>  $releases
     * @return array<string, mixed>
     */
    private static function removedLine(InquiryItem $item, Collection $held, Collection $stock, Collection $releases, float $extra): array
    {
        return [
            'item_id' => $item->id,
            'name' => $item->product->name,
            'details' => $item->details(),
            'photo' => $item->product->images->first()?->file->url(),
            'kind' => $stock->get($held->first()['stock_item_id'] ?? 0)?->unit === null ? 'slab' : 'quantity',
            'returned' => self::isReturned($item),
            'need' => 'Not in the order now',
            'unit' => $stock->get($held->first()['stock_item_id'] ?? 0)?->unit->value ?? 'slab',
            'left' => 0,
            'extra' => $extra,
            'spare' => 0,
            'surplus' => $extra,
            'state' => ['label' => 'Take back', 'tone' => 'amber'],
            'released' => self::released($item, $held, $stock, $releases),
            'options' => [],
            'preorders' => [],
        ];
    }

    /** Furniture that came back from an order. */
    private static function isReturned(InquiryItem $item): bool
    {
        return $item->product->type === ProductType::Furniture && StockItem::isPieceProduct($item->product);
    }

    /** @param  array{kind: string, need: float, released: float, waiting: Collection<int, Preorder>}  $row */
    private static function isDone(array $row): bool
    {
        return $row['kind'] === 'furniture' || $row['need'] - $row['released'] <= 0.001;
    }

    /**
     * One that has not arrived, with what its arrival form starts with.
     *
     * @return array<string, mixed>
     */
    private static function preorder(Preorder $preorder, InquiryItem $item, ?string $unit): array
    {
        $size = $item->sizeInMetres();

        return [
            'id' => $preorder->id,
            'expected' => $preorder->expected_at?->format('M j, Y'),
            'expected_value' => $preorder->expected_at?->format('Y-m-d'),
            'late' => $preorder->isLate(),
            'quantity' => $unit === null ? self::amount([(float) $preorder->quantity, 'slab']) : StockItem::number((float) $preorder->quantity)." {$unit}",
            'count' => $unit === null ? max(1, (int) round((float) $preorder->quantity)) : 1,
            'width' => $size === null ? '' : StockItem::number($size['width']),
            'length' => $size === null ? '' : StockItem::number($size['length']),
            'thickness' => $item->thicknessMm() === null ? '' : StockItem::number($item->thicknessMm()),
        ];
    }

    /**
     * What came out to a cancelled order and can be checked back in.
     *
     * @return array<string, mixed>
     */
    public static function returns(Inquiry $inquiry): array
    {
        $items = $inquiry->projects->flatMap->items->keyBy('id');
        $out = collect(StockLevels::forInquiryItems($items->keys()->all()))->where('released', '>', 0);
        $stock = StockItem::query()->with('product')->whereKey($out->pluck('stock_item_id'))->get()->keyBy('id');
        $last = StockMovement::query()->where('type', StockMovementType::Released)->whereIn('inquiry_item_id', $items->keys())
            ->get()->keyBy(fn (StockMovement $movement): string => $movement->inquiry_item_id.':'.$movement->stock_item_id);
        $supplies = MaterialReleaseService::suppliesReleased($inquiry);
        $refund = MaterialReleaseService::refundOf($inquiry);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'waiting' => MaterialReleaseService::returnsWaiting($inquiry),
            'refund_paid' => $refund?->isPaid() ?? false,
            'reason' => $refund?->reason,
            'stone' => $out->map(function (array $row) use ($inquiry, $items, $stock, $last): array {
                $item = $items[$row['inquiry_item_id']];
                $slab = $stock[$row['stock_item_id']];
                $released = $last->get($row['inquiry_item_id'].':'.$row['stock_item_id']);

                return [
                    'key' => $row['inquiry_item_id'].':'.$row['stock_item_id'],
                    'inquiry_item_id' => $row['inquiry_item_id'],
                    'stock_item_id' => $row['stock_item_id'],
                    'name' => $slab->title(),
                    'project' => $inquiry->projects->firstWhere('id', $item->inquiry_project_id)?->name,
                    'released' => $released === null ? null : LocalTime::shortDay($released->moved_at),
                    'is_slab' => $slab->isPiece(),
                    'max' => round($row['released'], 2),
                    'unit' => $slab->unit?->value,
                ];
            })->values()->all(),
            'supplies' => $inquiry->projects->flatMap->supplies->filter(fn (ProjectSupply $supply): bool => ($supplies[$supply->id] ?? 0) > 0)
                ->map(fn (ProjectSupply $supply): array => [
                    'id' => $supply->id,
                    'name' => $supply->product->name,
                    'project' => $inquiry->projects->firstWhere('id', $supply->inquiry_project_id)?->name,
                    'max' => round($supplies[$supply->id] ?? 0, 2),
                ])->values()->all(),
        ];
    }

    /**
     * What is missing of each supply. It goes out whole, so each one the stock
     * covers takes its share first, and the others get what is left.
     *
     * @param  Collection<int, ProjectSupply>  $supplies
     * @param  array<int, float>  $out
     * @param  array<int, float>  $inStock
     * @return array<int, float>
     */
    private static function shortSupplies(Collection $supplies, array $out, array $inStock): array
    {
        $short = [];

        foreach ([true, false] as $isCovered) {
            foreach ($supplies as $supply) {
                $left = max(0, $supply->stillNeeded() - ($out[$supply->id] ?? 0));
                $stock = $inStock[$supply->product_id] ?? 0;

                if (! isset($short[$supply->id]) && $isCovered === ($left <= $stock + 0.001)) {
                    $short[$supply->id] = round($isCovered ? 0 : $left - $stock, 2);
                    $inStock[$supply->product_id] = max(0, $stock - $left);
                }
            }
        }

        return $short;
    }

    /** @return array{label: string, tone: string} */
    private static function supplyState(ProjectSupply $supply, float $out, float $short): array
    {
        $extra = $out - $supply->stillNeeded();

        return match (true) {
            $extra > 0.001 => ['label' => StockItem::number(round($extra, 2)).' to take back', 'tone' => 'amber'],
            $extra >= -0.001 => $out > 0 ? ['label' => 'Released', 'tone' => 'green'] : ['label' => 'Came back', 'tone' => 'slate'],
            $short > 0 => ['label' => StockItem::number($short).' short', 'tone' => 'rose'],
            default => ['label' => 'To release', 'tone' => 'amber'],
        };
    }

    /**
     * What is available of each supply, across its rows.
     *
     * @param  array<int, int>  $products
     * @return array<int, float>
     */
    public static function suppliesInStock(array $products): array
    {
        if ($products === []) {
            return [];
        }

        return StockLevels::items()->whereIn('stock_items.product_id', $products)->get()
            ->groupBy('product_id')
            ->map(fn (Collection $rows): float => (float) $rows->sum(fn (StockItem $row): float => (float) $row->getAttribute('available')))
            ->all();
    }
}
