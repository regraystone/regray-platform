<?php

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Events\ConversationUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ConversationService;
use App\Services\LeadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->nina = staff(Role::Marketing, 'Nina Valdez');
    $this->chats = app(ConversationService::class);
    $this->chatOf = function ($lead, string $body = 'Can onyx be used for a bar?'): Conversation {
        $chat = $this->chats->teamChat($lead->client->load(['lead', 'user']));
        $this->chats->send($chat, $lead->client->user, $body);

        return $chat->load('members');
    };
});

test('all Marketing reads an unclaimed chat, and only its owner after that', function () {
    $lead = leadOf();
    $chat = ($this->chatOf)($lead);
    $open = fn ($user) => $this->actingAs($user)->get(route('staff.inbox', ['chat' => $chat->id]));

    $open($this->bea)->assertOk()->assertInertia(fn (Assert $page) => $page->where('chat.unclaimed', true)->where('chat.can_send', false)->has('groups.unclaimed', 1));
    $open($this->nina)->assertOk();
    $this->actingAs($this->bea)->post(route('staff.inbox.send', $chat), ['body' => 'Hi'])->assertForbidden();

    app(LeadService::class)->claim($lead, $this->bea);

    $open($this->bea)->assertOk();
    $open($this->nina)->assertForbidden();
    $this->actingAs($this->bea)->post(route('staff.inbox.send', $chat), ['body' => 'Yes, it works well.'])->assertSessionHasNoErrors();
});

test('a client’s first message opens their lead from chat', function () {
    $lead = leadOf();
    $client = $lead->client;
    $lead->delete();

    ($this->chatOf)((object) ['client' => $client->refresh()]);

    expect($client->refresh()->lead)->source->toBe(LeadSource::Chat)->owner_id->toBeNull();
});

test('opening a chat reads it, except when a page refreshes itself in the background', function () {
    $chat = ($this->chatOf)(leadOf($this->bea));
    $page = route('staff.inbox', ['chat' => $chat->id]);

    $this->actingAs($this->bea)->get($page, ['X-Background-Refresh' => '1'])->assertInertia(fn (Assert $inbox) => $inbox->where('staff.counts.inbox', 1)->where('groups.clients.0.unread', 1));
    $this->get($page)->assertInertia(fn (Assert $inbox) => $inbox->where('staff.counts.inbox', 0)->where('groups.clients.0.unread', 0));
});

test('a chat opens with its latest messages, and scrolling up brings the ones before them', function () {
    $lead = leadOf($this->bea);
    $chat = ($this->chatOf)($lead, 'Message 1');
    $chat->messages()->createMany(array_map(fn (int $number): array => ['sender_id' => $lead->client->user_id, 'type' => Message::TEXT, 'body' => "Message {$number}"], range(2, 60)));
    $open = fn (array $query = []) => $this->actingAs($this->bea)->get(route('staff.inbox', ['chat' => $chat->id, ...$query]));

    $open()->assertInertia(fn (Assert $page) => $page->has('chat.messages', 50)->where('chat.messages.0.body', 'Message 11')->where('chat.messages.49.body', 'Message 60')->where('chat.more', true));
    $open(['show' => 100])->assertInertia(fn (Assert $page) => $page->has('chat.messages', 60)->where('chat.messages.0.body', 'Message 1')->where('chat.more', false));
});

test('a chat at the most messages it can show offers no more', function () {
    $lead = leadOf($this->bea);
    $chat = ($this->chatOf)($lead);
    Message::query()->insert(array_fill(0, 1000, ['conversation_id' => $chat->id, 'sender_id' => $lead->client->user_id, 'type' => Message::TEXT, 'body' => 'Hello', 'created_at' => now(), 'updated_at' => now()]));

    $this->actingAs($this->bea)->get(route('staff.inbox', ['chat' => $chat->id, 'show' => 1050]))
        ->assertInertia(fn (Assert $page) => $page->has('chat.messages', 1000)->where('chat.more', false));
});

test('a message goes live to the people in the chat only', function () {
    Event::fake([ConversationUpdated::class]);
    $lead = leadOf($this->bea);
    $chat = $this->chats->teamChat($lead->client->load('lead'));

    $this->actingAs($this->bea)->post(route('staff.inbox.send', $chat), ['body' => 'Good morning.']);

    Event::assertDispatched(function (ConversationUpdated $event) use ($lead): bool {
        $channels = collect($event->broadcastOn())->map(fn ($channel): string => $channel->name)->sort()->values()->all();

        return $channels === collect(["private-App.Models.User.{$this->bea->id}", "private-App.Models.User.{$lead->client->user_id}"])->sort()->values()->all();
    });
});

