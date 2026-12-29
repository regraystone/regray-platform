<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Catalog\Offered;
use App\Enums\AnswerType;
use App\Enums\ChoiceKind;
use App\Enums\QuestionScope;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\DetailFieldSuggestion;
use App\Models\Furniture;
use App\Models\InquiryAnswer;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The questions a service can ask, such as "How many seaters?". Which
 * services ask one, in what order and whether it must be answered, is set on
 * each service.
 *
 * A stone-row question has a column of its own on each stone row, so those
 * stay the seeded five and a new question is answered for the project. What
 * kind of answer a question takes stays once it is added, since its answers
 * are kept by kind. A choice taken off a question that an answer picked is
 * archived on it, so the answer keeps it.
 *
 * @extends CatalogListDefinition<DetailField>
 */
class QuestionList extends CatalogListDefinition
{
    public bool $hasSwitch = false;

    public bool $isOnForm = true;

    public ?string $slugColumn = 'slug';

    public string $slugSeparator = '_';

    public const array ANSWER_TYPES = ['choice' => 'Choice', 'number' => 'Number', 'text' => 'Text', 'boolean' => 'Yes or no'];

    private const array SCOPES = ['project' => 'For the project', 'stone' => 'On each stone'];

    /** Questions the inquiry form reads by name, so they stay. */
    private const array NEEDED = [DetailField::TABLE_SHAPE, DetailField::SIZE];

    private const array FREE = ['field' => 'answer_type', 'in' => ['number', 'text']];

    public function title(): string
    {
        return 'Questions';
    }

    public function singular(): string
    {
        return 'question';
    }

    public function subtitle(): string
    {
        return 'What a service can ask, about the project or about each stone.';
    }

    public function model(): string
    {
        return DetailField::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->with(['options.choice', 'suggestions'])
            ->withCount(['services' => fn (Builder $services) => $services->whereNull('services.archived_at')])
            ->orderBy('sort_order')->orderBy('id');
    }

    public function columns(): array
    {
        return ['Answer', 'Asked', 'Services'];
    }

    public function fields(): array
    {
        $options = fn (array $labels): array => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($labels), $labels);

