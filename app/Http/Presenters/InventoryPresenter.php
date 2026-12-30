<?php

namespace App\Http\Presenters;

use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Enums\StockState;
use App\Models\AuditLog;
use App\Models\StockItem;
use App\Models\StockItemPhoto;
use App\Models\StockMovement;
use App\Queries\InventoryList;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** The rows of the inventory: stones counted together, returned furniture and materials. */
class InventoryPresenter
{
    /** Reasons the system writes that say no more than the order does. */
    private const array PLAIN = ['Held for ', 'Picked for ', 'Released to ', 'Back from '];

    /** The latest entries a row shows. */
    private const int HISTORY = 50;

    /**
     * Stock that shows as one row. Pieces of different sizes or finishes, as in
     * the row of a whole product, leave that detail to the pieces. Needs what
     * InventoryList::pieces loads.
     *
     * @param  Collection<int, StockItem>  $pieces
     * @param  Collection<int, AuditLog>  $edits
     * @return array<string, mixed>
     */
    public static function row(Collection $pieces, Collection $edits): array
    {
        /** @var StockItem $first */
        $first = $pieces->firstOrFail();
        $product = $first->product;
        $photo = $first->photos->first()?->file;
        $kind = match ($product->type) {
            ProductType::Stone => 'stone',
            ProductType::Furniture => 'furniture',
            ProductType::Supply => 'material',
        };
        $same = fn (callable $of): ?string => $pieces->map($of)->unique()->count() === 1 ? $of($first) : null;
        $size = $same(fn (StockItem $piece): string => (string) $piece->size());
        $finish = $same(fn (StockItem $piece): string => (string) self::finish($piece));
        $isStonePiece = $kind === 'stone' && $first->isPiece();
        $history = Collection::make(self::edited($edits->where('subject_type', $product->getMorphClass()), null))->merge($pieces->flatMap(fn (StockItem $piece): array => self::history($piece, $edits->where('subject_type', $piece->getMorphClass())->where('subject_id', $piece->id), $pieces->count() > 1)));

        return [
            'key' => "{$product->id}-{$first->id}",
            'kind' => $kind,
            'kind_label' => ucfirst($kind),
            'product_id' => $product->id,
            'name' => $product->name,
            'code' => self::codes($pieces),
            'photo' => $photo === null ? $product->images->first()?->file->url() : PrivateFiles::link($photo),
            'details' => match ($kind) {
                'stone' => implode(', ', array_filter([$size, $finish])),
                'furniture' => implode(', ', array_filter([self::condition($first), $first->returnedFrom === null ? null : "from {$first->returnedFrom->reference}"])),
                'material' => self::level($first, 'released') > 0 ? StockItem::number(self::level($first, 'released')).' out' : '',
            },
            'in_stock' => self::onHand($pieces),
            'states' => self::states($pieces),
            'on_website' => $product->is_active,
            'facts' => match ($kind) {
                'stone' => self::facts([
                    'Size' => $size,
                    'Finish' => $isStonePiece && $first->finish === null && $finish !== null ? 'Not finished yet, so it can fill an order for any finish' : $finish,
                    'Stone type' => $product->stone?->stoneType->name,
                    'Brand' => $product->brand?->name,
                    'Origin' => $product->stone?->origin,
                    'In stock' => $pieces->count() > 1 || ! $isStonePiece ? self::onHand($pieces) : null,
                ]),
                'furniture' => self::facts([
                    'Type' => $product->furniture?->furnitureType->name,
                    'Size' => $first->size(),
                    'Condition' => implode('. ', array_filter([self::condition($first), $first->condition_note])),
                    'Returned from' => $first->returnedFrom->reference ?? 'No order in the system',
                ]),
                'material' => self::facts([
                    'In stock' => self::onHand($pieces),
                    'Out on projects' => StockItem::number(self::level($first, 'released')),
                    'Low-stock level' => (string) ($first->variant->low_stock_level ?? 'None'),
                ]),
            },
            'description' => $kind === 'furniture' ? $product->description : null,
            'pieces' => $pieces->map(fn (StockItem $piece): array => self::piece($piece, $edits->where('subject_type', $piece->getMorphClass())->where('subject_id', $piece->id)))->all(),
            'history' => self::newest($history),
            'finishes' => $product->stone === null ? [] : InventoryList::finishes($product->stone->stoneType),
            // The Administrator changes a stone's own details, on the catalog page.
            'edit' => $kind !== 'furniture' ? null : [
                'name' => $product->name,
                'furniture_type_id' => (string) $product->furniture?->furniture_type_id,
                'furniture_type' => (string) $product->furniture?->furnitureType->name,
                'inquiry_id' => (string) $first->returned_inquiry_id,
                'condition' => $first->condition ?? 'good',
                'condition_note' => $first->condition_note ?? '',
                'width' => StockItem::centimetres($first->width),
                'length' => StockItem::centimetres($first->length),
                'height' => StockItem::centimetres($first->height),
                'description' => $product->description ?? '',
            ],
        ];
    }

