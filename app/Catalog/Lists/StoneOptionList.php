<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\InquiryItem;
use App\Models\StockItem;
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
    public bool $hasOrder = true;

    public ?string $imageColumn = 'image_file_id';

    /** Whether a piece in stock has one too. */
    protected bool $isOnPieces = false;

    /** The stone type's relation that lists it. */
    abstract protected function relation(): string;

    /** The column of inquiry_items that holds it. */
    abstract protected function itemColumn(): string;

    public function query(string $search): Builder
    {
        $model = new ($this->model());

        return self::search($this->live(), $search)
            ->with('image')
            ->withCount(['stoneTypes' => fn (Builder $types) => $types->whereNull('stone_types.archived_at')])
            ->addSelect(['items_count' => InquiryItem::query()->selectRaw('count(*)')->whereColumn($this->itemColumn(), $model->qualifyColumn('id'))])
            ->when($this->isOnPieces, fn (Builder $query) => $query->addSelect(['pieces_count' => StockItem::query()->selectRaw('count(*)')->whereColumn($this->itemColumn(), $model->qualifyColumn('id'))]))
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Stone types', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 50],
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'max' => 255, 'hint' => 'Shown to the client under the name.'],
            ['name' => 'image', 'label' => 'Picture', 'type' => 'image', 'width' => 'half'],
            self::orderField(),
            ['name' => 'is_advisory', 'label' => 'This is the “Not sure yet, advise me” choice', 'type' => 'check'],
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
            'cells' => [(string) $item->getAttribute('stone_types_count'), (string) $item->sort_order],
            'facts' => [
                ['Description', $item->description ?: 'None yet'],
                ['Stone types', (string) $item->getAttribute('stone_types_count')],
                ['Order', (string) $item->sort_order],
                ...($item->is_advisory ? [['On the inquiry form', 'The “advise me” choice']] : []),
            ],
            'values' => [
                'name' => $item->name,
                'description' => (string) $item->description,
                'is_advisory' => $item->is_advisory,
                'sort_order' => (string) $item->sort_order,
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

    protected function offText(Model $item): string
    {
        return 'It leaves the stone pages and cannot be picked any more. Inquiries and pieces that have it keep it.';
    }

    public function usage(Model $item): ?string
    {
        $items = (int) $item->getAttribute('items_count');
        $pieces = (int) $item->getAttribute('pieces_count');

        return self::uses((int) $item->getAttribute('stone_types_count'), 'stone type')
            ?? ($items > 0 ? self::count($items, 'stone row').' of inquiries '.($items === 1 ? 'uses' : 'use').' it' : null)
            ?? ($pieces > 0 ? self::count($pieces, 'piece').' in stock '.($pieces === 1 ? 'uses' : 'use').' it' : null);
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
