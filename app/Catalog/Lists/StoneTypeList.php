<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Catalog\Offered;
use App\Models\Application;
use App\Models\CareTip;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\StoneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The kinds of stone, such as Marble, with the finishes, edge profiles,
 * applications and care tips their stones' pages show.
 *
 * @extends CatalogListDefinition<StoneType>
 */
class StoneTypeList extends CatalogListDefinition
{
    public bool $isWide = true;

    public bool $hasOrder = true;

    public ?string $slugColumn = 'slug';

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
        return 'The types of stone, and what their stones’ pages show.';
    }

    public function model(): string
    {
        return StoneType::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->with(['finishes', 'edgeProfiles', 'applications', 'careTips'])
            ->withCount(['services' => fn (Builder $services) => $services->whereNull('services.archived_at'), 'stones' => fn (Builder $stones) => $stones->whereHas('product', fn (Builder $product) => $product->whereNull('archived_at'))])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Stones', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'width' => 'half', 'required' => true, 'max' => 150],
            self::orderField(),
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => true, 'max' => 2000],
            ['name' => 'finishes', 'label' => 'Finishes', 'type' => 'multiselect', 'width' => 'third', 'options' => Offered::options(Finish::query()->where('is_advisory', false)->orderBy('sort_order')->orderBy('name'), fn (Finish $one): string => $one->name)],
            ['name' => 'edge_profiles', 'label' => 'Edge profiles', 'type' => 'multiselect', 'width' => 'third', 'options' => Offered::options(EdgeProfile::query()->where('is_advisory', false)->orderBy('sort_order')->orderBy('name'), fn (EdgeProfile $one): string => $one->name)],
            ['name' => 'applications', 'label' => 'Applications', 'type' => 'multiselect', 'width' => 'third', 'options' => Offered::options(Application::query()->orderBy('name'), fn (Application $one): string => $one->name)],
            ['name' => 'care_tips', 'label' => 'Care tips', 'type' => 'multiselect', 'options' => Offered::options(CareTip::query()->orderBy('tip'), fn (CareTip $one): string => $one->tip)],
            ['name' => 'is_backlit', 'label' => 'Can be backlit', 'type' => 'check'],
        ];
    }

    public function rules(?Model $item): array
    {
        $listed = ['nullable', 'array', 'max:50'];
        $has = fn (string $field): array => $item === null ? [] : DB::table(self::LISTS[$field][0])->where('stone_type_id', $item->id)->pluck(self::LISTS[$field][1])->all();
        $each = fn (string $table, bool $isStoneOption): array => ['integer', 'distinct', Offered::rule($table, $has($table))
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
        $names = fn (Collection $items, string $label = 'name'): string => $items->pluck($label)->implode(', ') ?: 'None yet';

        return [
            'cells' => [(string) $item->getAttribute('stones_count'), (string) $item->sort_order],
            'facts' => [
                ['Finishes', $names($item->finishes)],
                ['Edge profiles', $names($item->edgeProfiles)],
                ['Applications', $names($item->applications)],
                ['Care tips', $names($item->careTips, 'tip')],
                ['Can be backlit', $item->is_backlit ? 'Yes' : 'No'],
                ['Description', $item->description ?: 'None yet'],
                ['Stones', (string) $item->getAttribute('stones_count')],
                ['Order', (string) $item->sort_order],
            ],
            // What was archived meanwhile cannot be chosen, so saving takes it off.
            'values' => [
                'name' => $item->name,
                'description' => $item->description,
                'is_backlit' => $item->is_backlit,
                'finishes' => $item->finishes->whereNull('archived_at')->values()->map(fn (Finish $one): string => (string) $one->id)->all(),
                'edge_profiles' => $item->edgeProfiles->whereNull('archived_at')->values()->map(fn (EdgeProfile $one): string => (string) $one->id)->all(),
                'applications' => $item->applications->whereNull('archived_at')->values()->map(fn (Application $one): string => (string) $one->id)->all(),
                'care_tips' => $item->careTips->whereNull('archived_at')->values()->map(fn (CareTip $one): string => (string) $one->id)->all(),
                'sort_order' => (string) $item->sort_order,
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
        return self::uses((int) $item->getAttribute('stones_count'), 'stone') ?? self::uses((int) $item->getAttribute('services_count'), 'service');
    }

    public function snapshot(Model $item): array
    {
        return [
            'name' => $item->name,
            'description' => $item->description,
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