test('a message needs words or a file, and files stay private', function () {
    Storage::fake('local');
    $chat = ($this->chatOf)(leadOf($this->bea));

    $this->actingAs($this->bea)->post(route('staff.inbox.send', $chat), ['body' => ''])->assertSessionHasErrors('body');
    $this->post(route('staff.inbox.send', $chat), ['files' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertSessionHasErrors('files.0');
    $this->post(route('staff.inbox.send', $chat), ['files' => [UploadedFile::fake()->image('slab.jpg')]])->assertSessionHasNoErrors();

    $url = '';
    $this->get(route('staff.inbox', ['chat' => $chat->id]))->assertInertia(function (Assert $page) use (&$url) {
        $url = $page->toArray()['props']['chat']['messages'][1]['files'][0]['url'];
    });

    $this->get($url)->assertOk();
    $this->actingAs($this->nina)->get($url)->assertForbidden();
});

test('two staff members share one direct chat, empty or not', function () {
    $this->actingAs($this->bea)->post(route('staff.inbox.staff'), ['user_id' => $this->nina->id])->assertRedirect();
    $this->actingAs($this->nina)->post(route('staff.inbox.staff'), ['user_id' => $this->bea->id])->assertRedirect();

    $chat = Conversation::query()->sole();
    $this->actingAs($this->bea)->get(route('staff.inbox', ['chat' => $chat->id]))->assertOk();
    $this->actingAs(staff(Role::Marketing))->get(route('staff.inbox', ['chat' => $chat->id]))->assertForbidden();

    // Clients are not colleagues.
    $this->actingAs($this->bea)->post(route('staff.inbox.staff'), ['user_id' => leadOf()->client->user_id])->assertNotFound();
});

test('a search looks at names and messages', function () {
    ($this->chatOf)(leadOf($this->bea, 'Pia Lorenzo', phone: '09175550120'), 'Photos of the garden wall');
    ($this->chatOf)(leadOf($this->bea, 'Elena Cruz', phone: '09175550119'), 'Can you call me?');

    foreach (['garden', 'lorenzo'] as $text) {
        $this->actingAs($this->bea)->get(route('staff.inbox', ['q' => $text]))
            ->assertInertia(fn (Assert $page) => $page->has('groups.clients', 1)->where('groups.clients.0.name', 'Pia Lorenzo'));
    }
});

test('Marketing filters the chats by unread, unclaimed, claimed and group', function () {
    $unclaimed = ($this->chatOf)(leadOf(name: 'Jonas Herrera', phone: '09175550121'));
    $claimed = ($this->chatOf)(leadOf($this->bea, 'Elena Cruz', phone: '09175550119'));
    $group = qualifiedFor(staff(Role::Sales), marketing: $this->bea)->conversation;
    $this->chats->send($group, $group->inquiry->client->user, 'Is the drawing ready?');
    $colleague = $this->chats->staffChat($this->bea, $this->nina);
    $this->chats->send($colleague, $this->nina, 'Can you take Henry tomorrow?');
    $this->chats->markRead($claimed, $this->bea);

    $shown = fn (string $filter, array $more = []): array => inboxChats($this->bea, ['filter' => $filter, ...$more]);

    expect($shown('all'))->toEqualCanonicalizing([$unclaimed->id, $claimed->id, $group->id, $colleague->id])
        ->and($shown('unread'))->toEqualCanonicalizing([$group->id, $colleague->id])
        ->and($shown('unclaimed'))->toBe([$unclaimed->id])
        ->and($shown('claimed'))->toBe([$claimed->id])
        ->and($shown('group'))->toBe([$group->id])
        ->and($shown('claimed', ['q' => 'nobody']))->toBe([])
        // Opening an unread chat reads it, and it stays in the list while it is open.
        ->and($shown('unread', ['chat' => $group->id]))->toEqualCanonicalizing([$group->id, $colleague->id])
        ->and($shown('unread'))->toBe([$colleague->id]);
});

test('asking for the form writes to the client', function () {
    $chat = ($this->chatOf)(leadOf($this->bea));

    $this->actingAs($this->bea)->post(route('staff.inbox.ask-for-form', $chat))->assertRedirect();

    expect($chat->messages()->latest('id')->value('body'))->toContain('inquiry form');
});
