<?php

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Models\Client;
use App\Services\LeadService;
use App\Services\ShowroomBookingService;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;

test('work that waits for 24 hours reminds the right person, once', function () {
    Carbon::setTestNow(LocalTime::parse('2027-03-01', '09:00')->utc());
    $bea = staff(Role::Marketing);
    $nina = staff(Role::Marketing);
    $paolo = staff(Role::Sales);
    $visits = app(ShowroomBookingService::class);

    leadOf();
    $mine = leadOf($bea, 'Elena Cruz', phone: '09175550119');
    inquiryOf($mine);
    $visits->book($mine, $bea, LocalTime::parse('2027-03-10', '11:00'), null);
    $asked = $visits->book($mine, $bea, LocalTime::parse('2027-03-11', '11:00'), null);
    $visits->assign($asked, $bea, $paolo);

    $count = fn ($user, string $type): int => $user->notifications()->where('type', $type)->count();

    $this->travel(23)->hours();
    $this->artisan('work:remind')->assertSuccessful();
    expect($count($bea, 'reminder.lead'))->toBe(0);

    $this->travel(2)->hours();
    $this->artisan('work:remind');
    $this->artisan('work:remind');

    expect($count($bea, 'reminder.lead'))->toBe(1)
        ->and($count($nina, 'reminder.lead'))->toBe(1)
        ->and($count($bea, 'reminder.inquiry'))->toBe(1)
        ->and($count($nina, 'reminder.inquiry'))->toBe(0)
        ->and($count($bea, 'reminder.visit'))->toBe(1)
        ->and($count($paolo, 'reminder.visit'))->toBe(1);
});

test('a notification opens its page and is read after that', function () {
    $bea = staff(Role::Marketing);
    app(LeadService::class)->openFor(Client::create(['full_name' => 'Sofia Tan']), LeadSource::Chat);
    $notice = $bea->notifications()->sole();

    $this->actingAs(staff(Role::Marketing))->get(route('notifications.open', $notice->id))->assertNotFound();
    $this->actingAs($bea)->get(route('notifications.open', $notice->id))->assertRedirect(route('marketing.leads', absolute: false));

    expect($bea->unreadNotifications()->count())->toBe(0);
});
