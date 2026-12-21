<?php

use App\Enums\LeadSource;
use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Services\LeadService;
use App\Services\QuotationService;
use App\Support\LocalTime;
use Database\Seeders\QuotationTermSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    (new QuotationTermSeeder)->run();
    $this->rafael = staff(Role::Owner, 'Rafael Lim');
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->quotations = app(QuotationService::class);
});

test('the report starts empty, on the last six months', function () {
    $this->travelTo(LocalTime::parse('2026-12-17', '10:00'));

    $this->actingAs($this->rafael)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->component('owner/reports')
        ->where('from', '2026-07-01')
        ->where('to', '2026-12-17')
        ->where('range', 'Jul 1 to Dec 17, 2026')
        ->where('quoted.count', 0)
        ->where('approved.percent', null)
        ->where('approval_time', null)
        ->where('leads.total', 0));
});

test('an inquiry counts once in what was quoted', function () {
    $this->travelTo(LocalTime::parse('2026-12-14', '08:00'));
    // Accepted by the client.
    $first = submittedFor(qualifiedFor($this->paolo, 'Andrea Villanueva', marketing: $this->bea), $this->paolo);
    $this->travel(4)->hours();
    $this->quotations->decide($first, $this->rafael, QuotationDecision::Approved);
    $this->quotations->respond($first->refresh(), $first->inquiry->client->user, QuotationResponseDecision::Approved);

    // Changed once, so only its second revision counts.
    $second = submittedFor(qualifiedFor($this->paolo, 'Oscar Medina', marketing: $this->bea), $this->paolo);
    $this->travel(6)->hours();
    $this->quotations->decide($second, $this->rafael, QuotationDecision::Approved);
    $this->quotations->respond($second->refresh(), $second->inquiry->client->user, QuotationResponseDecision::Changes, 'Another stone.');
    $revised = submittedFor($second->inquiry->refresh(), $this->paolo);
    $this->travel(2)->hours();
    $this->quotations->decide($revised, $this->rafael, QuotationDecision::Approved);

    // Still waits, so it is not quoted yet.
    submittedFor(qualifiedFor($this->paolo, 'Dana Robles', marketing: $this->bea), $this->paolo);

    $this->actingAs($this->rafael)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('quoted.count', 2)
        ->where('quoted.full', '₱79,564.80')
        ->where('quoted.short', '₱79,565')
        ->where('approved.full', '₱39,782.40')
        ->where('approved.percent', 50)
        // Four, six and two hours.
        ->where('approval_time', '4 hours'));

    $this->get(route('owner.reports', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertInertia(fn (Assert $page) => $page
        ->where('quoted.count', 0)
        ->where('approval_time', null)
        ->where('leads.total', 0));
});

test('leads are counted by source, and by what happened to them', function () {
    $lost = function (string $name, string $reason, int $number): void {
        app(LeadService::class)->markLost(inquiryOf(leadOf($this->bea, $name, phone: "0917555100{$number}", source: LeadSource::Phone)), $this->bea, $reason);
    };
    qualifiedFor($this->paolo, 'Andrea Villanueva', marketing: $this->bea);
    $lost('Tina Go', 'Price', 1);
    $lost('Leo Cruz', 'price.', 2);
    $lost('Mia Tan', 'No reply', 3);
    leadOf(null, 'Ramil Ong', phone: '09175551004');

    $this->actingAs($this->rafael)->get(route('owner.reports'))->assertInertia(fn (Assert $page) => $page
        ->where('leads.total', 5)
        ->where('leads.sources.0', ['label' => 'Phone', 'count' => 3])
        ->where('leads.sources.1', ['label' => 'Chat', 'count' => 2])
        ->where('leads.outcomes', [
            ['label' => 'Qualified', 'count' => 1],
            ['label' => 'Lost', 'count' => 3],
            ['label' => 'Still open', 'count' => 1],
        ])
        ->where('leads.reasons.0.count', 2)
        ->where('leads.reasons.1', ['label' => 'No reply', 'count' => 1]));
});

test('the last day comes after the first', function () {
    $this->actingAs($this->rafael)
        ->get(route('owner.reports', ['from' => '2026-12-10', 'to' => '2026-12-01']))
        ->assertSessionHasErrors('to');
});

test('only the Owner sees the reports', function (Role $role) {
    $this->actingAs(staff($role))->get(route('owner.reports'))->assertForbidden();
})->with([Role::Marketing, Role::Sales, Role::Draftsman]);
