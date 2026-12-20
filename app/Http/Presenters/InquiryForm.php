<?php

namespace App\Http\Presenters;

use App\Enums\DeliveryMethod;
use App\Enums\PropertyType;
use App\Models\Brand;
use App\Models\DetailField;
use App\Models\DetailFieldOption;
use App\Models\EdgeProfile;
use App\Models\File;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\InquiryAnswer;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Ph\PhCity;
use App\Models\Product;
use App\Models\Service;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;

/** What the form of an inquiry needs: the lists to pick from, and an inquiry's details to edit. */
class InquiryForm
{
    /**
     * An inquiry being edited keeps the products it already has, even ones no
     * longer shown.
     *
     * @return array<string, mixed>
     */
    public static function options(?Inquiry $inquiry = null): array
    {
        $used = $inquiry?->projects->flatMap(fn (InquiryProject $project) => $project->items->pluck('product_id'))->all() ?? [];

        return [
            'propertyTypes' => array_map(fn (PropertyType $case): array => ['value' => $case->value, 'label' => $case->label()], PropertyType::cases()),
            'deliveryMethods' => array_map(fn (DeliveryMethod $case): array => ['value' => $case->value, 'label' => $case->label()], DeliveryMethod::cases()),
            'services' => Service::query()->where('is_active', true)->with(['serviceType', 'questions'])->orderBy('service_type_id')->orderBy('sort_order')->get()
                ->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'type' => $service->serviceType->name,
                    'requires_stones' => $service->requires_stones,
                    'is_application' => $service->is_application,
                    'has_applications' => $service->has_applications,
                    'questions' => $service->questions->map(fn (DetailField $question): array => [
                        'id' => $question->id,
                        'required' => (bool) $question->getRelationValue('pivot')->is_required,
                    ]),
                ]),
            'questions' => DetailField::query()->with('options')->orderBy('sort_order')->get()->map(fn (DetailField $question): array => [
                'id' => $question->id,
                'name' => $question->name,
                'type' => $question->answer_type->value,
                'hint' => $question->hint,
                'options' => $question->options->where('is_active', true)->map(fn (DetailFieldOption $option): array => [
                    'id' => $option->id,
                    'name' => $option->name,
                    'description' => $option->description,
                    'is_custom' => $option->is_custom,
                ])->values(),
            ]),
            'products' => Product::query()->where(fn (Builder $query) => $query->shown()->orWhereIn('id', $used))->with('brand')->get()->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'type' => $product->type->value,
                'brand' => $product->brand?->name,
            ]),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'finishes' => Finish::query()->orderBy('id')->get(['id', 'name']),
            'edges' => EdgeProfile::query()->orderBy('id')->get(['id', 'name']),
            'today' => LocalTime::now()->format('Y-m-d'),
        ];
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
            'delivery_method' => $inquiry->delivery_method->value,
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
                'items' => $project->items->map(fn (InquiryItem $item): array => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product->name,
                    'finish_id' => (string) $item->finish_id,
                    'edge_profile_id' => (string) $item->edge_profile_id,
                    'width' => self::number($item->width),
                    'length' => self::number($item->length),
                    'thickness' => self::number($item->thickness),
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
