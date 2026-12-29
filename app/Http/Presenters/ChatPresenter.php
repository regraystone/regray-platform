<?php

namespace App\Http\Presenters;

use App\Enums\ConversationType;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Quotation;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\PrivateFiles;
use App\Services\ScheduleService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\SalesStep;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Chats as the inbox shows them. */
class ChatPresenter
{
    /**
     * What message() reads.
     *
     * @return array<int|string, mixed>
     */
    public static function load(): array
    {
        return [
            'sender.roles', 'files', 'replyTo.sender', 'replyTo.files',
            // The answer to a schedule, and whether a newer one replaced it.
            'card.subject' => fn (MorphTo $subject) => $subject->morphWith([Schedule::class => ['projects', 'response', 'inquiry.projects', 'inquiry.schedules.projects', 'inquiry.schedules.response']]),
        ];
    }

    /**
     * Needs client, inquiry.projects, inquiry.client, members.user,
     * latestMessage.files and latestMessage.sender.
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
            // A group chat is named after its project, so its picture shows the client.
            'person' => $chat->inquiry?->client->full_name ?? self::name($chat, $user),
            'time' => $message === null ? null : self::shortTime($message),
            'preview' => $message === null ? 'No messages yet' : self::who($chat, $message, $user).self::preview($message),
            'unread' => $unread,
            'muted' => self::member($chat, $user)?->muted_at !== null,
        ];
    }

    public static function name(Conversation $chat, User $user): string
    {
        return match ($chat->type) {
            ConversationType::Team => $chat->client->full_name ?? 'Client',
            ConversationType::Inquiry => match (true) {
                $chat->inquiry === null => 'Inquiry',
                // The lead owner, the Owner and the Administrator read many inquiries, so theirs also say whose it is.
                $user->isAdministrator() || self::member($chat, $user)?->role !== ConversationMember::MEMBER => "{$chat->inquiry->reference}, {$chat->inquiry->client->full_name}",
                default => $chat->inquiry->title(),
            },
            ConversationType::Staff => $chat->members->first(fn (ConversationMember $member): bool => $member->user_id !== $user->id)->user->name ?? 'Team',
        };
    }

    /** "INQ-1162. Andrea, Paolo, Lea. Bea can read." */
    public static function members(Conversation $chat): string
    {
        [$readers, $members] = $chat->members
            ->sortBy('id')
            ->partition(fn (ConversationMember $member): bool => $member->role === ConversationMember::READER);
        $names = fn (Collection $people): Collection => $people->map(fn (ConversationMember $member): string => self::firstName($member->user))->values();

        return ($chat->inquiry === null ? '' : "{$chat->inquiry->reference}. ")
            .$names($members)->implode(', ').'.'
            .($readers->isEmpty() ? '' : " {$names($readers)->join(', ', ' and ')} can read.");
    }

    /**
     * Needs load(), and the members of the chat.
     *
     * @return array<string, mixed>
     */
    public static function message(Message $message, User $user, Conversation $chat, bool $canSend): array
    {
        $isMine = $message->sender_id === $user->id;
        $readers = $isMine
            ? $chat->members->filter(fn (ConversationMember $member): bool => $member->user_id !== $user->id && $member->last_read_message_id >= $message->id)
            : new Collection;

        return [
            'id' => $message->id,
            'mine' => $isMine,
            'system' => $message->type === Message::SYSTEM,
            // The away message reads as the team's, though nobody sent it.
            'sender' => $message->type === Message::AWAY ? 'Regray Design Group' : $message->sender?->name,
            'role' => match (true) {
                $message->type === Message::AWAY => 'Automatic reply',
                $message->sender === null => null,
                default => self::role($message->sender),
            },
            'body' => $message->body,
            'files' => array_values($message->files->map(fn (File $file): array => PrivateFiles::present($file))->all()),
            'card' => $message->type === Message::CARD ? self::card($message) : null,
            'reply_to' => self::replyTo($message),
            'day' => match (LocalTime::since($message->created_at)) {
                'today' => 'Today',
                'yesterday' => 'Yesterday',
                default => LocalTime::from($message->created_at)->format('l, F j'),
            },
            'time' => LocalTime::clock($message->created_at),
            'edited' => $message->edited_at !== null,
            'can_change' => $isMine && $canSend && $message->type === Message::TEXT,
            'seen' => $readers->isNotEmpty(),
            'read_by' => $chat->type === ConversationType::Inquiry
                ? $readers->map(fn (ConversationMember $member): string => self::firstName($member->user))->values()->join(', ', ' and ')
                : null,
        ];
    }

    public static function preview(Message $message): string
    {
        if (filled($message->body)) {
            return Str::limit((string) $message->body, 80);
        }

        return $message->files->count() === 1 ? '1 file' : "{$message->files->count()} files";
    }

