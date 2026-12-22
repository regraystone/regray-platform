<?php

namespace App\Models;

use App\Enums\AnswerType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The answer to one of the questions a project's service asks: a listed
 * option, or the words or number typed. "1" and "0" are yes and no.
 *
 * @property int $id
 * @property int $inquiry_project_id
 * @property int $detail_field_id
 * @property int|null $option_id
 * @property string|null $value
 * @property-read DetailField $field
 * @property-read DetailFieldOption|null $option
 */
#[Fillable(['inquiry_project_id', 'detail_field_id', 'option_id', 'value'])]
class InquiryAnswer extends Model
{
    /** @return BelongsTo<DetailField, $this> */
    public function field(): BelongsTo
    {
        return $this->belongsTo(DetailField::class, 'detail_field_id');
    }

    /** @return BelongsTo<DetailFieldOption, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(DetailFieldOption::class, 'option_id');
    }

    /** "Round", "Custom shape: an L", "8" or "Yes". */
    public function text(): string
    {
        return match ($this->field->answer_type) {
            AnswerType::Choice => ($this->option->choice->name ?? '').(filled($this->value) ? ": {$this->value}" : ''),
            AnswerType::Boolean => $this->value === '1' ? 'Yes' : 'No',
            default => (string) $this->value,
        };
    }
}
