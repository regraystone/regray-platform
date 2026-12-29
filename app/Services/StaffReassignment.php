<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Events\MarketingWorkChanged;
use App\Exceptions\ActionBlocked;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Inquiry;
use App\Models\InquiryStaff;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\WorkNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The Administrator changes who looks after a client: another Marketing user
 * for a claimed lead, or another sales person or draftsman for an inquiry.
 * Both need a reason, and the chats follow the change.
 */
class StaffReassignment
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ConversationService $chats,
    ) {}

    /** Its inquiries, bookings and chats move with the lead. */
    public function moveLead(User $by, Lead $lead, User $owner, string $reason): void
    {
        DB::transaction(function () use ($by, $lead, $owner, $reason): void {
            $lead = Lead::query()->whereKey($lead->id)->lockForUpdate()->with(['owner', 'client', 'inquiries.conversation'])->firstOrFail();
            $before = $lead->owner;

            if ($before === null) {
                throw new ActionBlocked("Nobody has claimed {$lead->client->full_name} yet. Marketing claims it from the unclaimed list.");
            }

            if ($before->is($owner)) {
                throw new ActionBlocked("{$owner->name} already owns this lead.");
            }

            $lead->update(['owner_id' => $owner->id]);

            $team = Conversation::query()->firstWhere('client_id', $lead->client_id);

            if ($team !== null) {
                $this->chats->removeMember($team, $before->id);
                $this->chats->addMember($team, $owner->id);
            }

            // The lead owner reads each group chat of its inquiries.
            foreach ($lead->inquiries as $inquiry) {
                if ($inquiry->conversation !== null) {
                    $this->chats->removeMember($inquiry->conversation, $before->id);
                    $this->chats->addMember($inquiry->conversation, $owner->id, ConversationMember::READER);
                }
            }

            $this->audit->record($by, 'lead.reassigned', $lead, ['owner' => [$before->name, $owner->name]], $reason);

            $owner->notify(new WorkNotice(
                'lead.reassigned',
                "{$lead->client->full_name} is your lead now",
                "{$by->name} moved this lead to you from {$before->name}. {$reason}",
                route('marketing.leads', absolute: false),
                "lead:{$lead->id}",
            ));
            $before->notify(new WorkNotice(
                'lead.reassigned',
                "{$lead->client->full_name} moved to {$owner->name}",
                "{$by->name} moved this lead. {$reason}",
                subject: "lead:{$lead->id}",
            ));

            MarketingWorkChanged::dispatch();
        });
    }

    /** Another sales person, another draftsman, or both, for one reason. */
    public function changeTeam(User $by, Inquiry $inquiry, ?User $sales, ?User $draftsman, string $reason): void
    {
        DB::transaction(function () use ($by, $inquiry, $sales, $draftsman, $reason): void {
            foreach ([[Role::Sales, $sales], [Role::Draftsman, $draftsman]] as [$role, $person]) {
                if ($person !== null) {
                    $this->replaceStaff($by, $inquiry, $role, $person, $reason);
                }
            }
        });
    }

    /** The new person joins the group chat, and the one replaced leaves it. */
    private function replaceStaff(User $by, Inquiry $inquiry, Role $role, User $person, string $reason): void
    {
        DB::transaction(function () use ($by, $inquiry, $role, $person, $reason): void {
            $inquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->with(['client', 'projects', 'conversation'])->firstOrFail();

            if (! in_array($inquiry->status, InquiryStatus::open(), true)) {
                throw new ActionBlocked("{$inquiry->reference} is {$inquiry->status->label()}, so its team stays as it was.");
            }

            $current = InquiryStaff::query()->where('inquiry_id', $inquiry->id)->where('role', $role)->whereNull('removed_at')->with('user')->first();

            if ($current === null) {
                throw new ActionBlocked("{$inquiry->reference} has no {$role->label()} yet. Marketing assigns one when they qualify it.");
            }

            if ($current->user_id === $person->id) {
                throw new ActionBlocked("{$person->name} is already the {$role->label()} on {$inquiry->reference}.");
            }

            $current->update(['removed_at' => now(), 'reason' => $reason]);
            InquiryStaff::create([
                'inquiry_id' => $inquiry->id,
                'user_id' => $person->id,
                'role' => $role,
                'assigned_by' => $by->id,
                'assigned_at' => now(),
            ]);

            if ($inquiry->conversation !== null) {
                $this->chats->removeMember($inquiry->conversation, $current->user_id);
                $this->chats->addMember($inquiry->conversation, $person->id);
                $this->chats->post($inquiry->conversation, "{$person->name} is the {$role->label()} now, in place of {$current->user->name}.");
            }

            $this->audit->record($by, 'inquiry.staff_replaced', $inquiry, [
                $role === Role::Sales ? 'sales' : 'draftsman' => [$current->user->name, $person->name],
            ], $reason);

            $person->notify(new WorkNotice(
                'inquiry.qualified',
                "You are assigned to {$inquiry->reference}",
                "{$inquiry->title()} for {$inquiry->client->full_name}. You take over from {$current->user->name}.",
                app(WorkNotifier::class)->inquiryUrl($person, $inquiry),
                "inquiry:{$inquiry->id}",
            ));
            Notification::send([$current->user], new WorkNotice(
                'inquiry.staff_replaced',
                "{$inquiry->reference} moved to {$person->name}",
                "{$by->name} replaced you as {$role->label()}. {$reason}",
                subject: "inquiry:{$inquiry->id}",
            ));
        });
    }
}
