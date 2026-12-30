<?php

namespace App\Services\Catalog;

use App\Catalog\CatalogList;
use App\Enums\ProductType;
use App\Exceptions\ActionBlocked;
use App\Models\Brand;
use App\Models\CareTip;
use App\Models\Choice;
use App\Models\FinishedProject;
use App\Models\Product;
use App\Models\Service;
use App\Models\Size;
use App\Models\Thickness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Brings archived catalog items back, the same way for every page. */
class CatalogRestore
{
    public function __construct(private readonly CatalogAudit $audit) {}

    /** @return list<string> What can be brought back. */
    public static function types(): array
    {
        return ['brand', 'product', 'project', 'service', ...CatalogList::values()];
    }

    /** Brings an item back, still hidden unless it is a choice, and gives back its name. */
    public function restore(string $type, int $id, User $by): string
    {
        return DB::transaction(function () use ($type, $id, $by): string {
            $item = self::archived($type)->lockForUpdate()->find($id);

            if ($item === null) {
                throw new ActionBlocked('This item is not archived any more.');
            }

            $column = self::nameColumn($type);
            $name = $item instanceof Size || $item instanceof Thickness ? $item->label() : (string) $item->getAttribute($column);
            $parent = self::archivedParent($item);

            if ($parent !== null) {
                throw new ActionBlocked("{$name} cannot be brought back: {$parent} is archived. Bring that back first.");
            }

            $namesakes = match (true) {
                $column === null => null,
                $item instanceof Product => ProductCatalog::namesakes($item, $name),
                default => self::model($type)::query()->whereRaw('lower('.$column.') = lower(?)', [$name]),
            };

            if ($namesakes?->whereNull('archived_at')->exists()) {
                throw new ActionBlocked("{$name} cannot be brought back: another item now has this name. Rename that one first.");
            }

            $item->setAttribute('archived_at', null);

            if (array_key_exists('is_active', $item->getAttributes())) {
                // A choice has no switch on its page, so it is offered again right away.
                $item->setAttribute('is_active', $item instanceof Choice);
            }

            $item->save();
            $this->audit->restored($by, $item, $name);

            return $name;
        });
    }

    /** The archived item it belongs to, such as a product's brand, or null when none is. */
    private static function archivedParent(Model $item): ?string
    {
        $parents = match (true) {
            $item instanceof Product => [$item->brand()->first(), $item->stone?->stoneType()->first(), $item->furniture?->furnitureType()->first()],
            $item instanceof Service => [$item->serviceType()->first()],
            default => [],
        };

        foreach ($parents as $parent) {
            if ($parent !== null && $parent->archived_at !== null) {
                return $parent->name;
            }
        }

        return null;
    }

    /** @return Builder<covariant Model> */
    private static function archived(string $type): Builder
    {
        return self::model($type)::query()->whereNotNull('archived_at')
            // Supply's materials are products too, but not of the catalog.
            ->when($type === 'product', fn (Builder $query) => $query->whereIn('type', [ProductType::Stone, ProductType::Furniture]));
    }

    /** @return class-string<Model> */
    private static function model(string $type): string
    {
        return match ($type) {
            'brand' => Brand::class,
            'product' => Product::class,
            'project' => FinishedProject::class,
            'service' => Service::class,
            default => CatalogList::from($type)->definition()->model(),
        };
    }

    /** @return 'name'|'tip'|null Null for a size or thickness, which the database keeps from being listed twice. */
    private static function nameColumn(string $type): ?string
    {
        return match (self::model($type)) {
            Size::class, Thickness::class => null,
            CareTip::class => 'tip',
            default => 'name',
        };
    }
}
