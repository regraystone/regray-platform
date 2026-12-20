<?php

use App\Enums\Role;
use App\Services\LeadService;
use App\Support\LocalTime;
use Inertia\Testing\AssertableInertia as Assert;

test('Home counts the user’s own leads from midnight in Manila', function () {
    $marketing = staff(Role::Marketing);
    $sales = staff(Role::Sales);
    $draftsman = staff(Role::Draftsman);
    $leads = app(LeadService::class);

    // 11:30 PM yesterday in Manila is still today in UTC, so it shows the day is Manila's.
    $this->travelTo(LocalTime::parse('2027-02-28', '23:30')->utc());
    $leads->qualify(inquiryOf(leadOf($marketing, 'Elena Cruz', phone: '09175550111')), $marketing, $sales, $draftsman);

    $this->travelTo(LocalTime::parse('2027-03-01', '07:00')->utc());
    $leads->qualify(inquiryOf(leadOf($marketing, 'Pia Lorenzo', phone: '09175550112')), $marketing, $sales, $draftsman);
    $leads->markLost(inquiryOf(leadOf($marketing, 'Ramil Ong', phone: '09175550113')), $marketing, 'Chose another supplier.');
    leadOf($marketing, 'Henry Sy', phone: '09175550114');
    $leads->qualify(inquiryOf(leadOf(staff(Role::Marketing), 'Nathan Vera', phone: '09175550115')), $marketing, $sales, $draftsman);

    $this->actingAs($marketing)->get(route('marketing.home'))->assertInertia(fn (Assert $page) => $page
        ->where('leadsToday', ['claimed' => 3, 'qualified' => 1, 'lost' => 1, 'open' => 1]));
});
