<?php

namespace App\Models;

use App\Enums\AnswerType;
use App\Enums\QuestionScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A question some services ask: on each stone row, such as its finish, or
 * once for the project, such as the shape of a table.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property QuestionScope $scope
 * @property AnswerType $answer_type
 * @property bool $allows_custom
 * @property string|null $custom_label
 * @property string|null $custom_hint
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property-read Collection<int, DetailFieldOption> $options
 * @property-read Collection<int, DetailFieldSuggestion> $suggestions
 */
#[Fillable(['slug', 'name', 'scope', 'answer_type', 'allows_custom', 'custom_label', 'custom_hint', 'sort_order', 'archived_at'])]
class DetailField extends Model
{
    /** The stone-row questions, which are columns of inquiry_items rather than answers. */
    public const string QUANTITY = 'quantity';

    public const string SLAB_SIZE = 'slab_size';

    public const string THICKNESS = 'thickness';

    public const string EDGE_PROFILE = 'edge_profile';

    public const string FINISH = 'finish';

    /** The question whose answer decides how a table's size is asked. */
    public const string TABLE_SHAPE = 'table_shape';

    /** The furniture size question a table shape measures. */
    public const string SIZE = 'size';

    protected function casts(): array
    {
        return ['answer_type' => AnswerType::class, 'scope' => QuestionScope::class, 'allows_custom' => 'boolean', 'archived_at' => 'datetime'];
    }

    /**
     * The choices it lists, not taken off it.
     *
     * @return HasMany<DetailFieldOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(DetailFieldOption::class)->whereNull('archived_at')->orderBy('sort_order');
    }

    /**
     * Every choice it has listed, also the ones taken off it.
     *
     * @return HasMany<DetailFieldOption, $this>
     */
    public function allOptions(): HasMany
    {
        return $this->hasMany(DetailFieldOption::class)->orderBy('sort_order');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_detail_fields');
    }

    /** @return HasMany<DetailFieldSuggestion, $this> */
    public function suggestions(): HasMany
    {
        return $this->hasMany(DetailFieldSuggestion::class)->orderBy('sort_order');
    }
}
