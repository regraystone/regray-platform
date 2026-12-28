<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\Preorder;
use App\Models\ShowroomBooking;
use App\Notifications\WorkNotice;
use App\Services\WorkNotifier;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->inquiry = qualifiedFor($this->paolo);
});

test('a notice opens the page it is about, and is read', function () {
    $notice = $this->paolo->notifications()->sole();

    $this->actingAs($this->paolo)->get(route('staff.notifications'))->assertInertia(fn (Assert $page) => $page->where('counts', ['all' => 1, 'unread' => 1]));
    $this->get(route('notifications.open', $notice))->assertRedirect(route('sales.inquiries.show', $this->inquiry, absolute: false));
    expect($notice->refresh()->read_at)->not->toBeNull();

    $this->actingAs(staff(Role::Sales))->get(route('notifications.open', $notice))->assertNotFound();
});

test('one switch turns the emails off and on', function () {
    expect($this->paolo->wantsEmail())->toBeTrue();

    $this->actingAs($this->paolo)->post(route('staff.notifications.email'), ['on' => false])->assertSessionHasNoErrors();
    expect($this->paolo->refresh()->wantsEmail())->toBeFalse();

    $this->post(route('staff.notifications.email'), ['on' => true]);
    expect($this->paolo->refresh()->wantsEmail())->toBeTrue();
});

test('a client is always emailed about their inquiry, whatever their switch says', function () {
    $client = $this->inquiry->client->user;
    expect($client->wantsEmail())->toBeFalse();
    Notification::fake();
    $preorder = new Preorder;

    $notifier = app(WorkNotifier::class);
    $notifier->qualified($this->inquiry, $this->paolo, staff(Role::Draftsman));
    offeredFor($this->inquiry, $this->paolo);
    $notifier->preorderDateChanged($preorder, $this->inquiry, 'Taj Mahal', 'June 1, 2027', 'Late boat.', $this->paolo);
    $notifier->inquiryDelayed($this->inquiry, $this->paolo, 'Late boat.');
    $notifier->inquiryCompleted($this->inquiry, $this->paolo);
    $notifier->inquiryCancelled($this->inquiry, $this->paolo);

    $visit = ShowroomBooking::query()->create(['lead_id' => $this->inquiry->client->lead->id, 'sales_id' => $this->paolo->id, 'status' => BookingStatus::Confirmed, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour()]);
    $notifier->visitChanged($visit, $this->paolo, 'The showroom is busy.');

    foreach (['visit.changed', 'inquiry.qualified', 'quotation.ready', 'preorder.date_changed', 'inquiry.delayed', 'inquiry.completed', 'inquiry.cancelled'] as $kind) {
        Notification::assertSentTo($client, WorkNotice::class, fn (WorkNotice $notice, array $channels): bool => $notice->kind === $kind && in_array('mail', $channels, true));
    }
});