    /**
     * One stone or returned piece, or the whole of a material.
     *
     * @param  Collection<int, AuditLog>  $edits
     * @return array<string, mixed>
     */
    private static function piece(StockItem $piece, Collection $edits): array
    {
        $available = self::level($piece, 'available');
        $reserved = self::level($piece, 'reserved');
        $released = self::level($piece, 'released');
        $damaged = self::level($piece, 'damaged');
        $input = fn (?string $value): string => $value === null ? '' : StockItem::number($value);
        $holder = $piece->movements->first(fn (StockMovement $movement): bool => $movement->type === StockMovementType::Reserved && (float) $movement->quantity > 0);

        return [
            'id' => $piece->id,
            'label' => $piece->label ?? $piece->product->name,
            'code' => $piece->code,
            'state' => self::states(Collection::make([$piece]))[0],
            'photos' => $piece->photos->map(fn (StockItemPhoto $photo): array => ['id' => $photo->id, 'url' => PrivateFiles::link($photo->file)])->values()->all(),
            'size' => $piece->size(),
            'finish' => $piece->finish?->name,
            'finished' => $piece->finish_id !== null,
            'finish_id' => (string) $piece->finish_id,
            'width' => $input($piece->width),
            'length' => $input($piece->length),
            'thickness' => $input($piece->thickness),
            'unit' => $piece->unit?->value,
            'available' => $available,
            'reserved' => $reserved,
            'on_hand' => round($available + $reserved, 2),
            'released' => $released,
            'damaged' => $damaged,
            'low_level' => $piece->isSupply() ? $piece->variant?->low_stock_level : null,
            'held_for' => $reserved > 0 ? $holder?->inquiryItem?->project->inquiry->reference : null,
            'can_count' => ! $piece->isPiece() || $released <= 0 && $damaged <= 0,
            'can_damage' => $available + $reserved > 0,
            'can_edit' => $piece->isPiece(),
            'history' => self::newest(Collection::make(self::history($piece, $edits, false))),
        ];
    }

    /**
     * The state most of it is in first, then what is in another one: "Available", "1 reserved".
     *
     * @param  Collection<int, StockItem>  $pieces
     * @return non-empty-list<array{label: string, tone: string}>
     */
    private static function states(Collection $pieces): array
    {
        $first = $pieces->firstOrFail();

        if ($first->isSupply()) {
            $left = self::level($first, 'available');
            $level = $first->variant?->low_stock_level;

            return [match (true) {
                $level !== null && $left <= $level => ['label' => 'Low stock', 'tone' => 'amber'],
                $left > 0 => ['label' => StockState::Available->label(), 'tone' => StockState::Available->tone()],
                default => ['label' => 'None left', 'tone' => 'rose'],
            }];
        }

        $unit = $first->unit === null ? '' : " {$first->unit->value}";
        // Stone from when it was counted by its unit cannot be added up with pieces.
        $isMixed = $pieces->unique('unit')->count() > 1;
        $badges = [];

        foreach (StockState::cases() as $state) {
            $count = (float) $pieces->sum(fn (StockItem $piece): float => self::level($piece, $state->value));

            if ($count > 0) {
                $badges[] = ['label' => $badges === [] || $isMixed ? $state->label() : StockItem::number($count).$unit.' '.mb_strtolower($state->label()), 'tone' => $state->tone()];
            }
        }

        return $badges === [] ? [['label' => 'Counted out', 'tone' => 'slate']] : $badges;
    }

    /**
     * "CAL-0001", "CAL-0001, CAL-0002" or "ARA-0001 to ARA-0004".
     *
     * @param  Collection<int, StockItem>  $pieces
     */
    private static function codes(Collection $pieces): ?string
    {
        $codes = $pieces->pluck('code')->filter()->values();
        $number = fn (?string $code): int => (int) Str::afterLast((string) $code, '-');

        return match (true) {
            $codes->isEmpty() => null,
            $codes->count() < 3 => $codes->implode(', '),
            $number($codes->last()) - $number($codes->first()) === $codes->count() - 1 => "{$codes->first()} to {$codes->last()}",
            default => "{$codes->first()} and ".($codes->count() - 1).' more',
        };
    }

