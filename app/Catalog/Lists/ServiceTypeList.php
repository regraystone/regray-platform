<?php

namespace App\Catalog\Lists;

use App\Catalog\CatalogListDefinition;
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
    public bool $isOnForm = true;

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
        return 'The first choice clients make: “What do you need?”';
    }

    public function model(): string
    {
        return ServiceType::class;
    }

    public function query(string $search): Builder
    {
        return self::search($this->live(), $search)
            ->with(['image', 'services' => fn ($services) => $services->whereNull('archived_at')->orderBy('sort_order')])
            ->orderBy('sort_order')->orderBy('name');
    }

    public function columns(): array
    {
        return ['Services', 'Order'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 100],
            ['name' => 'image', 'label' => 'Picture', 'type' => 'image', 'width' => 'half'],
            self::orderField(),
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
            'cells' => [(string) $item->services->count(), (string) $item->sort_order],
            'facts' => [['Order', (string) $item->sort_order], ['Services', $item->services->pluck('name')->implode(', ') ?: 'None yet']],
            'values' => ['name' => $item->name, 'sort_order' => (string) $item->sort_order],
        ];
    }

    public function fill(Model $item, array $data): void
    {
        $item->name = (string) self::text($data, 'name');
        $this->fillDisplay($item, $data);
    }

    /** Its services leave the form with it and stay on their own page, so it can always be archived. */
    public function usage(Model $item): ?string
    {
        return null;
    }

    /** Few enough to see at once, in the order of the form. */
    public function sorts(): array
    {
        return [];
    }

    public function restoreText(): string
    {
        return 'It returns to this page, hidden. Show it when clients can pick it again.';
    }

    protected function about(Model $item): string
    {
        return 'On the inquiry form';
    }

    protected function archiveText(Model $item): string
    {
        return $item->services->isEmpty() ? 'It leaves this page and the inquiry form.' : self::services($item).' the inquiry form with it.';
    }

    protected function offText(Model $item): string
    {
        return $item->services->isEmpty()
            ? 'Clients can no longer pick it on the inquiry form.'
            : self::services($item).' the inquiry form with it. Inquiries that already have '.($item->services->count() === 1 ? 'it stay as they are.' : 'them stay as they are.');
    }

    protected function offButton(Model $item): string
    {
        return $item->services->count() < 2 ? 'Hide service type' : "Hide all {$item->services->count()} services";
    }

    private static function services(ServiceType $item): string
    {
        $count = $item->services->count();

        return $count === 1 ? 'Its 1 service leaves' : "Its {$count} services leave";
    }

    public function snapshot(Model $item): array
    {
        return ['name' => $item->name, 'image_file_id' => $item->image_file_id, 'sort_order' => $item->sort_order, 'switched_on' => $item->is_active];
    }
}
