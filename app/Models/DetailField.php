<?php

namespace App\Models;

use App\Enums\AnswerType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question some services ask about a project, such as the shape of a table.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property AnswerType $answer_type
 * @property string|null $hint
 * @property-read Collection<int, DetailFieldOption> $options
 */
#[Fillable(['slug', 'name', 'answer_type', 'hint', 'sort_order'])]
class DetailField extends Model
{
    protected function casts(): array
    {
        return ['answer_type' => AnswerType::class];
    }

    /** @return HasMany<DetailFieldOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(DetailFieldOption::class)->orderBy('sort_order');
    }
}
