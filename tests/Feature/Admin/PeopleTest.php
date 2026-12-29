<?php

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ConversationMember;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Services\ConversationService;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
});

test('a claimed lead moves to another Marketing user with its chats, and both hear of it', function () {
    Notification::fake();
    [$bea, $nina] = [staff(Role::Marketing, 'Bea Navarro'), staff(Role::Marketing, 'Nina Valdez')];
    $lead = leadOf($bea);
    $team = app(ConversationService::class)->teamChat($lead->client);
    app(ConversationService::class)->addMember($team, $bea->id);

    $this->actingAs($this->admin)->post(route('admin.people.move', $lead), ['owner_id' => $nina->id, 'reason' => 'Bea is on leave'])->assertRedirect();

    expect($lead->refresh()->owner_id)->toBe($nina->id)
        ->and(ConversationMember::query()->where(['conversation_id' => $team->id, 'user_id' => $bea->id])->value('left_at'))->not->toBeNull()
        ->and(ConversationMember::query()->where(['conversation_id' => $team->id, 'user_id' => $nina->id])->whereNull('left_at')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'lead.reassigned')->sole()->reason)->toBe('Bea is on leave');

    Notification::assertSentTo($nina, fn (WorkNotice $notice): bool => $notice->kind === 'lead.reassigned');
    Notification::assertSentTo($bea, fn (WorkNotice $notice): bool => $notice->kind === 'lead.reassigned');
});

test('a lead moves only to Marketing, with a reason', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $lead = leadOf($bea);

    $this->actingAs($this->admin)->post(route('admin.people.move', $lead), ['owner_id' => staff(Role::Sales)->id, 'reason' => 'x'])->assertSessionHasErrors('owner_id');
    $this->post(route('admin.people.move', $lead), ['owner_id' => staff(Role::Marketing)->id, 'reason' => ''])->assertSessionHasErrors('reason');
    expect($lead->refresh()->owner_id)->toBe($bea->id);
});

test('the sales person of an inquiry is replaced, and the group chat follows', function () {
    Notification::fake();
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $kim = staff(Role::Sales, 'Kim Abad');
    $inquiry = qualifiedFor($paolo);

    $this->actingAs($this->admin)->post(route('admin.people.replace', $inquiry), ['role' => 'sales', 'user_id' => $kim->id, 'reason' => 'Paolo moved to another branch'])->assertRedirect();

    $inquiry->refresh()->load('staff.user');
    expect($inquiry->assigned(Role::Sales)?->is($kim))->toBeTrue()
        ->and(ConversationMember::query()->where(['conversation_id' => $inquiry->conversation->id, 'user_id' => $kim->id])->whereNull('left_at')->exists())->toBeTrue()
        ->and(ConversationMember::query()->where(['conversation_id' => $inquiry->conversation->id, 'user_id' => $paolo->id])->whereNull('left_at')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'inquiry.staff_replaced')->sole()->reason)->toBe('Paolo moved to another branch');

    // Paolo no longer opens it; Kim does.
    $this->actingAs($paolo)->get(route('sales.inquiries.show', $inquiry))->assertForbidden();
    $this->actingAs($kim)->get(route('sales.inquiries.show', $inquiry))->assertOk();
});

test('a closed inquiry keeps its team', function () {
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $inquiry = qualifiedFor($paolo);
    $inquiry->update(['status' => InquiryStatus::Cancelled]);

    $this->actingAs($this->admin)->post(route('admin.people.replace', $inquiry), ['role' => 'sales', 'user_id' => staff(Role::Sales)->id, 'reason' => 'x'])->assertRedirect();

    expect($inquiry->refresh()->load('staff.user')->assigned(Role::Sales)?->is($paolo))->toBeTrue();
});

test('a client on file who registers is linked to the new account, or kept apart', function () {
    Notification::fake();
    $lead = leadOf(staff(Role::Marketing, 'Bea Navarro'), 'Grace Uy', account: false, phone: '09175550188');
    $record = $lead->client;
    inquiryOf($lead);

    // Grace registers with the same phone.
    $grace = User::factory()->create(['name' => 'Grace Uy']);
    Client::create(['user_id' => $grace->id, 'full_name' => 'Grace Uy'])->savePhone('0917 555 0188');

    $this->actingAs($this->admin)->get(route('admin.people'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/people')
        ->has('links', 1)
        ->where('links.0.record.id', $record->id)
        ->where('links.0.account.id', $grace->id)
        ->where('links.0.by', ['phone'])
        ->where('staff.counts.links', 1));

    $this->post(route('admin.people.link', [$record, $grace]))->assertRedirect();

    expect($record->refresh()->user_id)->toBe($grace->id)
        ->and(Client::query()->where('user_id', $grace->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'client.linked')->exists())->toBeTrue();
    $this->get(route('admin.people'))->assertInertia(fn (Assert $page) => $page->has('links', 0));
});

test('a match said to be a different person stays hidden', function () {
    $record = leadOf(null, 'Grace Uy', account: false, phone: '09175550188')->client;
    $other = User::factory()->create(['name' => 'Grace Ong']);
    Client::create(['user_id' => $other->id, 'full_name' => 'Grace Ong'])->contacts()->create([
        'type' => ContactType::Phone, 'value' => ClientContact::normalize(ContactType::Phone, '09175550188'),
    ]);

    $this->actingAs($this->admin)->post(route('admin.people.dismiss', [$record, $other]))->assertRedirect();

    expect($record->refresh()->user_id)->toBeNull();
    $this->get(route('admin.people'))->assertInertia(fn (Assert $page) => $page->has('links', 0));
});

test('Marketing cannot move leads or link clients', function () {
    $bea = staff(Role::Marketing, 'Bea Navarro');
    $lead = leadOf($bea);

    $this->actingAs($bea)->post(route('admin.people.move', $lead), ['owner_id' => $bea->id, 'reason' => 'x'])->assertForbidden();
    $this->get(route('admin.people.leads'))->assertForbidden();
});
