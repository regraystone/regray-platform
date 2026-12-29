<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\Application;
use App\Models\CareTip;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\Service;
use App\Models\Stone;
use App\Models\StoneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * The kinds of stone, such as Marble, with the finishes, edge profiles,
 * applications and care tips their stones' pages show.
 *
 * @extends CatalogListDefinition<StoneType>
 */
class StoneTypeList extends CatalogListDefinition
{
    public bool $hasSwitch = true;

    public bool $hasOrder = true;

    public ?string $slugColumn = 'slug';

    public ?string $imageColumn = 'image_file_id';

    public string $folder = 'stone-types';

    /** Each list it shows, by its field: the pivot table and its key. */
    private const array LISTS = [
        'finishes' => ['finish_stone_type', 'finish_id'],
        'edge_profiles' => ['edge_profile_stone_type', 'edge_profile_id'],
        'applications' => ['application_stone_type', 'application_id'],
        'care_tips' => ['care_tip_stone_type', 'care_tip_id'],
    ];

    public function title(): string
    {
        return 'Stone types';
    }

    public function singular(): string
    {
        return 'stone type';
    }

    public function subtitle(): string
    {
        return 'The kinds of stone, with the finishes, edge profiles, applications and care tips their stones show.';
    }

    public function model(): string
    {
        return StoneType::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->with(['image', 'finishes', 'edgeProfiles', 'applications', 'careTips'])
            ->withCount(['stones' => fn (Builder $stones) => $stones->whereHas('product', fn (Builder $product) => $product->whereNull('archived_at'))])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Stones', 'On its stones’ pages', 'Order'];
    }

    public function fields(): array
    {
        $options = fn (Builder $query, string $label = 'name'): array => $query->whereNull('archived_at')->get()
            ->map(fn (Model $item): array => ['value' => (string) $item->getKey(), 'label' => (string) $item->getAttribute($label)])->values()->all();

        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'group' => 'Identity', 'required' => true, 'max' => 150],
            ['name' => 'slug', 'label' => 'Slug', 'type' => 'slug', 'group' => 'Identity'],
            ['name' => 'image', 'label' => 'Thumbnail', 'type' => 'image', 'group' => 'Images'],
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'group' => 'Details', 'required' => true, 'max' => 2000, 'hint' => 'A stone of this type without its own description shows this.'],
            ['name' => 'is_backlit', 'label' => 'Can be backlit', 'type' => 'switch', 'group' => 'Details', 'hint' => 'Its stones can be lit from behind, so the inquiry form offers backlighting.'],
            ['name' => 'finishes', 'label' => 'Finishes', 'type' => 'multiselect', 'group' => 'On its stones’ pages', 'options' => $options(Finish::query()->where('is_advisory', false)->orderBy('sort_order')->orderBy('name'))],
            ['name' => 'edge_profiles', 'label' => 'Edge profiles', 'type' => 'multiselect', 'group' => 'On its stones’ pages', 'options' => $options(EdgeProfile::query()->where('is_advisory', false)->orderBy('sort_order')->orderBy('name'))],
            ['name' => 'applications', 'label' => 'Applications', 'type' => 'multiselect', 'group' => 'On its stones’ pages', 'options' => $options(Application::query()->orderBy('name'))],
            ['name' => 'care_tips', 'label' => 'Care tips', 'type' => 'multiselect', 'group' => 'On its stones’ pages', 'options' => $options(CareTip::query()->orderBy('tip'), 'tip')],
            self::orderField(),
            self::activeField('On the website', 'When it is off, a new stone cannot be filed under it.'),
        ];
    }

    public function rules(?Model $item): array
    {
        $listed = ['nullable', 'array', 'max:50'];
        $each = fn (string $table, bool $isStoneOption): array => ['integer', 'distinct', Rule::exists($table, 'id')->whereNull('archived_at')
            ->when($isStoneOption, fn ($rule) => $rule->where('is_advisory', false))];

        return [
            'name' => ['required', 'string', 'max:150', $this->uniqueName($item)],
            'description' => ['required', 'string', 'max:2000'],
            'is_backlit' => ['required', 'boolean'],
            'finishes' => $listed,
            'finishes.*' => $each('finishes', true),
            'edge_profiles' => $listed,
            'edge_profiles.*' => $each('edge_profiles', true),
            'applications' => $listed,
            'applications.*' => $each('applications', false),
            'care_tips' => $listed,
            'care_tips.*' => $each('care_tips', false),
            ...$this->displayRules(),
        ];
    }

    public function messages(): array
    {
        return ['description.required' => 'Describe the stone type.'];
    }

    public function name(Model $item): string
    {
        return $item->name;
    }

    public function row(Model $item): array
    {
        $shown = collect([
            self::count($item->finishes->count(), 'finish', 'finishes'),
            self::count($item->edgeProfiles->count(), 'edge'),
            self::count($item->applications->count(), 'application'),
            self::count($item->careTips->count(), 'tip'),
        ])->implode(', ');

        return [
            'image' => $item->image?->url(),
            'cells' => [self::count((int) $item->getAttribute('stones_count'), 'stone'), $shown, (string) $item->sort_order],
            'values' => [
                'name' => $item->name,
                'slug' => $item->slug,
                'description' => $item->description,
                'is_backlit' => $item->is_backlit,
                'finishes' => $item->finishes->map(fn (Finish $one): string => (string) $one->id)->all(),
                'edge_profiles' => $item->edgeProfiles->map(fn (EdgeProfile $one): string => (string) $one->id)->all(),
                'applications' => $item->applications->map(fn (Application $one): string => (string) $one->id)->all(),
                'care_tips' => $item->careTips->map(fn (CareTip $one): string => (string) $one->id)->all(),
                'sort_order' => (string) $item->sort_order,
                'is_active' => $item->is_active,
            ],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->fill([
            'name' => (string) self::text($data, 'name'),
            'description' => (string) self::text($data, 'description'),
            'is_backlit' => (bool) ($data['is_backlit'] ?? false),
        ]);
        $this->fillDisplay($item, $data);
    }

    public function sync(Model $item, array $data): void
    {
        foreach (self::LISTS as $field => [$pivot, $key]) {
            self::syncOrdered($pivot, 'stone_type_id', $item->id, $key, self::ids($data, $field));
        }

        $item->unsetRelations();
    }

    public function usage(Model $item): ?string
    {
        $stones = Stone::query()->where('stone_type_id', $item->id)->whereHas('product', fn (Builder $product) => $product->whereNull('archived_at'))->count();

        if ($stones > 0) {
            return self::count($stones, 'stone').' '.($stones === 1 ? 'is' : 'are').' of this type';
        }

        $services = Service::query()->whereNull('archived_at')->whereHas('stoneTypes', fn (Builder $any) => $any->whereKey($item->id))->count();

        return $services === 0 ? null : self::count($services, 'service').' '.($services === 1 ? 'is' : 'are').' made from it';
    }

    public function snapshot(Model $item): array
    {
        return [
            'name' => $item->name,
            'description' => $item->description,
            'image_file_id' => $item->image_file_id,
            'is_backlit' => $item->is_backlit,
            'finishes' => $item->finishes()->pluck('name')->implode(', '),
            'edge_profiles' => $item->edgeProfiles()->pluck('name')->implode(', '),
            'applications' => $item->applications()->pluck('name')->implode(', '),
            'care_tips' => $item->careTips()->pluck('tip')->implode(' / '),
            'sort_order' => $item->sort_order,
            'switched_on' => $item->is_active,
        ];
    }
}
