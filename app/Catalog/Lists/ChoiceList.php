<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Catalog\Offered;
use App\Enums\ChoiceKind;
use App\Enums\SizeKind;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The choices questions pick from, each written once, such as Round or "Not
 * sure yet, advise me". With no services it is offered for every service
 * that asks a question listing it.
 *
 * @extends CatalogListDefinition<Choice>
 */
class ChoiceList extends CatalogListDefinition
{
    public bool $isOnForm = true;

    public bool $canSwitchOff = false;

    public bool $hasOrder = true;

    public ?string $slugColumn = 'slug';

    public ?string $imageColumn = 'image_file_id';

    public string $folder = 'question-choices';

    /** What each kind is called. An ordinary choice has none. */
    public const array KINDS = ['' => 'Ordinary', 'custom' => 'Custom', 'advisory' => 'Advise me', 'stone' => 'Same as stone'];

    private const array SIZES = ['width_length' => 'Width x length', 'diameter' => 'Diameter', '' => 'Not asked'];

    public function title(): string
    {
        return 'Choices';
    }

    public function singular(): string
    {
        return 'choice';
    }

    public function subtitle(): string
    {
        return 'The answers clients pick from. One choice can be used by several questions.';
    }

    public function model(): string
    {
        return Choice::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search, ['name', 'description'])
            ->with(['image', 'services:id,name,archived_at', 'options' => fn ($options) => $options->whereNull('archived_at')->whereHas('question', fn (Builder $question) => $question->whereNull('archived_at'))->with('question.options.choice')])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Type', 'Used by'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 100],
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'max' => 255],
            ['name' => 'kind', 'label' => 'Type', 'type' => 'select', 'width' => 'half', 'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::KINDS), self::KINDS)],
            ['name' => 'size_kind', 'label' => 'Its size is asked as', 'type' => 'select', 'width' => 'half', 'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::SIZES), self::SIZES)],
            ['name' => 'image', 'label' => 'Picture', 'type' => 'image'],
            ['name' => 'services', 'label' => 'Offered for', 'type' => 'multiselect', 'hint' => 'With none ticked, every service that asks a question listing it offers it.',
                'options' => array_map(fn (array $one): array => ['value' => $one['value'], 'label' => $one['label']], Offered::options(Service::query()->orderBy('name'), fn (Service $service): string => $service->name))],
        ];
    }

    public function rules(?Model $item): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueName($item)],
            'description' => ['nullable', 'string', 'max:255'],
            'kind' => ['nullable', Rule::enum(ChoiceKind::class)],
            'size_kind' => ['nullable', Rule::enum(SizeKind::class)],
            'services' => ['nullable', 'array'],
            'services.*' => ['integer', 'distinct', Rule::exists('services', 'id')->whereNull('archived_at')],
            ...$this->displayRules(),
        ];
    }

    /** A question lists one custom and one "advise me" choice at most, so a listed choice cannot become a second one. */
    public function after(Validator $validator, ?Model $item): void
    {
        $kind = ChoiceKind::tryFrom((string) ($validator->getData()['kind'] ?? ''));

        if ($item === null || ! in_array($kind, [ChoiceKind::Custom, ChoiceKind::Advisory], true) || $item->kind === $kind) {
            return;
        }

        $clash = DetailField::query()->whereNull('archived_at')
            ->whereHas('options', fn (Builder $options) => $options->where('choice_id', $item->id))
            ->whereHas('options.choice', fn (Builder $choices) => $choices->whereKeyNot($item->id)->where('kind', $kind))
            ->value('name');

        if ($clash !== null) {
            $validator->errors()->add('kind', "{$clash} already lists one of this type.");
        }
    }

    public function name(Model $item): string
    {
        return $item->name;
    }

    public function row(Model $item): array
    {
        return [
            'image' => $item->image?->url(),
            'cells' => [
                self::KINDS[$item->kind->value ?? ''],
                self::usedBy($item),
            ],
            'facts' => [
                ...($item->is_active ? [] : [['Status', 'Off. Clients cannot pick it.']]),
                ['Used by', self::usedBy($item)],
                ['Size asked as', self::SIZES[$item->size_kind->value ?? '']],
                ['Offered for', $item->services->isEmpty() ? 'Every service' : $item->services->pluck('name')->implode(', ')],
            ],
            'values' => [
                'name' => $item->name,
                'description' => (string) $item->description,
                'kind' => $item->kind->value ?? '',
                'size_kind' => $item->size_kind->value ?? '',
                'services' => $item->services->whereNull('archived_at')->values()->map(fn (Service $service): string => (string) $service->id)->all(),
                'sort_order' => (string) $item->sort_order,
            ],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->fill([
            'name' => (string) self::text($data, 'name'),
            'description' => self::text($data, 'description'),
            'kind' => ChoiceKind::tryFrom((string) ($data['kind'] ?? '')),
            'size_kind' => SizeKind::tryFrom((string) ($data['size_kind'] ?? '')),
        ]);
        $this->fillDisplay($item, $data);
    }

    public function sync(Model $item, array $data): void
    {
        // An archived service keeps its choices, for when it is restored.
        $item->services()->sync([...self::ids($data, 'services'), ...$item->services()->whereNotNull('services.archived_at')->pluck('services.id')->all()]);
        $item->unsetRelation('services');
    }

    /** A question keeps two choices at least. */
    public function usage(Model $item): ?string
    {
        $short = $item->options->first(fn (DetailFieldOption $option): bool => $option->question->options
            ->filter(fn (DetailFieldOption $other): bool => $other->choice_id !== $item->id && $other->choice->archived_at === null)->count() < 2);

        return $short === null ? null : "{$short->question->name} would have only one choice left";
    }

    public function filters(): array
    {
        return [['key' => 'kind', 'label' => 'Type', 'all' => 'All types', 'options' => array_map(
            fn (string $value, string $label): array => ['value' => $value === '' ? 'ordinary' : $value, 'label' => $label], array_keys(self::KINDS), self::KINDS,
        )]];
    }

    /** Clients pick from it in its order, which the page does not show. */
    public function sorts(): array
    {
        return [];
    }

    public function restoreText(): string
    {
        return 'It returns to this page, and clients can pick it again where it is offered.';
    }

    protected function filter(Builder $query, array $filters): void
    {
        $kind = $filters['kind'] ?? null;
        $query->when($kind === 'ordinary', fn (Builder $query) => $query->whereNull('kind'))
            ->when($kind !== null && $kind !== 'ordinary', fn (Builder $query) => $query->where('kind', $kind))
            ->when(($filters['status'] ?? null) === 'used', fn (Builder $query) => $query->whereHas('options', fn (Builder $options) => $options->whereNull('archived_at')
                ->whereHas('question', fn (Builder $question) => $question->whereNull('archived_at'))));
    }

    protected function about(Model $item): string
    {
        return self::KINDS[$item->kind->value ?? ''].' choice';
    }

    protected function archiveText(Model $item): string
    {
        $questions = $item->options->count();

        return ($questions === 0 ? 'No question offers it.' : self::usedBy($item).($questions === 1 ? ' no longer offers it.' : ' no longer offer it.')).' Answers already given stay.';
    }

    /** The question that offers it, or how many do. */
    private static function usedBy(Choice $item): string
    {
        return match ($item->options->count()) {
            0 => 'No question',
            1 => $item->options->firstOrFail()->question->name,
            default => self::count($item->options->count(), 'question'),
        };
    }

    public function snapshot(Model $item): array
    {
        return [
            'name' => $item->name,
            'description' => $item->description,
            'image_file_id' => $item->image_file_id,
            'kind' => $item->kind,
            'size_kind' => $item->size_kind,
            'services' => $item->services()->orderBy('name')->pluck('name')->implode(', '),
            'sort_order' => $item->sort_order,
            'switched_on' => $item->is_active,
        ];
    }
}
