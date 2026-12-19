<?php

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Models\Client;

$form = ['full_name' => 'Ramil Ong', 'phone' => '+63 917 555 0126', 'email' => 'Ramil@Example.com', 'source' => 'phone', 'notes' => 'Office pantry.'];

test('recording a client makes the user their lead owner', function () use ($form) {
    $bea = staff(Role::Marketing);

    $this->actingAs($bea)->post(route('marketing.clients.store'), $form)
        ->assertRedirect(route('marketing.inquiries.create', ['client' => Client::query()->value('id')]));

    $client = Client::query()->with(['contacts', 'lead.notes'])->sole();

    expect($client->user_id)->toBeNull()
        ->and($client->contacts->pluck('value')->all())->toBe(['09175550126', 'ramil@example.com'])
        ->and($client->lead)->owner_id->toBe($bea->id)->source->toBe(LeadSource::Phone)
        ->and($client->lead->notes->first()->body)->toBe('Office pantry.');
});

test('a client already on file is found by phone or email, however it is typed', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $lead = leadOf($bea, 'Andrea Villanueva', phone: '0917 555 0142');

    foreach (['0917-555-0142', '+639175550142', '63 917 555 0142'] as $phone) {
        $this->actingAs($bea)->getJson(route('marketing.clients.on-file', ['phone' => $phone]))
            ->assertJsonPath('match.name', 'Andrea Villanueva')
            ->assertJsonPath('match.owner', 'you');
    }

    $this->getJson(route('marketing.clients.on-file', ['email' => strtoupper($lead->client->user->email)]))->assertJsonPath('match.id', $lead->client_id);
    $this->getJson(route('marketing.clients.on-file', ['phone' => '09990000000']))->assertJsonPath('match', null);
});

test('the same phone is not saved twice, unless it is a different person', function () use ($form) {
    $bea = staff(Role::Marketing);
    leadOf($bea, phone: $form['phone']);

    $this->actingAs($bea)->post(route('marketing.clients.store'), $form)->assertSessionHasErrors('phone');
    expect(Client::query()->count())->toBe(1);

    $this->actingAs($bea)->post(route('marketing.clients.store'), [...$form, 'different_person' => true])->assertSessionHasNoErrors();
    expect(Client::query()->count())->toBe(2);
});

test('using a record on file claims it, unless someone else owns it', function () {
    $bea = staff(Role::Marketing);
    $free = leadOf();
    $taken = leadOf(staff(Role::Marketing, 'Nina Valdez'), phone: '09175550100');

    $this->actingAs($bea)->post(route('marketing.clients.use', $free->client), ['next' => 'visit'])
        ->assertRedirect(route('marketing.visits.create', ['client' => $free->client_id]));
    $this->actingAs($bea)->post(route('marketing.clients.use', $taken->client))
        ->assertInertiaFlash('toast.message', 'Nina Valdez owns this lead. Ask them to record it.');

    expect($free->refresh()->owner_id)->toBe($bea->id)
        ->and($taken->refresh()->owner_id)->not->toBe($bea->id);
});

test('a client needs a name, a real phone number and how they reached Regray', function () {
    $this->actingAs(staff(Role::Marketing))->post(route('marketing.clients.store'), ['phone' => '123', 'source' => 'chat'])
        ->assertSessionHasErrors(['full_name', 'phone', 'source']);
});
