<?php

use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\LeadSource;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use App\Services\InquiryService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ServiceSeeder;
use Spatie\Permission\Models\Role as RoleModel;

/** A staff account with a role, and the roles themselves the first time. */
function staff(Role $role, string $name = ''): User
{
    if (RoleModel::query()->doesntExist()) {
        (new RolePermissionSeeder)->run();
    }

    $user = User::factory()->create($name === '' ? [] : ['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** A client with a lead, claimed when an owner is given. */
function leadOf(?User $owner = null, string $name = 'Jonas Herrera', bool $account = true, string $phone = '09205550131', LeadSource $source = LeadSource::Chat): Lead
{
    $client = Client::create([
        'user_id' => $account ? User::factory()->create(['name' => $name])->id : null,
        'full_name' => $name,
    ]);
    $client->contacts()->create(['type' => ContactType::Phone, 'value' => ClientContact::normalize(ContactType::Phone, $phone)]);

    return $client->lead()->create([
        'owner_id' => $owner?->id,
        'source' => $source,
        'claimed_at' => $owner === null ? null : now(),
    ]);
}

/** An inquiry waiting for Marketing's decision, picked up by the client. */
function inquiryOf(Lead $lead, ?User $by = null): Inquiry
{
    if (Service::query()->doesntExist()) {
        (new ServiceSeeder)->run();
    }

    return app(InquiryService::class)->create($lead->client->load('lead.owner'), $by ?? $lead->owner ?? $lead->client->user, [
        'source' => LeadSource::Form->value,
        'property_type' => PropertyType::Residential->value,
        'delivery_method' => DeliveryMethod::Pickup->value,
        'projects' => [[
            'name' => 'Staircase',
            'service_id' => Service::query()->where('slug', 'slab-supply-only')->value('id'),
            'wants_stone_advice' => true,
        ]],
    ]);
}
