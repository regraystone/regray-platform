<?php

use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\SalesDemoSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

$pages = ['sales.home', 'sales.inquiries', 'sales.quotations.create', 'sales.visits'];

test('only Sales opens the Sales pages', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route($page))->assertForbidden();
    $this->actingAs(staff(Role::Marketing))->get(route($page))->assertForbidden();
    $this->actingAs(staff(Role::Draftsman))->get(route($page))->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get(route($page))->assertOk();
})->with($pages);

test('Marketing, Sales and the draftsman share the inbox, the calendar and the notifications', function (string $page) {
    $this->get(route($page))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route($page))->assertForbidden();

    foreach ([Role::Marketing, Role::Sales, Role::Draftsman] as $role) {
        $this->actingAs(staff($role))->get(route($page))->assertOk();
    }
})->with(['staff.inbox', 'staff.calendar', 'staff.notifications']);

test('the inquiries of a sales person open one page at a time', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $first = qualifiedFor($paolo);
    foreach (range(2, 11) as $number) {
        qualifiedFor($paolo, "Client {$number}");
    }
    qualifiedFor(staff(Role::Sales), 'Marco Reyes');

    $this->actingAs($paolo)->get(route('sales.inquiries', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)->where('inquiries.0.reference', $first->reference)
        ->where('paging', ['page' => 2, 'last' => 2, 'from' => 11, 'to' => 11, 'total' => 11]));

    $this->get(route('sales.inquiries', ['sort' => 'oldest']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.sort', 'oldest')->where('inquiries.0.reference', $first->reference));
});

test('a sales person sees only the inquiries assigned to them', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $mine = qualifiedFor($paolo);
    $other = qualifiedFor(staff(Role::Sales), 'Marco Reyes');

    $done = qualifiedFor($paolo, 'Grace Uy');
    $done->forceFill(['status' => InquiryStatus::Completed])->save();

    $this->actingAs($paolo)->get(route('sales.inquiries'))->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)->where('inquiries.0.reference', $mine->reference));
    $this->get(route('sales.inquiries', ['status' => 'completed']))->assertInertia(fn (Assert $page) => $page
        ->has('inquiries', 1)->where('inquiries.0.reference', $done->reference));
    $this->get(route('sales.inquiries.show', $mine))->assertOk();
    $this->get(route('sales.inquiries.show', $other))->assertForbidden();
    $this->get(route('staff.inquiries.edit', $other))->assertForbidden();
    $this->post(route('sales.quotations.store', $other))->assertForbidden();
});

test('the demo data fills every Sales page', function () {
    Storage::fake('local');
    $this->seed();
    $this->seed(SalesDemoSeeder::class);
    $paolo = User::query()->where('email', 'sales@example.com')->sole();

    $this->actingAs($paolo)->get(route('sales.home'))->assertInertia(fn (Assert $page) => $page->where('staff.counts.visits', 5));
    $this->get(route('sales.visits'))->assertOk();
});
