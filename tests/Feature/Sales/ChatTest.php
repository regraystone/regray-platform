<?php

use App\Enums\QuotationDecision;
use App\Enums\Role;
use App\Events\ConversationTyping;
use App\Jobs\EmailUnreadChat;
use App\Services\ConversationService;
use App\Services\PrivateFiles;
use App\Services\QuotationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->paolo = staff(Role::Sales, 'Paolo Santiago');
    $this->lea = staff(Role::Draftsman, 'Lea Gomez');
    $this->inquiry = qualifiedFor($this->paolo, draftsman: $this->lea, marketing: $this->bea);
    $this->client = $this->inquiry->client->user;
    $this->chat = $this->inquiry->conversation;
    $this->chats = app(ConversationService::class);
});

test('the team writes in the group chat, and the lead owner only reads', function () {
    $this->actingAs($this->paolo)->post(route('staff.inbox.send', $this->chat), ['body' => 'Good morning.'])->assertSessionHasNoErrors();
    $this->actingAs($this->lea)->post(route('staff.inbox.send', $this->chat), ['body' => 'I measured it.'])->assertSessionHasNoErrors();
    $this->actingAs($this->bea)->get(route('staff.inbox', ['chat' => $this->chat->id]))->assertInertia(fn (Assert $page) => $page->where('chat.can_send', false));
    $this->post(route('staff.inbox.send', $this->chat), ['body' => 'Hi'])->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get(route('staff.inbox', ['chat' => $this->chat->id]))->assertForbidden();
});

test('Sales filters the chats by unread and group only', function () {
    $this->chats->send($this->chat, $this->client, 'Hello?');
    $colleague = $this->chats->staffChat($this->paolo, $this->lea);
    $this->chats->send($colleague, $this->lea, 'The drawing is ready.');
    $this->chats->markRead($this->chat, $this->paolo);

    $this->actingAs($this->paolo)->get(route('staff.inbox', ['filter' => 'unclaimed']))
        ->assertInertia(fn (Assert $page) => $page->where('filter', 'all')->where('filters', ['all', 'unread', 'group']));

    expect(inboxChats($this->paolo, ['filter' => 'unread']))->toBe([$colleague->id])
        ->and(inboxChats($this->paolo, ['filter' => 'group']))->toBe([$this->chat->id])
        // A filter of another role shows the person's own chats, and nothing more.
        ->and(inboxChats($this->paolo, ['filter' => 'unclaimed']))->toEqualCanonicalizing([$this->chat->id, $colleague->id]);
});

test('a reply points to a message of the same chat', function () {
    $asked = $this->chats->send($this->chat, $this->client, 'Is it safe for a bathroom?');
    $elsewhere = $this->chats->send(qualifiedFor($this->paolo, 'Marco Reyes')->conversation, $this->paolo, 'Hello');
    $send = fn (int $to) => $this->actingAs($this->paolo)->post(route('staff.inbox.send', $this->chat), ['body' => 'Yes, once sealed.', 'reply_to_id' => $to]);

    $send($asked->id)->assertSessionHasNoErrors();
    expect($this->chat->messages()->latest('id')->first()->reply_to_id)->toBe($asked->id);
    $send($elsewhere->id)->assertSessionHasErrors('reply_to_id');
});

test('people edit and delete only their own messages, and the log keeps them', function () {
    $mine = $this->chats->send($this->chat, $this->paolo, 'Nine o’clock.');
    $theirs = $this->chats->send($this->chat, $this->client, 'Ten is better.');

    $this->actingAs($this->paolo)->put(route('staff.messages.update', $theirs), ['body' => 'Nine is fine.'])->assertForbidden();
    $this->delete(route('staff.messages.destroy', $theirs))->assertForbidden();

    $this->put(route('staff.messages.update', $mine), ['body' => 'Ten o’clock.'])->assertSessionHasNoErrors();
    expect($mine->refresh())->body->toBe('Ten o’clock.')->edited_at->not->toBeNull();
    $this->assertDatabaseHas('audit_log_values', ['field' => 'message', 'old_value' => 'Nine o’clock.', 'new_value' => 'Ten o’clock.']);

    $this->delete(route('staff.messages.destroy', $mine));
    $this->assertSoftDeleted($mine);
    $this->assertDatabaseHas('audit_logs', ['event' => 'chat.message_deleted', 'user_id' => $this->paolo->id]);
});

test('a message holds up to 50 MB of files', function () {
    $files = fn (int $count): array => array_map(fn (int $number) => UploadedFile::fake()->create("photo-{$number}.pdf", 9000, 'application/pdf'), range(1, $count));
    $send = fn (int $count) => $this->actingAs($this->paolo)->post(route('staff.inbox.send', $this->chat), ['files' => $files($count)]);

    $send(6)->assertSessionHasErrors('files');
    $send(5)->assertSessionHasNoErrors();
});

test('a muted chat is not counted and sends no email', function () {
    Queue::fake([EmailUnreadChat::class]);
    $this->actingAs($this->paolo)->post(route('staff.inbox.mute', $this->chat), ['muted' => true]);
    $this->chats->send($this->chat, $this->client, 'Hello?');

    Queue::assertPushed(EmailUnreadChat::class, 2);
    $this->get(route('sales.home'))->assertInertia(fn (Assert $page) => $page->where('staff.counts.inbox', 0));
    $this->post(route('staff.inbox.mute', $this->chat), ['muted' => false]);
    $this->get(route('sales.home'))->assertInertia(fn (Assert $page) => $page->where('staff.counts.inbox', 1));
});

test('what the system posts does not hold back the email about a client’s message', function () {
    $this->chats->markRead($this->chat, $this->paolo);
    $this->chats->post($this->chat, 'Inquiry moved to Site visited');
    Queue::fake([EmailUnreadChat::class]);

    $this->chats->send($this->chat, $this->client, 'Hello?');
    Queue::assertPushed(EmailUnreadChat::class, fn (EmailUnreadChat $job): bool => $job->user->is($this->paolo));
});

test('typing is shown to the others in the chat only', function () {
    Event::fake([ConversationTyping::class]);

    $this->actingAs(staff(Role::Sales))->post(route('staff.inbox.typing', $this->chat))->assertForbidden();
    $this->actingAs($this->paolo)->post(route('staff.inbox.typing', $this->chat))->assertNoContent();

    Event::assertDispatched(function (ConversationTyping $event): bool {
        $channels = collect($event->broadcastOn())->map(fn ($channel): string => $channel->name)->all();

        return in_array("private-App.Models.User.{$this->client->id}", $channels, true) && ! in_array("private-App.Models.User.{$this->paolo->id}", $channels, true);
    });
});

test('the chat never says that a quotation waits for the owner', function () {
    $quotation = submittedFor($this->inquiry, $this->paolo);
    expect($this->chat->messages()->pluck('body')->implode(' '))->not->toContain('approval');

    app(QuotationService::class)->decide($quotation, staff(Role::Owner), QuotationDecision::Approved);
    expect($this->chat->messages()->latest('id')->first()->body)->toBe('Quotation R1');
    $this->actingAs($this->lea)->get(route('staff.inbox', ['chat' => $this->chat->id]))->assertOk();
    $this->get(PrivateFiles::present($quotation->letters()->sole())['url'])->assertOk();
});