    /**
     * The inquiry beside its group chat: where it stands, its projects and who
     * is in the chat.
     *
     * @return array<string, mixed>
     */
    public static function group(Conversation $chat, Inquiry $inquiry, ?string $url, bool $canQuote): array
    {
        $step = SalesStep::of($inquiry);

        return [
            'reference' => $inquiry->reference,
            'url' => $url,
            'status' => ['label' => $inquiry->status->label(), 'tone' => $inquiry->status->tone()],
            'next' => $step->text,
            'quote' => $canQuote ? SalesInquiryPresenter::quote($inquiry, $inquiry->latestQuotation()) : null,
            'projects' => array_values($inquiry->projects->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'note' => $project->items->map(fn ($item): string => $item->product->name)->unique()->implode(', ') ?: ($project->application->name ?? $project->service->name),
                'photo' => QuotationPresenter::photo($project),
            ])->all()),
            'members' => array_values($chat->members->sortBy('id')->map(fn (ConversationMember $member): array => [
                'name' => $member->user->name,
                'role' => self::role($member->user).($member->role === ConversationMember::READER ? ', can read' : ''),
            ])->all()),
        ];
    }

    /** @return array{sender: string, body: string}|null */
    private static function replyTo(Message $message): ?array
    {
        if ($message->reply_to_id === null) {
            return null;
        }

        return $message->replyTo === null
            ? ['sender' => '', 'body' => 'This message was deleted.']
            : ['sender' => $message->replyTo->sender->name ?? 'Regray', 'body' => self::preview($message->replyTo)];
    }

    /**
     * The quotation, site visit, schedule, payment request or payment a card shows, as it is now.
     *
     * @return array<string, mixed>|null
     */
    private static function card(Message $message): ?array
    {
        $subject = $message->card?->subject;

        // A quotation the owner has not approved never shows here.
        if ($subject instanceof Quotation && $subject->isApprovedByOwner()) {
            $letter = $subject->letters->first();
            $state = $subject->state();

            return [
                'kind' => 'quotation',
                'title' => $subject->inquiry->title(),
                'text' => 'Total '.Money::pesos($subject->total).'.'.($subject->valid_until === null ? '' : ' Valid until '.$subject->valid_until->format('M j, Y').'.'),
                'badges' => [
                    ['label' => 'Approved by owner', 'tone' => 'green'],
                    ...($state === QuotationState::WithClient ? [] : [['label' => $state->label(), 'tone' => $state->tone()]]),
                ],
                'file' => $letter === null ? null : PrivateFiles::present($letter),
            ];
        }

        if ($subject instanceof SiteVisit) {
            $state = $subject->state();

            return [
                'kind' => 'visit',
                'title' => LocalTime::day($subject->starts_at).', '.LocalTime::clock($subject->starts_at).' to '.LocalTime::clock($subject->ends_at),
                'text' => $subject->inquiry->address?->line() ?? '',
                'badges' => [['label' => $state->label(), 'tone' => $state->tone()]],
                'file' => null,
            ];
        }

        if ($subject instanceof Schedule) {
            $ends = $subject->endsOn();

            return [
                'kind' => 'schedule',
                'title' => LocalTime::day($subject->delivery_starts_at).', '.LocalTime::clock($subject->delivery_starts_at),
                'text' => $ends === null ? '' : 'Done by '.$ends->format('D, M j').'.',
                'badges' => [match (true) {
                    $subject->inquiry->approvedSchedule()?->is($subject) === true => ['label' => 'Approved', 'tone' => 'green'],
                    $subject->inquiry->latestSchedule()?->is($subject) !== true => ['label' => 'Replaced', 'tone' => 'slate'],
                    $subject->response !== null => ['label' => 'Another date asked', 'tone' => 'rose'],
                    ScheduleService::lapsed($subject->inquiry) => ['label' => 'Dates passed', 'tone' => 'rose'],
                    default => ['label' => 'Waiting for the client', 'tone' => 'amber'],
                }],
                'file' => null,
            ];
        }

        if ($subject instanceof PaymentRequest) {
            $isPaid = $subject->payments->filter(fn (Payment $payment): bool => $payment->confirmed_at !== null)->sum('amount') >= $subject->amount;

            return [
                'kind' => 'payment',
                'title' => Money::pesos($subject->amount),
                'text' => "{$subject->name()} for {$subject->quotation->inquiry->title()}.",
                'badges' => [match (true) {
                    $isPaid => ['label' => 'Paid', 'tone' => 'green'],
                    $subject->cancelled_at !== null => ['label' => 'Cancelled', 'tone' => 'slate'],
                    default => ['label' => 'Waiting for payment', 'tone' => 'amber'],
                }],
                'file' => $subject->billingFile === null ? null : PrivateFiles::present($subject->billingFile),
            ];
        }

        if ($subject instanceof Payment) {
            return [
                'kind' => 'payment',
                'title' => Money::pesos($subject->amount),
                'text' => "{$subject->request->name()}, {$subject->howPaid()}".($subject->received_at === null ? '' : ', '.LocalTime::shortDay($subject->received_at)).'.',
                'badges' => [$subject->correction === null ? ['label' => 'Received', 'tone' => 'green'] : ['label' => 'Corrected', 'tone' => 'slate']],
                'file' => $subject->receipt === null ? null : PrivateFiles::present($subject->receipt),
            ];
        }

        return null;
    }

    private static function who(Conversation $chat, Message $message, User $user): string
    {
        return match (true) {
            $message->sender === null => '',
            $message->sender_id === $user->id => 'You: ',
            $chat->type === ConversationType::Inquiry => self::firstName($message->sender).': ',
            default => '',
        };
    }

    private static function member(Conversation $chat, User $user): ?ConversationMember
    {
        return $chat->members->firstWhere('user_id', $user->id);
    }

    private static function role(User $user): string
    {
        return Role::tryFrom((string) $user->getRoleNames()->first())?->label() ?? 'Client';
    }

    private static function firstName(User $user): string
    {
        return explode(' ', $user->name)[0];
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
