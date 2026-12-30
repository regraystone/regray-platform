<?php

namespace App\Http\Presenters;

use App\Enums\DeliveryMethod;
use App\Enums\ProductType;
use App\Enums\PropertyType;
use App\Models\Brand;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\DetailFieldSuggestion;
use App\Models\EdgeProfile;
use App\Models\File;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\InquiryAnswer;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Ph\PhCity;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Service;
use App\Models\StoneType;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What the form of an inquiry needs: the lists to pick from, and an inquiry's details to edit. */
class InquiryForm
{
    /**
     * What the form asks, from the services' settings and questions, as
     * Regray's Inquire page asks it. An inquiry being edited keeps what it
     * already has, even what is no longer shown or offered.
     *
     * @return array<string, mixed>
     */
    public static function options(?Inquiry $inquiry = null): array
    {
        $projects = $inquiry?->loadMissing(['projects.items.product.stone', 'projects.answers'])->projects ?? new Collection;
        $items = $projects->flatMap(fn (InquiryProject $project) => $project->items);
        $used = $items->pluck('product_id')->all();
        $heldServices = $projects->flatMap(fn (InquiryProject $project): array => [$project->service_id, $project->application_id])->filter()->all();
        $heldOn = fn (StoneType $type, string $field): array => $items->filter(fn (InquiryItem $item): bool => $item->product->stone?->stone_type_id === $type->id)->pluck($field)->filter()->all();
        // The services whose project picked each choice, by the option's id.
        $picked = [];

        foreach ($projects as $project) {
            foreach ($project->answers->whereNotNull('option_id') as $answer) {
                $picked[$answer->option_id] = [...($picked[$answer->option_id] ?? []), ...array_filter([$project->service_id, $project->application_id])];
            }
        }

        $today = LocalTime::now();
        $advisory = fn (string $model) => $model::query()->where('is_active', true)->whereNull('archived_at')->where('is_advisory', true)->orderBy('sort_order')->pluck('id')->all();

        return [
            'propertyTypes' => array_map(fn (PropertyType $case): array => ['value' => $case->value, 'label' => $case->label()], PropertyType::cases()),
            'deliveryMethods' => array_map(fn (DeliveryMethod $case): array => ['value' => $case->value, 'label' => $case->label()], DeliveryMethod::cases()),
            'services' => Service::query()
                ->where(fn (Builder $query) => $query->whereIn('id', $heldServices)->orWhere(fn (Builder $offered) => $offered->where('is_active', true)->whereNull('archived_at')
                    ->whereHas('serviceType', fn (Builder $type) => $type->where('is_active', true)->whereNull('archived_at'))))
                ->with(['serviceType', 'questions', 'features', 'stoneTypes'])->orderBy('service_type_id')->orderBy('sort_order')->get()
                ->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'type' => $service->serviceType->name,
                    'description' => $service->description,
                    'features' => $service->features->pluck('text')->all(),
                    'requires_stones' => $service->requires_stones,
                    'is_application' => $service->is_application,
                    'has_applications' => $service->has_applications,
                    'service_type_id' => $service->service_type_id,
                    'is_installed' => $service->isInstalled(),
                    'delivery_note' => $service->delivery_note,
                    'schedule_note' => $service->schedule_note,
                    'lead_days' => $service->lead_days ?? 0,
                    'offers_backlit' => $service->offers_backlit,
                    'asks_property_type' => $service->asks_property_type,
                    'stone_type_ids' => $service->stoneTypes->modelKeys(),
                    'questions' => $service->questions->map(fn (DetailField $question): array => [
                        'id' => $question->id,
                        'required' => (bool) $question->getRelationValue('pivot')->is_required,
                    ]),
                ]),
            'questions' => DetailField::query()->whereNull('archived_at')->with(['allOptions.choice.services', 'suggestions'])->orderBy('sort_order')->get()->map(fn (DetailField $question): array => [
                'id' => $question->id,
                'slug' => $question->slug,
                'name' => $question->name,
                'scope' => $question->scope->value,
                'type' => $question->answer_type->value,
                'allows_custom' => $question->allows_custom,
                'custom_label' => $question->custom_label,
                'custom_hint' => $question->custom_hint,
                'options' => $question->allOptions->filter(fn (DetailFieldOption $option): bool => isset($picked[$option->id]) || self::isOffered($option))->map(fn (DetailFieldOption $option): array => [
                    'id' => $option->id,
                    'name' => $option->choice->name,
                    'description' => $option->choice->description,
                    'kind' => $option->choice->kind?->value,
                    'size_kind' => $option->choice->size_kind?->value,
                    'service_ids' => match (true) {
                        ! self::isOffered($option) => $picked[$option->id],
                        $option->choice->services->isEmpty() => [],
                        default => [...$option->choice->services->modelKeys(), ...($picked[$option->id] ?? [])],
                    },
                ])->values(),
                'suggestions' => $question->suggestions->map(fn (DetailFieldSuggestion $suggestion): array => $suggestion->only(['value', 'note'])),
            ]),
            'products' => Product::query()
                ->where(fn (Builder $query) => $query->shown()->where('type', ProductType::Stone)->orWhereIn('id', $used))
                ->with(['brand', 'stone', 'variants.size', 'variants.thickness'])
                ->get()
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'type' => $product->type->value,
                    'brand' => $product->brand?->name,
                    'brand_id' => $product->brand_id,
                    'stone_type_id' => $product->stone?->stone_type_id,
                    'size_note' => $product->stone?->size_note,
                    // Furniture's only row holds its price, not a size.
                    'slabs' => ($product->type === ProductType::Stone ? $product->variants : collect())->map(fn (ProductVariant $variant): array => [
                        'size' => $variant->size?->only(['width', 'length', 'unit']),
                        'thickness' => $variant->thickness?->only(['value', 'unit']),
                    ]),
                ]),
            'stoneTypes' => StoneType::query()->with(['finishes', 'edgeProfiles'])->get()->map(fn (StoneType $type): array => [
                'id' => $type->id,
                'is_backlit' => $type->is_backlit,
                'finish_ids' => [...$type->finishes->where('is_active', true)->modelKeys(), ...$advisory(Finish::class), ...$heldOn($type, 'finish_id')],
                'edge_ids' => [...$type->edgeProfiles->where('is_active', true)->modelKeys(), ...$advisory(EdgeProfile::class), ...$heldOn($type, 'edge_profile_id')],
            ]),
            'brands' => Brand::query()->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'finishes' => Finish::query()->orderBy('sort_order')->get(['id', 'name', 'description']),
            'edges' => EdgeProfile::query()->orderBy('sort_order')->get(['id', 'name', 'description']),
            'today' => $today->format('Y-m-d'),
            'latest' => $today->addYears(Inquiry::TARGET_YEARS_AHEAD)->format('Y-m-d'),
        ];
    }

    private static function isOffered(DetailFieldOption $option): bool
    {
        return $option->archived_at === null && $option->choice->is_active && $option->choice->archived_at === null;
    }

    /** @return array<string, mixed> */
    public static function values(Inquiry $inquiry): array
    {
        $inquiry->loadMissing(['client', 'address.barangay.city.province', 'projects.items.product', 'projects.answers', 'projects.brands', 'projects.files']);
        $address = $inquiry->address;

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'property_type' => $inquiry->property_type->value ?? '',
            'delivery_method' => $inquiry->delivery_method->value ?? '',
            'target_date' => $inquiry->target_date?->format('Y-m-d') ?? '',
            'address' => $address === null ? null : array_map(
                fn (mixed $value): string => (string) $value,
                $address->only(['barangay_code', 'postal_code', 'house_number', 'street', 'landmark', 'latitude', 'longitude', 'contact_name', 'contact_phone']),
            ),
            'city' => $address === null ? null : self::city($address->barangay->city),
            'projects' => $inquiry->projects->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'service_id' => (string) $project->service_id,
                'application_id' => (string) $project->application_id,
                'wants_stone_advice' => $project->wants_stone_advice,
                'notes' => (string) $project->notes,
                'brand_ids' => $project->brands->modelKeys(),
                'brand_no_preference' => $project->brands->isEmpty(),
                'items' => $project->items->map(fn (InquiryItem $item): array => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product->name,
                    'finish_id' => (string) $item->finish_id,
                    'edge_profile_id' => (string) $item->edge_profile_id,
                    'width' => self::number($item->width),
                    'length' => self::number($item->length),
                    'size_unit' => (string) $item->size_unit,
                    'thickness' => self::number($item->thickness),
                    'thickness_unit' => (string) $item->thickness_unit,
                    'is_backlit' => $item->is_backlit === null ? '' : ($item->is_backlit ? '1' : '0'),
                    'quantity' => (string) $item->quantity,
                ]),
                'answers' => (object) $project->answers->mapWithKeys(fn (InquiryAnswer $answer): array => [
                    $answer->detail_field_id => ['option_id' => (string) $answer->option_id, 'value' => (string) $answer->value],
                ])->all(),
                'saved_files' => $project->files->map(fn (File $file): array => PrivateFiles::present($file)),
            ]),
        ];
    }

    /** @return array{code: string, name: string, province: string} */
    private static function city(PhCity $city): array
    {
        return ['code' => $city->code, 'name' => $city->name, 'province' => $city->provinceName()];
    }

    /** "120.00" as the form shows it: "120". */
    private static function number(?string $value): string
    {
        return $value === null ? '' : rtrim(rtrim($value, '0'), '.');
    }
}