    /** @param  Collection<int, StockItem>  $pieces */
    private static function onHand(Collection $pieces): string
    {
        return $pieces->groupBy(fn (StockItem $piece): string => $piece->unit->value ?? '')
            ->map(fn (Collection $some, string $unit): string => trim(StockItem::number((float) $some->sum(fn (StockItem $piece): float => self::level($piece, 'available') + self::level($piece, 'reserved')))." {$unit}"))
            ->implode(', ');
    }

    private static function level(StockItem $piece, string $state): float
    {
        return round((float) $piece->getAttribute($state), 2);
    }

    private static function finish(StockItem $piece): ?string
    {
        return $piece->finish->name ?? ($piece->isPiece() ? 'Not finished yet' : null);
    }

    private static function condition(StockItem $piece): ?string
    {
        return StockItem::CONDITIONS[$piece->condition] ?? null;
    }

    /**
     * @param  array<string, string|null>  $facts
     * @return list<array{string, string}>
     */
    private static function facts(array $facts): array
    {
        $facts = array_filter($facts, fn (?string $value): bool => $value !== null && $value !== '');

        return array_map(null, array_keys($facts), array_values($facts));
    }

    /**
     * @param  Collection<int, AuditLog>  $edits
     * @return list<array{at: int, entry: array{id: string, title: string, text: string|null, by: string|null, when: string}}>
     */
    private static function history(StockItem $piece, Collection $edits, bool $isNamed): array
    {
        $name = $isNamed ? $piece->label : null;

        return [
            // First, so an edit made in the same second as a movement shows above it.
            ...self::edited($edits, $name),
            ...$piece->movements->map(fn (StockMovement $movement): array => self::moved($movement, $piece, $name))->all(),
        ];
    }

    /** @return array{at: int, entry: array{id: string, title: string, text: string|null, by: string|null, when: string}} */
    private static function moved(StockMovement $movement, StockItem $piece, ?string $name): array
    {
        $quantity = (float) $movement->quantity;
        $project = $movement->inquiryItem->project ?? $movement->projectSupply?->project;
        $title = $movement->type === StockMovementType::Reserved && $quantity < 0 ? 'Let go' : $movement->type->label();
        $amount = StockItem::number($movement->type === StockMovementType::Adjusted ? $quantity : abs($quantity)).($piece->unit === null ? '' : " {$piece->unit->value}");
        $isTo = in_array($title, ['Reserved', 'Released'], true);
        $text = array_filter([
            $name === null ? null : "{$name}.",
            blank($movement->reason) || ($project !== null && Str::startsWith($movement->reason, self::PLAIN)) ? null : Str::finish($movement->reason, '.'),
            $project === null ? null : ($isTo ? 'For ' : 'From ')."{$project->name}, {$project->inquiry->reference}.",
        ]);

        return ['at' => (int) $movement->moved_at->getTimestamp(), 'entry' => [
            'id' => "m{$movement->id}",
            'title' => $title.($piece->isPiece() ? '' : ", {$amount}"),
            'text' => $text === [] ? null : implode(' ', $text),
            'by' => $movement->user?->name,
            'when' => LocalTime::shortDay($movement->moved_at).', '.LocalTime::clock($movement->moved_at),
        ]];
    }

    /**
     * @param  Collection<int, AuditLog>  $edits
     * @return list<array{at: int, entry: array{id: string, title: string, text: string|null, by: string|null, when: string}}>
     */
    private static function edited(Collection $edits, ?string $name): array
    {
        return array_values($edits->map(function (AuditLog $log) use ($name): array {
            $changes = array_map(
                fn (array $value): string => $value['label'].' changed'.($value['old'] === null || $value['new'] === null || $value['label'] === 'Description' ? '' : " from {$value['old']} to {$value['new']}").'.',
                array_filter(AuditPresenter::values($log), fn (array $value): bool => $value['label'] !== 'Stock'),
            );

            return ['at' => (int) $log->created_at->getTimestamp(), 'entry' => [
                'id' => "a{$log->id}",
                'title' => 'Edited',
                'text' => implode(' ', array_filter([$name === null ? null : "{$name}.", ...$changes])) ?: null,
                'by' => $log->user?->name,
                'when' => LocalTime::shortDay($log->created_at).', '.LocalTime::clock($log->created_at),
            ]];
        })->all());
    }

    /**
     * @param  Collection<int, array{at: int, entry: array{id: string, title: string, text: string|null, by: string|null, when: string}}>  $entries
     * @return list<array{id: string, title: string, text: string|null, by: string|null, when: string, at: int}>
     */
    private static function newest(Collection $entries): array
    {
        return array_values($entries->sortByDesc('at')->take(self::HISTORY)
            ->map(fn (array $entry): array => [...$entry['entry'], 'at' => $entry['at']])->all());
    }
}
