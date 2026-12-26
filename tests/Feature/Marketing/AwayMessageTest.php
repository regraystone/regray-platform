<?php

use App\Enums\Role;
use App\Models\Conversation;
use App\Models\Holiday;
use App\Models\Message;
use App\Services\ConversationService;
use App\Support\LocalTime;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['messaging.away_reply' => true]);
    $this->bea = staff(Role::Marketing, 'Bea Navarro');
    $this->chats = app(ConversationService::class);
    $this->lead = leadOf($this->bea);
    $this->client = $this->lead->client->load(['lead', 'user']);
    $this->chat = $this->chats->teamChat($this->client);
    $this->write = function (string $at, ?Conversation $chat = null): void {
        $this->travelTo(LocalTime::parse(...explode(' ', $at)));
        $this->chats->send($chat ?? $this->chat, $this->client->user, 'Hello, is anyone there?');
    };
    $this->away = fn (?Conversation $chat = null) => ($chat ?? $this->chat)->messages()->where('type', Message::AWAY)->count();
});

test('a client who writes in business hours gets no away message', function (string $at) {
    ($this->write)($at);

    expect(($this->away)())->toBe(0);
})->with(['at opening' => '2027-03-03 10:00', 'just before closing' => '2027-03-03 17:59']);

test('a client who writes after hours gets one away message for the whole evening', function () {
    ($this->write)('2027-03-03 18:00');
    ($this->write)('2027-03-03 23:30');
    ($this->write)('2027-03-04 09:59');

    expect(($this->away)())->toBe(1)
        ->and($this->chat->messages()->where('type', Message::AWAY)->value('body'))->toBe(ConversationService::AWAY);

    // The next evening is another closed stretch.
    ($this->write)('2027-03-04 18:30');
    expect(($this->away)())->toBe(2);
});

test('a holiday is closed all day, and its stretch runs from the evening before', function () {
    Holiday::create(['holiday_date' => '2027-04-09', 'name' => 'Araw ng Kagitingan']);

    ($this->write)('2027-04-08 20:00');
    ($this->write)('2027-04-09 14:00');
    expect(($this->away)())->toBe(1);

    ($this->write)('2027-04-10 11:00');
    expect(($this->away)())->toBe(1);
});

test('staff writing after hours get no away message, nor does a staff chat', function () {
    $this->travelTo(LocalTime::parse('2027-03-03', '21:00'));
    $this->chats->send($this->chat, $this->bea, 'We will call you tomorrow.');
    $direct = $this->chats->staffChat($this->bea, staff(Role::Sales, 'Paolo Santiago'));
    $this->chats->send($direct, $this->bea, 'Can you take this one?');

    expect(($this->away)())->toBe(0)->and(($this->away)($direct))->toBe(0);
});

test('it is off when the setting is off', function () {
    config(['messaging.away_reply' => false]);
    ($this->write)('2027-03-03 21:00');

    expect(($this->away)())->toBe(0);
});

test('a client in a group chat gets it too', function () {
    $inquiry = qualifiedFor(staff(Role::Sales, 'Paolo Santiago'), 'Elena Cruz');
    $chat = $inquiry->conversation;
    ($this->write)('2027-03-03 21:00', $chat);
    $this->chats->send($chat, $inquiry->client->user, 'Also, can we meet on Saturday?');

    expect(($this->away)($chat))->toBe(1);
});

test('staff see it as the team’s reply, and it is unread for nobody', function () {
    ($this->write)('2027-03-03 21:00');

    $this->actingAs($this->bea)->get(route('staff.inbox', ['chat' => $this->chat->id]), ['X-Background-Refresh' => '1'])->assertInertia(fn (Assert $page) => $page
        ->where('staff.counts.inbox', 1)
        ->where('chat.messages', fn ($messages) => collect($messages)->last()['sender'] === 'Regray Design Group'
            && collect($messages)->last()['role'] === 'Automatic reply'
            && collect($messages)->last()['can_change'] === false
            && collect($messages)->last()['mine'] === false));
});
