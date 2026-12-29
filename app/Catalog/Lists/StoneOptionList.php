<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\InquiryItem;
use App\Models\StoneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * Finishes and edge profiles: what a stone type comes in, and what a stone
 * row of an inquiry asks for. An "advise me" one is only a choice on the
 * inquiry form, never shown on a stone's page.
 *
 * @template TModel of Finish|EdgeProfile
 *
 * @extends CatalogListDefinition<TModel>
 */
abstract class StoneOptionList extends CatalogListDefinition
{
    public bool $hasSwitch = true;

    public bool $hasOrder = true;

    public ?string $imageColumn = 'image_file_id';

    /** The stone type's relation that lists it. */
    abstract protected function relation(): string;

    /** The column of inquiry_items that holds it. */
    abstract protected function itemColumn(): string;

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->with('image')
            ->withCount(['stoneTypes' => fn (Builder $types) => $types->whereNull('stone_types.archived_at')])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Kind', 'Stone types', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'group' => 'Identity', 'required' => true, 'max' => 50],
            ['name' => 'image', 'label' => 'Picture', 'type' => 'image', 'group' => 'Images', 'hint' => 'Its card on the inquiry form.'],
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'group' => 'Details', 'max' => 255, 'hint' => 'One or two short sentences the inquiry form shows once it is picked.'],
            ['name' => 'is_advisory', 'label' => 'An “advise me” choice', 'type' => 'switch', 'group' => 'Details', 'hint' => 'For a client who is not sure yet. It is never shown on a stone’s page.'],
            self::orderField(),
            self::activeField('Can be picked', 'When it is off, it stays on the inquiries that have it, but cannot be picked again.'),
        ];
    }

    public function rules(?Model $item): array
    {
        return [
            'name' => ['required', 'string', 'max:50', $this->uniqueName($item)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_advisory' => ['required', 'boolean'],
            ...$this->displayRules(),
        ];
    }

    /** A stone type's page never lists an "advise me" one, so one a stone type lists cannot become one. */
    public function after(Validator $validator, ?Model $item): void
    {
        if ($item === null || ! filter_var($validator->getData()['is_advisory'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $types = $this->typesListing($item);

        if ($types > 0) {
            $validator->errors()->add('is_advisory', self::count($types, 'stone type').' list it. Take it off them first.');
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
            'cells' => [$item->is_advisory ? 'Advise me' : 'Ordinary', self::count((int) $item->getAttribute('stone_types_count'), 'stone type'), (string) $item->sort_order],
            'values' => [
                'name' => $item->name,
                'description' => (string) $item->description,
                'is_advisory' => $item->is_advisory,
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
            'is_advisory' => (bool) ($data['is_advisory'] ?? false),
        ]);
        $this->fillDisplay($item, $data);
    }

    public function usage(Model $item): ?string
    {
        $types = $this->typesListing($item);

        if ($types > 0) {
            return self::count($types, 'stone type').' list it';
        }

        $items = InquiryItem::query()->where($this->itemColumn(), $item->id)->count();

        return $items === 0 ? null : self::count($items, 'stone row').' of inquiries '.($items === 1 ? 'has' : 'have').' it';
    }

    public function snapshot(Model $item): array
    {
        return [
            'name' => $item->name,
            'description' => $item->description,
            'image_file_id' => $item->image_file_id,
            'is_advisory' => $item->is_advisory,
            'sort_order' => $item->sort_order,
            'switched_on' => $item->is_active,
        ];
    }

    /** @param  TModel  $item */
    private function typesListing(Model $item): int
    {
        return StoneType::query()->whereNull('archived_at')->whereHas($this->relation(), fn (Builder $any) => $any->whereKey($item->id))->count();
    }
}
