<?php

namespace App\Http\Presenters;

use App\Enums\ContactType;
use App\Enums\Role;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\InquiryNote;
use App\Models\InquiryProject;
use App\Models\InquiryStaff;
use App\Models\InquiryStatusHistory;
use App\Models\LeadNote;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\PhoneNumber;

/** Inquiries as the Marketing pages show them. */
class InquiryPresenter
{
    /** @return array{label: string, tone: string} */
    public static function status(Inquiry $inquiry): array
    {
        return ['label' => $inquiry->status->label(), 'tone' => $inquiry->status->tone()];
    }

    /** @return array<string, mixed> */
    public static function row(Inquiry $inquiry): array
    {
        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => self::status($inquiry),
            'sales' => $inquiry->assigned(Role::Sales)?->name,
            'sent' => LocalTime::shortDay($inquiry->created_at),
            'can_qualify' => $inquiry->awaitsDecision(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Inquiry $inquiry): array
    {
        $client = $inquiry->client;
        $phone = $client->contact(ContactType::Phone);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'status' => self::status($inquiry),
            'sent' => LocalTime::day($inquiry->created_at),
            'source' => $inquiry->source->label(),
            'property_type' => $inquiry->property_type?->label(),
            'delivery_method' => $inquiry->delivery_method->label(),
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'can_qualify' => $inquiry->awaitsDecision(),
            'address' => $inquiry->address === null ? null : [
                'line' => $inquiry->address->line(),
                'landmark' => $inquiry->address->landmark,
                'contact_name' => $inquiry->address->contact_name,
                'contact_phone' => $inquiry->address->contact_phone === null ? null : PhoneNumber::display($inquiry->address->contact_phone),
            ],
            'client' => [
                'id' => $client->id,
                'name' => $client->full_name,
                'company' => $client->company,
                'phone' => $phone === null ? null : PhoneNumber::display($phone),
                'email' => $client->contact(ContactType::Email) ?? $client->user?->email,
                'has_account' => $client->user_id !== null,
                'chat_id' => $client->teamChat?->id,
            ],
            'lead' => [
                'id' => $inquiry->lead?->id,
                'owner' => $inquiry->lead?->owner?->name,
            ],
            'lost_reason' => $inquiry->decision?->reason,
            'team' => array_values($inquiry->staff->map(fn (InquiryStaff $row): array => [
                'name' => $row->user->name,
                'role' => $row->role->label(),
            ])->all()),
            'group_chat_id' => $inquiry->conversation?->id,
            'projects' => array_values($inquiry->projects->map(fn (InquiryProject $project): array => self::project($project))->all()),
            'notes' => self::notes($inquiry),
            'history' => array_values($inquiry->statusHistory->map(fn (InquiryStatusHistory $row): array => [
                'id' => $row->id,
                'label' => $row->status->label(),
                'reason' => $row->reason,
                'by' => $row->changedBy?->name,
                'when' => LocalTime::day($row->changed_at).', '.LocalTime::clock($row->changed_at),
            ])->all()),
        ];
    }

    /**
     * The lead's follow-up notes and the inquiry's team notes, newest first.
     *
     * @return list<array<string, mixed>>
     */
    private static function notes(Inquiry $inquiry): array
    {
        $present = fn (LeadNote|InquiryNote $note): array => [
            'key' => ($note instanceof LeadNote ? 'lead-' : 'inquiry-').$note->id,
            'body' => $note->body,
            'by' => $note->user?->name,
            'when' => LocalTime::ago($note->created_at),
            'team' => $note instanceof InquiryNote,
        ];

        return array_values(collect($inquiry->notes->all())
            ->concat($inquiry->lead?->notes->all() ?? [])
            ->sortByDesc('created_at')
            ->map($present)
            ->all());
    }

    /** @return array<string, mixed> */
    private static function project(InquiryProject $project): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'service' => $project->service->name.($project->application === null ? '' : ", {$project->application->name}"),
            'wants_stone_advice' => $project->wants_stone_advice,
            'notes' => $project->notes,
            'brands' => $project->brands->pluck('name')->values()->all(),
            'items' => array_values($project->items->map(fn (InquiryItem $item): array => [
                'id' => $item->id,
                'name' => $item->product->name,
                'details' => $item->details(),
                'quantity' => $item->quantity,
            ])->all()),
            'files' => array_values($project->files->map(fn (File $file): array => PrivateFiles::present($file))->all()),
        ];
    }
}
