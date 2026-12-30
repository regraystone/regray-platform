<?php

namespace App\Services\Catalog;

use App\Catalog\CatalogNames;
use App\Exceptions\ActionBlocked;
use App\Models\DetailField;
use App\Models\InquiryProject;
use App\Models\Service;
use App\Models\User;
use App\Services\PriceList;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** The saves of what clients can ask for on the inquiry form. */
class ServiceCatalog
{
    public function __construct(
        private readonly CatalogAudit $audit,
        private readonly CatalogFiles $files,
        private readonly PriceList $prices,
    ) {}

    /** @param  array<string, mixed>  $data  The drawer's checked values. */
    public function create(User $by, array $data, ?UploadedFile $image): Service
    {
        return DB::transaction(function () use ($by, $data, $image): Service {
            $service = new Service(['slug' => CatalogNames::freeSlug(Service::class, (string) $data['name'])]);
            $this->fill($service, $by, $data, $image);
            $this->audit->created($by, $service, self::snapshot($service));

            return $service;
        });
    }

    /** @param  array<string, mixed>  $data  The drawer's checked values. */
    public function update(Service $service, User $by, array $data, ?UploadedFile $image): void
    {
        DB::transaction(function () use ($service, $by, $data, $image): void {
            $service = self::lock($service);
            $before = self::snapshot($service);
            $this->fill($service, $by, $data, $image);
            $this->audit->updated($by, $service, $before, self::snapshot($service));
        });
    }

    public function switch(Service $service, User $by, bool $on): void
    {
        DB::transaction(function () use ($service, $by, $on): void {
            $service = self::lock($service);

            if ($service->is_active !== $on) {
                $service->update(['is_active' => $on]);
                $this->audit->switched($by, $service, $on, $service->name);
            }
        });
    }

    /** Archives a service nothing uses. One inquiries asked for is hidden instead. */
    public function archive(Service $service, User $by): void
    {
        DB::transaction(function () use ($service, $by): void {
            $service = self::lock($service);

            $usage = self::usage(InquiryProject::query()->where('service_id', $service->id)->orWhere('application_id', $service->id)->count());

            if ($usage !== null) {
                throw new ActionBlocked("{$usage}, so {$service->name} cannot be archived.");
            }

            $this->audit->archived($by, $service, $service->name);
            $service->update(['archived_at' => now(), 'is_active' => false]);
        });
    }

    /** Why it cannot be archived, such as "3 projects of inquiries ask for it", or null when none do. */
    public static function usage(int $projects): ?string
    {
        return $projects === 0 ? null : $projects.($projects === 1 ? ' project of an inquiry asks for it' : ' projects of inquiries ask for it');
    }

    /** @param  array<string, mixed>  $data */
    private function fill(Service $service, User $by, array $data, ?UploadedFile $image): void
    {
        $order = $data['sort_order'] ?? null;
        $needsStones = (bool) $data['requires_stones'];
        $service->fill([
            'name' => $data['name'],
            'service_type_id' => $data['service_type_id'],
            'description' => $data['description'],
            'requires_stones' => $needsStones,
            'fulfillment' => $data['fulfillment'],
            'delivery_note' => $data['delivery_note'] ?? null,
            'schedule_note' => $data['schedule_note'] ?? null,
            'lead_days' => $data['lead_days'] ?? null,
            'asks_property_type' => (bool) $data['asks_property_type'],
            'offers_backlit' => (bool) $data['offers_backlit'],
            'is_application' => (bool) $data['is_application'],
            'has_applications' => (bool) $data['has_applications'],
            'is_active' => (bool) ($data['is_active'] ?? ($service->exists ? $service->is_active : true)),
            'sort_order' => is_numeric($order) ? (int) $order : ($service->exists ? $service->sort_order : (int) Service::query()->max('sort_order') + 1),
        ]);

        if ($image !== null) {
            $service->image_file_id = $this->files->store($image, 'services', $by)->id;
        } elseif ((bool) ($data['remove_image'] ?? false)) {
            $service->image_file_id = null;
        }

        $service->save();
        $this->prices->set($by, $service, $data['price'] ?? null, $data['unit'] ?? null);

        $service->features()->delete();

        foreach (array_values((array) ($data['features'] ?? [])) as $position => $text) {
            $service->features()->create(['position' => $position, 'text' => $text]);
        }

        // A service that needs no stones is made from none.
        $service->stoneTypes()->sync($needsStones ? array_map(intval(...), (array) ($data['stone_types'] ?? [])) : []);
        $service->questions()->sync(collect((array) ($data['questions'] ?? []))->values()->mapWithKeys(fn (array $question, int $order): array => [
            (int) $question['id'] => ['is_required' => (bool) $question['required'], 'sort_order' => $order],
        ])->all());
        $service->unsetRelations();
    }

    /** @return array<string, mixed> What the audit log compares. */
    private static function snapshot(Service $service): array
    {
        $service->load(['serviceType', 'features', 'stoneTypes', 'questions', 'prices']);

        return [
            'name' => $service->name,
            'service_type' => $service->serviceType->name,
            'description' => $service->description,
            'price' => PriceList::text(PriceList::current($service->prices)),
            'image_file_id' => $service->image_file_id,
            'features' => $service->features->pluck('text')->implode('; '),
            'requires_stones' => $service->requires_stones,
            'stone_types' => $service->stoneTypes->sortBy('name')->pluck('name')->implode(', '),
            'fulfillment' => $service->fulfillment,
            'delivery_note' => $service->delivery_note,
            'schedule_note' => $service->schedule_note,
            'lead_days' => $service->lead_days,
            'asks_property_type' => $service->asks_property_type,
            'offers_backlit' => $service->offers_backlit,
            'is_application' => $service->is_application,
            'has_applications' => $service->has_applications,
            'questions' => $service->questions->map(fn (DetailField $question): string => $question->name.((bool) $question->getRelationValue('pivot')->is_required ? ' (required)' : ''))->implode(', '),
            'switched_on' => $service->is_active,
            'sort_order' => $service->sort_order,
        ];
    }

    private static function lock(Service $service): Service
    {
        $locked = Service::query()->whereNull('archived_at')->lockForUpdate()->find($service->id);

        if ($locked === null) {
            throw new ActionBlocked("{$service->name} is archived.");
        }

        return $locked;
    }
}