        return [
            ['name' => 'name', 'label' => 'Question', 'type' => 'text', 'required' => true, 'max' => 150],
            ['name' => 'scope', 'label' => 'Asked', 'type' => 'select', 'width' => 'half', 'options' => $options(self::SCOPES), 'locked' => true, 'default' => 'project'],
            ['name' => 'answer_type', 'label' => 'Answer', 'type' => 'select', 'width' => 'half', 'required' => true, 'options' => $options(self::ANSWER_TYPES)],
            ['name' => 'choices', 'label' => 'Choices it offers', 'type' => 'multiselect', 'split' => true, 'showWhen' => ['field' => 'answer_type', 'in' => ['choice']],
                'link' => ['label' => 'Edit the choices themselves', 'list' => 'choices'],
                'options' => Offered::options(Choice::query()->orderBy('sort_order')->orderBy('name'), fn (Choice $choice): string => $choice->name)],
            ['name' => 'suggestions', 'label' => 'Suggested answers', 'type' => 'suggestions', 'showWhen' => self::FREE,
                'hint' => 'Shown beside the box for the client to pick, such as 12 with the note 1.2m x 2.8m.'],
            ['name' => 'custom_label', 'label' => 'What the own answer reads', 'type' => 'text', 'max' => 50, 'showWhen' => self::FREE, 'hint' => 'Such as Custom size. Left empty, it reads Other.'],
            ['name' => 'custom_hint', 'label' => 'Line under the question', 'type' => 'text', 'max' => 150, 'showWhen' => self::FREE],
        ];
    }

    public function rules(?Model $item): array
    {
        return [
            'name' => ['required', 'string', 'max:150', $this->uniqueName($item)],
            'answer_type' => $item === null ? ['required', Rule::enum(AnswerType::class)] : ['nullable'],
            'choices' => ['nullable', 'array', 'max:30'],
            'choices.*' => ['integer', 'distinct', Rule::exists('choices', 'id')->whereNull('archived_at')],
            'suggestions' => ['nullable', 'array', 'max:20'],
            'suggestions.*.value' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'suggestions.*.note' => ['nullable', 'string', 'max:100'],
            'custom_label' => ['nullable', 'string', 'max:50'],
            'custom_hint' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Write the question.',
            'answer_type.required' => 'Choose the answer type.',
            'suggestions.*.value.required' => 'Write the answer, or remove the row.',
            'suggestions.*.value.distinct' => 'This answer is already listed.',
        ];
    }

    /** A choice question lists two choices at least, with one custom and one "advise me" choice at most. */
    public function after(Validator $validator, ?Model $item): void
    {
        $data = $validator->getData();
        $type = $item->answer_type ?? AnswerType::tryFrom((string) ($data['answer_type'] ?? ''));

        if ($type === AnswerType::Number) {
            foreach ((array) ($data['suggestions'] ?? []) as $index => $suggestion) {
                if (is_array($suggestion) && ! is_numeric($suggestion['value'] ?? null)) {
                    $validator->errors()->add("suggestions.{$index}.value", 'A number question’s answers are numbers, such as 4.');
                }
            }
        }

        if ($type !== AnswerType::Choice || ($item !== null && ! $this->hasOwnChoices($item)) || $validator->errors()->has('choices.*')) {
            return;
        }

        $ids = self::ids($data, 'choices');

        if (count($ids) < 2) {
            $validator->errors()->add('choices', 'List two choices at least.');

            return;
        }

        $kinds = Choice::query()->whereIn('id', $ids)->pluck('kind');

        foreach ([[ChoiceKind::Custom, 'custom'], [ChoiceKind::Advisory, '“advise me”']] as [$kind, $label]) {
            if ($kinds->filter(fn (?ChoiceKind $one): bool => $one === $kind)->count() > 1) {
                $validator->errors()->add('choices', "List one {$label} choice at most.");
            }
        }
    }

    public function name(Model $item): string
    {
        return $item->name;
    }

    public function row(Model $item): array
    {
        $isFree = in_array($item->answer_type, [AnswerType::Number, AnswerType::Text], true);

        return [
            'cells' => [
                self::ANSWER_TYPES[$item->answer_type->value],
                self::SCOPES[$item->scope->value],
                (string) $item->getAttribute('services_count'),
            ],
            'facts' => [
                ['Answer', self::ANSWER_TYPES[$item->answer_type->value]],
                ...($item->answer_type === AnswerType::Choice && $this->hasOwnChoices($item) ? [['Choices', self::listed($item)->map(fn (DetailFieldOption $option): string => $option->choice->name)->implode(', ') ?: 'None yet']] : []),
                ['Asked by', self::count((int) $item->getAttribute('services_count'), 'service')],
            ],
            'values' => [
                'name' => $item->name,
                'scope' => $item->scope->value,
                'answer_type' => $item->answer_type->value,
                'choices' => self::listed($item)->map(fn (DetailFieldOption $option): string => (string) $option->choice_id)->all(),
                'suggestions' => $item->suggestions->map(fn (DetailFieldSuggestion $suggestion): array => ['value' => $suggestion->value, 'note' => (string) $suggestion->note])->all(),
                'custom_label' => (string) $item->custom_label,
                'custom_hint' => (string) $item->custom_hint,
            ],
            'fixed' => array_values(array_filter([
                'scope',
                'answer_type',
                $this->hasOwnChoices($item) ? null : 'choices',
                // A stone row lists its own stone's sizes and thicknesses.
                $isFree && $item->scope === QuestionScope::Project ? null : 'suggestions',
                // How many pieces is only typed in.
                $item->slug === DetailField::QUANTITY ? 'custom_label' : null,
                $item->slug === DetailField::QUANTITY ? 'custom_hint' : null,
            ])),
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->name = (string) self::text($data, 'name');

        if (! $item->exists) {
            $type = AnswerType::from((string) $data['answer_type']);
            $item->fill([
                'scope' => QuestionScope::Project,
                'answer_type' => $type,
                // A number or text answer takes what the client types; a choice only its choices.
                'allows_custom' => in_array($type, [AnswerType::Number, AnswerType::Text], true),
                'sort_order' => (int) DetailField::query()->max('sort_order') + 1,
            ]);
        }

        if (in_array($item->answer_type, [AnswerType::Number, AnswerType::Text], true) && $item->slug !== DetailField::QUANTITY) {
            $item->custom_label = self::text($data, 'custom_label');
            $item->custom_hint = self::text($data, 'custom_hint');
        }
    }

    public function sync(Model $item, array $data): void
    {
        if ($item->answer_type === AnswerType::Choice && $this->hasOwnChoices($item)) {
            $this->writeChoices($item, self::ids($data, 'choices'));
        }

        if (in_array($item->answer_type, [AnswerType::Number, AnswerType::Text], true) && $item->scope === QuestionScope::Project) {
            $item->suggestions()->delete();

            foreach (array_values((array) ($data['suggestions'] ?? [])) as $order => $suggestion) {
                $item->suggestions()->create([
                    'value' => trim((string) ($suggestion['value'] ?? '')),
                    'note' => self::text((array) $suggestion, 'note'),
                    'sort_order' => $order,
                ]);
            }
        }

        $item->unsetRelations();
    }

    public function usage(Model $item): ?string
    {
        return match (true) {
            $item->scope === QuestionScope::Stone => 'every stone of an inquiry asks it',
            in_array($item->slug, self::NEEDED, true) => 'the inquiry form needs it to ask a table’s size',
            default => null,
        };
    }

    public function filters(): array
    {
        $options = fn (array $labels): array => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($labels), $labels);

        return [
            ['key' => 'asked', 'label' => 'Asked', 'all' => 'Asked anywhere', 'options' => $options(self::SCOPES)],
            ['key' => 'answer', 'label' => 'Answer', 'all' => 'All answers', 'options' => $options(self::ANSWER_TYPES)],
        ];
    }

    public function restoreText(): string
    {
        return 'It returns to this page, and no service asks it until you add it to one.';
    }

    protected function filter(Builder $query, array $filters): void
    {
        $query->when($filters['asked'] ?? null, fn (Builder $query, string $scope) => $query->where('scope', $scope))
            ->when($filters['answer'] ?? null, fn (Builder $query, string $type) => $query->where('answer_type', $type))
            ->when(($filters['status'] ?? null) === 'used', fn (Builder $query) => $query->whereHas('services', fn (Builder $services) => $services->whereNull('services.archived_at')));
    }

    protected function about(Model $item): string
    {
        return $item->scope === QuestionScope::Stone ? 'Asked on each stone' : 'Asked for the project';
    }

    protected function archiveText(Model $item): string
    {
        $services = (int) $item->getAttribute('services_count');

        return ($services === 0 ? 'No service asks it.' : self::count($services, 'service').($services === 1 ? ' stops' : ' stop').' asking it.').' Answers already given stay.';
    }

    /** No service asks it any more, also after it is restored. */
    protected function archiving(Model $item): void
    {
        $item->services()->detach();
    }

    public function snapshot(Model $item): array
    {
        return [
            'name' => $item->name,
            'scope' => $item->scope,
            'answer_type' => $item->answer_type,
            'choices' => $item->options()->with('choice')->get()->map(fn (DetailFieldOption $option): string => $option->choice->name)->implode(', '),
            'suggestions' => $item->suggestions()->get()->map(fn (DetailFieldSuggestion $one): string => $one->value.($one->note === null ? '' : " ({$one->note})"))->implode(', '),
            'custom_label' => $item->custom_label,
            'custom_hint' => $item->custom_hint,
        ];
    }

    /** @return Collection<int, DetailFieldOption> The choices it offers, without the archived ones. */
    private static function listed(DetailField $item): Collection
    {
        return $item->options->filter(fn (DetailFieldOption $option): bool => $option->choice->archived_at === null)->values()->toBase();
    }

    /** A stone row's finish and edge profile are picked from their own lists, not from choices. */
    private function hasOwnChoices(DetailField $item): bool
    {
        return $item->scope === QuestionScope::Project;
    }

    /**
     * Lists these choices on the question, in this order. A choice taken off
     * that an answer or a piece of furniture picked is archived on it; the
     * others are removed.
     *
     * @param  list<int>  $ids
     */
    private function writeChoices(DetailField $item, array $ids): void
    {
        // An archived choice keeps its place, for when it is restored.
        $options = $item->allOptions()->with('choice')->get()->reject(fn (DetailFieldOption $option): bool => $option->choice->archived_at !== null)->keyBy('choice_id');

        foreach ($ids as $order => $choiceId) {
            $option = $options->get($choiceId) ?? new DetailFieldOption(['detail_field_id' => $item->id, 'choice_id' => $choiceId]);
            $option->fill(['sort_order' => $order, 'archived_at' => null])->save();
        }

        foreach ($options->except($ids)->whereNull('archived_at') as $option) {
            $isPicked = InquiryAnswer::query()->where('option_id', $option->id)->exists()
                || Furniture::query()->where('table_shape_option_id', $option->id)->orWhere('table_base_design_option_id', $option->id)->exists();

            $isPicked ? $option->update(['archived_at' => now()]) : $option->delete();
        }
    }
}
