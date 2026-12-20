<?php

use App\Enums\Role;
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
