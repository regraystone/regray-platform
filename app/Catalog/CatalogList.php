<?php

namespace App\Catalog;

use App\Catalog\Lists\ApplicationList;
use App\Catalog\Lists\CareTipList;
use App\Catalog\Lists\ChoiceList;
use App\Catalog\Lists\EdgeProfileList;
use App\Catalog\Lists\FinishList;
use App\Catalog\Lists\FurnitureTypeList;
use App\Catalog\Lists\QuestionList;
use App\Catalog\Lists\ServiceTypeList;
use App\Catalog\Lists\SizeList;
use App\Catalog\Lists\StoneTypeList;
use App\Catalog\Lists\ThicknessList;
use Illuminate\Database\Eloquent\Model;

/**
 * The simple lists of the catalog, one page for all of them: the ones
 * products are made from, under Products, and the ones services are made
 * from, under Services. The value is the page's address.
 */
enum CatalogList: string
{
    case StoneTypes = 'stone-types';
    case Sizes = 'sizes';
    case Thicknesses = 'thicknesses';
    case Finishes = 'finishes';
    case EdgeProfiles = 'edge-profiles';
    case FurnitureTypes = 'furniture-types';
    case Applications = 'applications';
    case CareTips = 'care-tips';
    case ServiceTypes = 'service-types';
    case Questions = 'questions';
    case Choices = 'choices';

    /** The menu it is under: products or services. */
    public function section(): string
    {
        return match ($this) {
            self::ServiceTypes, self::Questions, self::Choices => 'services',
            default => 'products',
        };
    }

    /** @return CatalogListDefinition<covariant Model> */
    public function definition(): CatalogListDefinition
    {
        return app()->make(match ($this) {
            self::StoneTypes => StoneTypeList::class,
            self::Sizes => SizeList::class,
            self::Thicknesses => ThicknessList::class,
            self::Finishes => FinishList::class,
            self::EdgeProfiles => EdgeProfileList::class,
            self::FurnitureTypes => FurnitureTypeList::class,
            self::Applications => ApplicationList::class,
            self::CareTips => CareTipList::class,
            self::ServiceTypes => ServiceTypeList::class,
            self::Questions => QuestionList::class,
            self::Choices => ChoiceList::class,
        });
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $list): string => $list->value, self::cases());
    }
}
