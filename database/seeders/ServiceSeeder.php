<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\ServiceType;
use Illuminate\Database\Seeder;

/**
 * The services carried over from Regray. The questions each one asks come
 * with the client's inquiry form. Run again, it updates them in place.
 */
class ServiceSeeder extends Seeder
{
    /** Each type with its services: slug, name, description and flags. */
    private const array SERVICES = [
        ['natural-stone-applications', 'Natural Stone & Installation', [
            ['slab-supply-only', 'Slab Supply Only', 'Premium natural stone slabs supplied for your project.', []],
            ['slab-supply-and-installation', 'Slab Supply and Installation', 'Premium natural stone slabs supplied and installed for your project.', ['has_applications' => true]],
            ['installation-only', 'Installation Only', 'Natural stone installation for your project.', ['has_applications' => true, 'requires_stones' => false]],
            ['wall-cladding', 'Wall Cladding', 'Natural stone cladding for accent and feature walls.', ['is_application' => true]],
            ['countertop-backsplash', 'Countertop and Backsplash', 'Natural stone countertops cut and finished to your dimensions.', ['is_application' => true]],
            ['flooring', 'Flooring', 'Natural stone flooring for your project.', ['is_application' => true]],
            ['staircase', 'Staircase', 'Natural stone staircases, from treads to finished edges.', ['is_application' => true]],
            ['kitchen-islands', 'Kitchen Islands', 'Natural stone kitchen islands cut and finished to your dimensions.', ['is_application' => true]],
            ['lavatories', 'Lavatories', 'Natural stone lavatory and vanity tops for your bathrooms.', ['is_application' => true]],
            ['reception-area', 'Reception Area', 'Natural stone for reception counters, feature walls and lobby floors.', ['is_application' => true]],
        ]],
        ['custom-stone-furniture', 'Custom Stone Furniture', [
            ['center-tables', 'Center Tables', 'Made-to-order stone center and coffee tables.', []],
            ['side-tables', 'Side Tables', 'Made-to-order stone side tables.', []],
            ['dining-tables', 'Dining Tables', 'Made-to-order stone dining tables.', []],
            ['other-customized-furniture', 'Other Customized Furniture', 'Any other stone furniture, made to order. Tell us what you have in mind.', []],
        ]],
    ];

    public function run(): void
    {
        foreach (self::SERVICES as $typeOrder => [$typeSlug, $typeName, $services]) {
            $type = ServiceType::query()->updateOrCreate(['slug' => $typeSlug], [
                'name' => $typeName,
                'sort_order' => $typeOrder,
            ]);

            foreach ($services as $order => [$slug, $name, $description, $flags]) {
                Service::query()->updateOrCreate(['slug' => $slug], [
                    'service_type_id' => $type->id,
                    'name' => $name,
                    'description' => $description,
                    'requires_stones' => true,
                    'is_application' => false,
                    'has_applications' => false,
                    'sort_order' => $order,
                    ...$flags,
                ]);
            }
        }
    }
}
