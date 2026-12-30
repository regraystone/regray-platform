<?php

namespace Database\Seeders;

use App\Enums\Fulfillment;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\StoneType;
use Illuminate\Database\Seeder;

/**
 * The services carried over from Regray, with how each reaches the client,
 * what it includes and the stone types it is made from. The questions each
 * one asks are QuestionSeeder's. Run again, it updates them in place.
 */
class ServiceSeeder extends Seeder
{
    /** How long a delivery takes, shown once Delivery is picked. */
    private const string DELIVERY_NOTE = 'Pieces that are ready are delivered within 5 to 7 days. Custom designs take longer; we will confirm the timeline in your quotation.';

    private const array FURNITURE = [
        'fulfillment' => Fulfillment::DeliveryOrPickup,
        'asks_property_type' => false,
        'delivery_note' => self::DELIVERY_NOTE,
        'lead_days' => 5,
    ];

    /** Each type with its services: slug, name, description, settings and what it includes. */
    private const array SERVICES = [
        ['natural-stone-applications', 'Natural Stone & Installation', [
            ['slab-supply-only', 'Slab Supply Only', 'Premium natural stone slabs supplied for your project.', [], ['Every stone type Regray carries', 'Sourcing based on your project requirements', 'Nationwide supply']],
            ['slab-supply-and-installation', 'Slab Supply and Installation', 'Premium natural stone slabs supplied and installed for your project.', ['has_applications' => true, 'fulfillment' => Fulfillment::Installed], ['Every stone type Regray carries', 'Sourcing based on your project requirements', 'Nationwide installation']],
            ['installation-only', 'Installation Only', 'Natural stone installation for your project.', ['has_applications' => true, 'requires_stones' => false, 'offers_backlit' => false, 'fulfillment' => Fulfillment::Installed], ['Nationwide installation']],
            ['wall-cladding', 'Wall Cladding', 'Natural stone cladding for accent and feature walls.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Accent and feature walls', 'Nationwide installation']],
            ['countertop-backsplash', 'Countertop and Backsplash', 'Natural stone countertops cut and finished to your dimensions.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Precision cutting and fabrication', 'Custom dimensions', 'Edge profiling and finishing']],
            ['flooring', 'Flooring', 'Natural stone flooring for your project.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Precision cutting and fabrication', 'Nationwide installation']],
            ['staircase', 'Staircase', 'Natural stone staircases, from treads to finished edges.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Custom dimensions', 'Edge profiling and finishing']],
            ['kitchen-islands', 'Kitchen Islands', 'Natural stone kitchen islands cut and finished to your dimensions.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Precision cutting and fabrication', 'Waterfall sides on request', 'Edge profiling and finishing']],
            ['lavatories', 'Lavatories', 'Natural stone lavatory and vanity tops for your bathrooms.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Precision cutting and fabrication', 'Custom dimensions', 'Edge profiling and finishing']],
            ['reception-area', 'Reception Area', 'Natural stone for reception counters, feature walls and lobby floors.', ['is_application' => true, 'fulfillment' => Fulfillment::Installed], ['Reception counters and desks', 'Feature walls behind the desk', 'Nationwide installation']],
        ]],
        ['custom-stone-furniture', 'Custom Stone Furniture', [
            ['center-tables', 'Center Tables', 'Made-to-order stone center and coffee tables.', self::FURNITURE, ['Center and coffee tables', 'Made to order to your specifications']],
            ['side-tables', 'Side Tables', 'Made-to-order stone side tables.', self::FURNITURE, ['Side and end tables', 'Made to order to your specifications']],
            ['dining-tables', 'Dining Tables', 'Made-to-order stone dining tables.', self::FURNITURE, ['Dining tables for 6 to 24 seaters', 'A base in wood, steel or the same stone', 'Made to order to your specifications']],
            ['other-customized-furniture', 'Other Customized Furniture', 'Any other stone furniture, made to order. Tell us what you have in mind.', self::FURNITURE, ['Custom dimensions and designs', 'Made to order to your specifications']],
        ]],
    ];

    /** The picture on each type's and service's card, from Regray, on the public disk. */
    private const array IMAGES = [
        'natural-stone-applications' => 'service-types/1c6adf1bd165b1b5ad883e30462769bf.jpg',
        'custom-stone-furniture' => 'service-types/47b61b0db71fa70cdef099d22f50ece3.jpg',
        'slab-supply-only' => 'services/2db0a08da50d228bfb108f91912de337.jpg',
        'slab-supply-and-installation' => 'services/64fb67b1c8fa0a69ed993d28627728a3.jpg',
        'installation-only' => 'services/fc2e54d4fad5db8e0abf6c17b74533c1.jpg',
        'wall-cladding' => 'services/aaf31cf58b31da89ffefd40b437b40bb.jpg',
        'countertop-backsplash' => 'services/c471ff2270c5c6934a9d18f7e99db8ed.jpg',
        'flooring' => 'services/42a12804c4303ab20150f1f4b8c1e8b5.jpg',
        'staircase' => 'services/d81a5eff6ba245d47602555429958d2e.jpg',
        'kitchen-islands' => 'services/cbf72af723b932686c16ea0cf90a71de.jpg',
        'lavatories' => 'services/009da6cf949e84bfa93b329c1e4f7609.jpg',
        'reception-area' => 'services/fc2710b1a5ed9941edd9cacf66ed470d.jpg',
        'center-tables' => 'services/0aca87b67f26b4ae20215d450f9b9d2e.jpg',
        'side-tables' => 'services/78d7916de5d2169ee25b193e41b620d5.jpg',
        'dining-tables' => 'services/70dde8c5d3bc2ccd872c11554910b30f.jpg',
        'other-customized-furniture' => 'services/0f23a091173762b006969e62417f6ca9.jpg',
    ];

    /** The services each stone type is offered for, as in Regray. */
    private const array STONE_TYPES = [
        'patagonia-quartzite' => ['slab-supply-only', 'slab-supply-and-installation', 'countertop-backsplash', 'wall-cladding', 'reception-area', 'kitchen-islands', 'lavatories', 'center-tables', 'side-tables', 'dining-tables', 'other-customized-furniture'],
        'marble' => ['slab-supply-only', 'slab-supply-and-installation', 'countertop-backsplash', 'wall-cladding', 'reception-area', 'flooring', 'staircase', 'kitchen-islands', 'lavatories', 'center-tables', 'side-tables', 'dining-tables', 'other-customized-furniture'],
        'quartzite' => ['slab-supply-only', 'slab-supply-and-installation', 'countertop-backsplash', 'wall-cladding', 'reception-area', 'flooring', 'staircase', 'kitchen-islands', 'lavatories', 'center-tables', 'side-tables', 'dining-tables', 'other-customized-furniture'],
        'onyx' => ['slab-supply-only', 'slab-supply-and-installation', 'countertop-backsplash', 'wall-cladding', 'reception-area', 'kitchen-islands', 'lavatories', 'center-tables', 'side-tables', 'dining-tables', 'other-customized-furniture'],
        'travertine' => ['slab-supply-only', 'slab-supply-and-installation', 'wall-cladding', 'reception-area', 'flooring', 'staircase', 'lavatories', 'center-tables', 'side-tables', 'dining-tables', 'other-customized-furniture'],
        'granite' => ['slab-supply-only', 'slab-supply-and-installation', 'countertop-backsplash', 'wall-cladding', 'reception-area', 'flooring', 'staircase', 'kitchen-islands', 'lavatories', 'center-tables', 'side-tables', 'dining-tables', 'other-customized-furniture'],
        'monumental' => ['slab-supply-only', 'slab-supply-and-installation', 'countertop-backsplash', 'wall-cladding', 'reception-area', 'flooring', 'staircase', 'kitchen-islands', 'lavatories'],
    ];

    public function run(): void
    {
        $stoneTypes = [];

        foreach (self::SERVICES as $typeOrder => [$typeSlug, $typeName, $services]) {
            $type = ServiceType::query()->updateOrCreate(['slug' => $typeSlug], [
                'name' => $typeName,
                'image_file_id' => CatalogSeeder::file(self::IMAGES[$typeSlug])->id,
                'sort_order' => $typeOrder + 1,
            ]);

            foreach ($services as $order => [$slug, $name, $description, $settings, $features]) {
                $service = Service::query()->updateOrCreate(['slug' => $slug], [
                    'service_type_id' => $type->id,
                    'name' => $name,
                    'description' => $description,
                    'image_file_id' => CatalogSeeder::file(self::IMAGES[$slug])->id,
                    'requires_stones' => true,
                    'is_application' => false,
                    'has_applications' => false,
                    'fulfillment' => Fulfillment::DeliveryOrPickup,
                    'delivery_note' => null,
                    'lead_days' => null,
                    'offers_backlit' => true,
                    'asks_property_type' => true,
                    'sort_order' => $order + 1,
                    ...$settings,
                ]);

                $service->features()->delete();

                foreach ($features as $position => $text) {
                    $service->features()->create(['position' => $position, 'text' => $text]);
                }

                $stoneTypes[$slug] = [];
            }
        }

        // The stone types come with the catalog, which a test may not have.
        $typeIds = StoneType::query()->pluck('id', 'slug');

        foreach (self::STONE_TYPES as $typeSlug => $services) {
            foreach ($typeIds->has($typeSlug) ? $services : [] as $slug) {
                $stoneTypes[$slug][] = $typeIds[$typeSlug];
            }
        }

        foreach (Service::query()->whereIn('slug', array_keys($stoneTypes))->get() as $service) {
            $service->stoneTypes()->sync($stoneTypes[$service->slug] ?? []);
        }
    }
}
