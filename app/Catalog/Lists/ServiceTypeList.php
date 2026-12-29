<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
use App\Models\Service;
use App\Models\ServiceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The first choice of "What do you need?" on the inquiry form. Hiding one
 * hides its services.
 *
 * @extends CatalogListDefinition<ServiceType>
 */
class ServiceTypeList extends CatalogListDefinition
{
    public bool $hasSwitch = true;

    public bool $hasOrder = true;

    public ?string $slugColumn = 'slug';

    public ?string $imageColumn = 'image_file_id';

    public string $folder = 'service-types';

    public function title(): string
    {
        return 'Service types';
    }

    public function singular(): string
    {
        return 'service type';
    }

    public function subtitle(): string
    {
        return 'The first choice of “What do you need?”. Hiding a service type hides its services.';
    }

    public function model(): string
    {
        return ServiceType::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->with('image')
            ->withCount(['services' => fn (Builder $services) => $services->whereNull('archived_at')])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Services', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'group' => 'Identity', 'required' => true, 'max' => 100],
            ['name' => 'image', 'label' => 'Picture', 'type' => 'image', 'group' => 'Images', 'hint' => 'Its card on the inquiry form.'],
            self::orderField(),
            self::activeField('Visible', 'When it is hidden, its services are hidden from the inquiry form too.'),
        ];
    }

    public function rules(?Model $item): array
    {
        return ['name' => ['required', 'string', 'max:100', $this->uniqueName($item)], ...$this->displayRules()];
    }

    public function name(Model $item): string
    {
        return $item->name;
    }

    public function row(Model $item): array
    {
        return [
            'image' => $item->image?->url(),
            'cells' => [self::count((int) $item->getAttribute('services_count'), 'service'), (string) $item->sort_order],
            'values' => ['name' => $item->name, 'sort_order' => (string) $item->sort_order, 'is_active' => $item->is_active],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->name = (string) self::text($data, 'name');
        $this->fillDisplay($item, $data);
    }

    public function usage(Model $item): ?string
    {
        $services = Service::query()->where('service_type_id', $item->id)->whereNull('archived_at')->count();

        return $services === 0 ? null : self::count($services, 'service').' '.($services === 1 ? 'is' : 'are').' under it';
    }

    public function snapshot(Model $item): array
    {
        return ['name' => $item->name, 'image_file_id' => $item->image_file_id, 'sort_order' => $item->sort_order, 'switched_on' => $item->is_active];
    }
}
