<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Catalog\Lists\QuestionList;
use App\Enums\Fulfillment;
use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Http\Requests\Admin\Catalog\ServiceRequest;
use App\Models\DetailField;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\StoneType;
use App\Services\Catalog\ServiceCatalog;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** All services: what clients can ask for on the inquiry form. */
class ServiceController extends CatalogController
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $type = $request->integer('type') ?: null;
        $status = in_array($request->query('status'), ['visible', 'hidden'], true) ? (string) $request->query('status') : null;
        $like = '%'.addcslashes($search, '%_\\').'%';

        $rows = Paging::of(Service::query()->whereNull('archived_at')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('name', 'ilike', $like)->orWhere('description', 'ilike', $like)))
            ->when($type !== null, fn (Builder $query) => $query->where('service_type_id', $type))
            ->when($status !== null, fn (Builder $query) => $query->where('is_active', $status === 'visible'))
            ->with(['serviceType', 'image', 'features', 'stoneTypes', 'questions'])
            ->orderBy('sort_order')->orderBy('name'));

        return Inertia::render('admin/catalog/services', [
            'filters' => ['q' => $search, 'type' => $type === null ? null : (string) $type, 'status' => $status],
            'paging' => Paging::present($rows),
            'services' => $rows->getCollection()->map(fn (Service $service): array => self::row($service))->values(),
            'choices' => [
                'fulfillments' => self::fulfillments(),
                'service_types' => ServiceType::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn (ServiceType $type): array => ['value' => (string) $type->id, 'label' => $type->name])->all(),
                'stone_types' => StoneType::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn (StoneType $type): array => ['value' => (string) $type->id, 'label' => $type->name])->all(),
                'questions' => DetailField::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn (DetailField $question): array => [
                        'value' => (string) $question->id,
                        'label' => $question->name,
                        'scope' => $question->scope->value,
                        'answer' => QuestionList::ANSWER_TYPES[$question->answer_type->value],
                    ])->all(),
            ],
        ]);
    }

    public function store(ServiceRequest $request, ServiceCatalog $services): RedirectResponse
    {
        $service = $services->create($request->by(), $request->validated(), $request->upload('image'));

        return self::done("{$service->name} added.");
    }

    public function update(ServiceRequest $request, Service $service, ServiceCatalog $services): RedirectResponse
    {
        abort_if($service->archived_at !== null, 404);
        $services->update($service, $request->by(), $request->validated(), $request->upload('image'));

        return self::done("{$request->validated('name')} saved.");
    }

    public function switch(CatalogActionRequest $request, Service $service, ServiceCatalog $services): RedirectResponse
    {
        abort_if($service->archived_at !== null, 404);
        $on = $request->boolean('on');
        $services->switch($service, $request->by(), $on);

        return self::done($on ? "{$service->name} is visible on the inquiry form." : "{$service->name} is hidden from the inquiry form.");
    }

    public function archive(CatalogActionRequest $request, Service $service, ServiceCatalog $services): RedirectResponse
    {
        abort_if($service->archived_at !== null, 404);
        $services->archive($service, $request->by());

        return self::done("{$service->name} archived.");
    }

    /** @return array<string, mixed> A service's row, and what its drawer starts with. */
    private static function row(Service $service): array
    {
        $isOffered = $service->is_active && $service->serviceType->is_active && (! $service->requires_stones || $service->stoneTypes->isNotEmpty());

        return [
            'id' => $service->id,
            'name' => $service->name,
            'type' => $service->serviceType->name,
            'image' => $service->image?->url(),
            'details' => collect([
                $service->is_application ? 'Application' : null,
                $service->requires_stones ? $service->stoneTypes->count().' stone '.($service->stoneTypes->count() === 1 ? 'type' : 'types') : 'No stones',
                $service->isInstalled() ? 'Installed' : 'Delivery or pickup',
                $service->questions->count().' '.($service->questions->count() === 1 ? 'question' : 'questions'),
            ])->filter()->implode(' · '),
            'active' => $service->is_active,
            // Visible, but not on the form while its type is hidden or it has no stone type.
            'offered' => $isOffered,
            'values' => [
                'name' => $service->name,
                'service_type_id' => (string) $service->service_type_id,
                'description' => $service->description,
                'features' => $service->features->pluck('text')->all(),
                'requires_stones' => $service->requires_stones,
                'stone_types' => $service->stoneTypes->map(fn (StoneType $type): string => (string) $type->id)->all(),
                'fulfillment' => $service->fulfillment->value,
                'delivery_note' => (string) $service->delivery_note,
                'schedule_note' => (string) $service->schedule_note,
                'lead_days' => $service->lead_days === null ? '' : (string) $service->lead_days,
                'asks_property_type' => $service->asks_property_type,
                'offers_backlit' => $service->offers_backlit,
                'is_application' => $service->is_application,
                'has_applications' => $service->has_applications,
                'questions' => $service->questions->map(fn (DetailField $question): array => [
                    'id' => (string) $question->id,
                    'required' => (bool) $question->getRelationValue('pivot')->is_required,
                ])->all(),
                'is_active' => $service->is_active,
                'sort_order' => (string) $service->sort_order,
            ],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private static function fulfillments(): array
    {
        return [
            ['value' => Fulfillment::DeliveryOrPickup->value, 'label' => 'Delivery or pickup'],
            ['value' => Fulfillment::Installed->value, 'label' => 'Installed'],
        ];
    }
}
