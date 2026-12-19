<?php

namespace App\Http\Presenters;

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\File;
use App\Models\Message;
use App\Models\User;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use Illuminate\Support\Str;

/** Chats as the inbox shows them. */
class ChatPresenter
{
    /**
     * Needs client, inquiry.projects, inquiry.client, members.user and latestMessage.files.
     *
     * @return array<string, mixed>
     */
    public static function row(Conversation $chat, User $user, int $unread): array
    {
        $message = $chat->latestMessage;

        return [
            'id' => $chat->id,
            'lead_id' => $chat->client?->lead?->id,
            'name' => self::name($chat, $user),
            'time' => $message === null ? null : self::shortTime($message),
            'preview' => $message === null ? 'No messages yet' : ($message->sender_id === $user->id ? 'You: ' : '').self::preview($message),
            'unread' => $unread,
        ];
    }

    public static function name(Conversation $chat, User $user): string
    {
        return match ($chat->type) {
            ConversationType::Team => $chat->client->full_name ?? 'Client',
            ConversationType::Inquiry => $chat->inquiry === null ? 'Inquiry' : "{$chat->inquiry->reference}, {$chat->inquiry->client->full_name}",
            ConversationType::Staff => $chat->members->first(fn (ConversationMember $member): bool => $member->user_id !== $user->id)->user->name ?? 'Team',
        };
    }

    /** @return array<string, mixed> */
    public static function message(Message $message, User $user, int $readUpTo): array
    {
        $local = LocalTime::from($message->created_at);

        return [
            'id' => $message->id,
            'mine' => $message->sender_id === $user->id,
            'system' => $message->type === Message::SYSTEM,
            'sender' => $message->sender?->name,
            'body' => $message->body,
            'files' => array_values($message->files->map(fn (File $file): array => PrivateFiles::present($file))->all()),
            'day' => match (LocalTime::since($message->created_at)) {
                'today' => 'Today',
                'yesterday' => 'Yesterday',
                default => LocalTime::day($message->created_at),
            },
            'time' => $local->format('g:i A'),
            'seen' => $message->sender_id === $user->id && $message->id <= $readUpTo,
        ];
    }

    private static function preview(Message $message): string
    {
        if (filled($message->body)) {
            return Str::limit((string) $message->body, 80);
        }

        return $message->files->count() === 1 ? '1 file' : "{$message->files->count()} files";
    }

    /** "12 min", "2:31 PM", "Yesterday" or "Dec 12". */
    private static function shortTime(Message $message): string
    {
        $minutes = (int) abs($message->created_at->diffInMinutes(now()));
        $since = LocalTime::since($message->created_at);

        return match (true) {
            $minutes < 1 => 'Now',
            $minutes < 60 => "{$minutes} min",
            $since === 'today' => LocalTime::clock($message->created_at),
            default => ucfirst($since),
        };
    }
}
