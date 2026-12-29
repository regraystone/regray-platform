<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Enums\ChoiceKind;
use App\Enums\SizeKind;
use App\Models\Choice;
use App\Models\DetailField;
use App\Models\Furniture;
use App\Models\InquiryAnswer;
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
    public bool $hasSwitch = true;

    public bool $hasOrder = true;

    public ?string $slugColumn = 'slug';

    public ?string $imageColumn = 'image_file_id';

    public string $folder = 'question-choices';

    /** What each kind is called. An ordinary choice has none. */
    public const array KINDS = ['' => 'Ordinary', 'custom' => 'Custom', 'advisory' => 'Advise me', 'stone' => 'Same as stone'];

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
        return 'The choices questions pick from, with their pictures, descriptions and services.';
    }

    public function model(): string
    {
        return Choice::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search, ['name', 'description'])
            ->with(['image', 'services:id,name'])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Kind', 'Offered for', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'group' => 'Identity', 'required' => true, 'max' => 100],
            ['name' => 'image', 'label' => 'Picture', 'type' => 'image', 'group' => 'Images'],
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'group' => 'Details', 'max' => 255],
            ['name' => 'kind', 'label' => 'Kind', 'type' => 'select', 'group' => 'Details', 'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::KINDS), self::KINDS),
                'hint' => 'A custom choice asks the client to describe their own. A question lists one custom and one “advise me” choice at most.'],
            ['name' => 'size_kind', 'label' => 'How a size is asked', 'type' => 'select', 'group' => 'Details', 'options' => [
                ['value' => '', 'label' => 'Not asked'],
                ['value' => SizeKind::Diameter->value, 'label' => 'Diameter'],
                ['value' => SizeKind::WidthLength->value, 'label' => 'Width × length'],
            ], 'hint' => 'For a table shape: how its size is measured.'],
            ['name' => 'services', 'label' => 'Offered for', 'type' => 'multiselect', 'group' => 'Details', 'hint' => 'Left empty, every service that asks a question listing it offers it.',
                'options' => Service::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name'])->map(fn (Service $service): array => ['value' => (string) $service->id, 'label' => $service->name])->all()],
            self::orderField(),
            self::activeField('Can be picked', 'When it is off, it stays on the inquiries that have it, but cannot be picked again.'),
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
            $validator->errors()->add('kind', "{$clash} already lists one of this kind.");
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
                $item->services->isEmpty() ? 'Every service' : $item->services->pluck('name')->implode(', '),
                (string) $item->sort_order,
            ],
            'values' => [
                'name' => $item->name,
                'description' => (string) $item->description,
                'kind' => $item->kind->value ?? '',
                'size_kind' => $item->size_kind->value ?? '',
                'services' => $item->services->map(fn (Service $service): string => (string) $service->id)->all(),
                'sort_order' => (string) $item->sort_order,
                'is_active' => $item->is_active,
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
        $item->services()->sync(self::ids($data, 'services'));
        $item->unsetRelation('services');
    }

    public function usage(Model $item): ?string
    {
        $questions = DetailField::query()->whereNull('archived_at')
            ->whereHas('options', fn (Builder $options) => $options->where('choice_id', $item->id))->count();

        if ($questions > 0) {
            return self::count($questions, 'question').' list it';
        }

        $options = $item->options()->pluck('id');
        $answers = InquiryAnswer::query()->whereIn('option_id', $options)->count();
        $pieces = Furniture::query()->whereIn('table_shape_option_id', $options)->orWhereIn('table_base_design_option_id', $options)->count();

        return match (true) {
            $answers > 0 => self::count($answers, 'inquiry answer').' picked it',
            $pieces > 0 => self::count($pieces, 'piece').' of furniture '.($pieces === 1 ? 'has' : 'have').' it',
            default => null,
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
