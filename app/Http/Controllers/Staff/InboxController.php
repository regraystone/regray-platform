<?php

namespace App\Http\Controllers\Staff;

use App\Enums\BookingStatus;
use App\Enums\ContactType;
use App\Enums\ConversationType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ChatPresenter;
use App\Http\Requests\Staff\MessageRequest;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Queries\SalesWork;
use App\Queries\UnreadChats;
use App\Services\ConversationService;
use App\Services\WorkNotifier;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InboxController extends Controller
{
    /** How many messages a chat opens with, and how many more each scroll to the top adds. */
    private const int MESSAGES = 50;

    /** shortcut: the most messages a chat shows, fetch by page when chats grow longer. */
    private const int MOST_MESSAGES = 1000;

    public function index(Request $request, UnreadChats $work, ConversationService $conversations): Response
    {
        $user = $request->user();
        $search = trim($request->string('q')->toString());
        $filters = $this->filters($user);
        $filter = $request->string('filter')->toString();
        $filter = in_array($filter, $filters, true) ? $filter : 'all';

        $selected = $request->integer('chat') > 0
            ? Conversation::query()->with(['members.user.roles', 'client.lead.owner', 'client.user', 'client.contacts', 'inquiry.client', 'inquiry.projects'])->find($request->integer('chat'))
            : null;

        if ($selected !== null) {
            Gate::authorize('view', $selected);

            // A page refreshing itself in a background tab has not been read.
            if ($request->header('X-Background-Refresh') === null) {
                $conversations->markRead($selected, $user);
            }
        }

        $unread = $work->byChat($user);
        // The open chat was just read, and stays in the list of unread ones.
        $chats = $this->chats($user, $search, $filter, [...array_keys($unread), ...($selected === null ? [] : [$selected->id])]);
        $isUnclaimed = fn (Conversation $chat): bool => $chat->type === ConversationType::Team && $chat->client?->lead?->owner_id === null;

        return Inertia::render('staff/inbox', [
            'search' => $search,
            'filter' => $filter,
            'filters' => $filters,
            'groups' => [
                'unclaimed' => $this->rows($user, $unread, $chats->filter($isUnclaimed)),
                'clients' => $this->rows($user, $unread, $chats->reject($isUnclaimed)->filter(fn (Conversation $chat): bool => $chat->type !== ConversationType::Staff)),
                'team' => $this->rows($user, $unread, $chats->filter(fn (Conversation $chat): bool => $chat->type === ConversationType::Staff)),
            ],
            'chat' => $selected === null ? null : $this->present($selected, $user, $request->integer('show', self::MESSAGES)),
            'colleagues' => ! $user->can(Permission::ChatsDirect->value) ? null : User::query()
                ->whereHas('roles', fn (Builder $role) => $role->where('name', '!=', 'client'))
                ->whereKeyNot($user->id)
                ->active()
                ->with('roles')
                ->orderBy('name')
                ->get()
                ->map(fn (User $person): array => ['id' => $person->id, 'name' => $person->name, 'role' => $this->role($person)]),
        ]);
    }

    public function send(MessageRequest $request, Conversation $conversation, ConversationService $conversations): RedirectResponse
    {
        $data = $request->validated();
        $conversations->send($conversation, $request->user(), $data['body'] ?? null, array_values($data['files'] ?? []), isset($data['reply_to_id']) ? (int) $data['reply_to_id'] : null);

        return back();
    }

    /** Asks the client to send the inquiry form themselves. */
    public function askForForm(Request $request, Conversation $conversation, ConversationService $conversations): RedirectResponse
    {
        Gate::authorize('send', $conversation);
        abort_unless($conversation->type === ConversationType::Team, 404);

        $conversations->send($conversation, $request->user(), 'Please send us the details of your project with the inquiry form in your Regray account. You can add up to five projects at the same site, with drawings or photos.');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The client has been asked to send the form.']);

        return back();
    }

    public function openStaffChat(Request $request, ConversationService $conversations): RedirectResponse
    {
        Gate::authorize(Permission::ChatsDirect->value);
        $request->validate(['user_id' => ['required', 'integer', Rule::notIn([$request->user()->id])]]);

        $person = User::query()->active()->findOrFail($request->integer('user_id'));
        abort_unless($person->isStaff(), 404);

        return to_route('staff.inbox', ['chat' => $conversations->staffChat($request->user(), $person)->id]);
    }

    /**
     * The filters above the list. Only who claims leads sees unclaimed chats.
     *
     * @return list<string>
     */
    private function filters(User $user): array
    {
        return $user->can(Permission::LeadsClaim->value) && ! $user->isAdministrator()
            ? ['all', 'unread', 'unclaimed', 'claimed', 'group']
            : ['all', 'unread', 'group'];
    }

    /**
     * The chats the user may read, latest message first. A search looks at
     * people's names and at the messages.
     *
     * @param  list<int>  $unread
     * @return Collection<int, Conversation>
     */
    private function chats(User $user, string $search, string $filter, array $unread): Collection
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $claimed = fn (Builder $lead) => $lead->whereNotNull('owner_id');

        return Conversation::query()
            ->where(fn (Builder $mine) => $mine
                ->whereHas('members', fn (Builder $member) => $member->where('user_id', $user->id))
                ->when($user->can(Permission::LeadsClaim->value) && ! $user->isAdministrator(), fn (Builder $query) => $query
                    ->orWhereHas('client.lead', fn (Builder $lead) => $lead->whereNull('owner_id')))
                ->when($user->can(Permission::ChatsReadAll->value), fn (Builder $query) => $query
                    ->orWhere('type', ConversationType::Inquiry)))
            ->whereHas('messages')
            ->when($filter === 'unread', fn (Builder $query) => $query->whereKey($unread))
            ->when($filter === 'unclaimed', fn (Builder $query) => $query->where('type', ConversationType::Team)->whereDoesntHave('client.lead', $claimed))
            ->when($filter === 'claimed', fn (Builder $query) => $query->where('type', ConversationType::Team)->whereHas('client.lead', $claimed))
            ->when($filter === 'group', fn (Builder $query) => $query->where('type', ConversationType::Inquiry))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->whereHas('messages', fn (Builder $message) => $message->where('body', 'ilike', $like))
                ->orWhereHas('client', fn (Builder $client) => $client->where('full_name', 'ilike', $like))
                ->orWhereHas('inquiry', fn (Builder $inquiry) => $inquiry->search($search))
                ->orWhereHas('members.user', fn (Builder $person) => $person->whereKeyNot($user->id)->where('name', 'ilike', $like))))
            ->with(['client.lead', 'inquiry.client', 'inquiry.projects', 'members.user', 'latestMessage.files', 'latestMessage.sender'])
            ->withMax('messages', 'created_at')
            ->orderByDesc('messages_max_created_at')
            ->limit(200)
            ->get();
    }

    /**
     * @param  array<int, int>  $unread
     * @param  Collection<int, Conversation>  $chats
     * @return list<array<string, mixed>>
     */
    private function rows(User $user, array $unread, Collection $chats): array
    {
        return array_values($chats->map(fn (Conversation $chat): array => ChatPresenter::row($chat, $user, $unread[$chat->id] ?? 0))->all());
    }

    /** @return array<string, mixed> */
    private function present(Conversation $chat, User $user, int $show): array
    {
        $show = max(self::MESSAGES, min(self::MOST_MESSAGES, $show));
        $messages = $chat->messages()->with(ChatPresenter::load())->latest('id')->limit($show + 1)->get();
        $canSend = $user->can('send', $chat);
        $mine = $chat->members->firstWhere('user_id', $user->id);

        $lead = $chat->client?->lead;
        $unclaimed = $chat->type === ConversationType::Team && $lead !== null && $lead->owner_id === null;

        return [
            'id' => $chat->id,
            'type' => $chat->type->value,
            'name' => ChatPresenter::name($chat, $user),
            'about' => match (true) {
                $unclaimed => 'Not claimed yet. Every Marketing person can read this chat.',
                $chat->type === ConversationType::Team => 'Your lead. Only you reply here.',
                $chat->type === ConversationType::Inquiry => $canSend ? ChatPresenter::members($chat) : ($chat->inquiry?->title() ?? '').'. You can read this chat, and Sales replies.',
                default => $this->role($chat->members->first(fn (ConversationMember $member): bool => $member->user_id !== $user->id)?->user),
            },
            'unclaimed' => $unclaimed,
            'lead_id' => $lead?->id,
            'can_send' => $canSend,
            'muted' => $mine === null ? null : $mine->muted_at !== null,
            'more' => $show < self::MOST_MESSAGES && $messages->count() > $show,
            'messages' => $messages->take($show)->reverse()->values()->map(fn (Message $message): array => ChatPresenter::message($message, $user, $chat, $canSend)),
            'client' => $chat->type === ConversationType::Team ? $this->client($chat) : null,
            'group' => $chat->inquiry === null ? null : $this->group($chat, $chat->inquiry, $user),
        ];
    }

    /** "Records Coordinator" */
    private function role(?User $person): string
    {
        return Role::tryFrom((string) $person?->getRoleNames()->first())?->label() ?? '';
    }

    /** @return array<string, mixed> */
    private function group(Conversation $chat, Inquiry $inquiry, User $user): array
    {
        $inquiry->loadMissing([...SalesWork::STEP, 'projects.service', 'projects.application', 'projects.items.product.images.file']);

        return ChatPresenter::group(
            $chat,
            $inquiry,
            $user->can('view', $inquiry) ? app(WorkNotifier::class)->inquiryUrl($user, $inquiry) : null,
            $user->can('quote', $inquiry),
        );
    }

    /** @return array<string, mixed>|null */
    private function client(Conversation $chat): ?array
    {
        $client = $chat->client;

        if ($client === null) {
            return null;
        }

        $phone = $client->contact(ContactType::Phone);
        $inquiries = $client->inquiries()->latest('id')->get(['id', 'reference']);
        $visit = ShowroomBooking::query()
            ->whereHas('lead', fn (Builder $lead) => $lead->where('client_id', $client->id))
            ->whereIn('status', BookingStatus::upcoming())
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->first();

        return [
            'id' => $client->id,
            'name' => $client->full_name,
            'account' => $client->user?->created_at === null ? 'No account' : 'Account made '.LocalTime::since($client->user->created_at),
            'phone' => $phone === null ? null : PhoneNumber::display($phone),
            'email' => match (true) {
                $client->user === null => $client->contact(ContactType::Email) === null ? 'None' : 'Not verified',
                $client->user->hasVerifiedEmail() => 'Verified',
                default => 'Not verified',
            },
            'inquiries' => $inquiries->pluck('reference')->all(),
            'visit' => $visit === null ? null : LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at),
        ];
    }
}
