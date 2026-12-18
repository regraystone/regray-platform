<?php

namespace App\Models;

use App\Enums\SocialPlatform;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $brand_id
 * @property SocialPlatform $platform
 * @property string $url
 * @property int $sort_order
 */
#[Fillable(['brand_id', 'platform', 'url', 'sort_order'])]
class BrandSocial extends Model
{
    protected function casts(): array
    {
        return ['platform' => SocialPlatform::class];
    }
}
