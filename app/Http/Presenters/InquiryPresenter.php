<?php

namespace App\Http\Presenters;

use App\Enums\ContactType;
use App\Enums\ProductType;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryAnswer;
use App\Models\InquiryItem;
use App\Models\InquiryNote;
use App\Models\InquiryProject;
use App\Models\InquiryStaff;
use App\Models\LeadNote;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use App\Support\SalesStep;

/** Inquiries as the staff pages show them. */
class InquiryPresenter
{
    /** What detail() reads. */
    public const array DETAIL = [
        'client.contacts', 'client.user', 'client.teamChat', 'lead.owner', 'lead.notes.user', 'address.barangay.city.province', 'decision.decidedBy', 'conversation',
        'projects.service.serviceType', 'projects.application', 'projects.brands', 'projects.files', 'projects.answers.field', 'projects.answers.option.choice',
        'projects.items.product.variants.size', 'projects.items.product.variants.thickness', 'projects.items.finish', 'projects.items.edgeProfile',
        'staff.user', 'notes.user', 'statusHistory.changedBy',
        'projects.supplies.product', 'projects.checkedAssignment', 'installerAssignments.installer', 'installerAssignments.changeRequests',
    ];

    /** How an inquiry list can be ordered. The first is the default. */
    public const array SORTS = ['newest' => 'Newest first', 'oldest' => 'Oldest first'];

    /**
     * The order asked for, or the default.
     *
     * @param  array<string, string>  $sorts
     */
    public static function sort(string $asked, array $sorts = self::SORTS): string
    {
        return isset($sorts[$asked]) ? $asked : (string) array_key_first($sorts);
    }

    /**
     * @param  array<string, string>  $sorts
     * @return list<array{value: string, label: string}>
     */
    public static function sorts(array $sorts = self::SORTS): array
    {
        return array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($sorts), $sorts);
    }

    /** @return array{label: string, tone: string} */
    public static function status(Inquiry $inquiry): array
    {
        return ['label' => $inquiry->status->label(), 'tone' => $inquiry->status->tone()];
    }

    /**
     * As its sales person sees it. Needs what SalesWork::STEP lists.
     *
     * @return array<string, mixed>
     */
    public static function salesRow(Inquiry $inquiry): array
    {
        $step = SalesStep::of($inquiry);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => self::status($inquiry),
            'next' => $step->text,
            'mine' => $step->isMine,
            'sent' => LocalTime::shortDay($inquiry->created_at),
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
            'delivery_method' => $inquiry->delivery_method?->label() ?? 'Installed on site',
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
            'installation' => InstallationPresenter::summary($inquiry),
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
            'service_name' => $project->service->name,
            'service_type' => $project->service->serviceType->name,
            'used_for' => $project->application?->name,
            'wants_stone_advice' => $project->wants_stone_advice,
            'notes' => $project->notes,
            'photo' => QuotationPresenter::photo($project),
            'answers' => array_values($project->answers->map(fn (InquiryAnswer $answer): array => ['question' => $answer->field->name, 'answer' => $answer->text()])->all()),
            'brands' => $project->brands->pluck('name')->values()->all(),
            'items' => array_values($project->items->map(fn (InquiryItem $item): array => [
                'id' => $item->id,
                'name' => $item->product->name,
                'details' => $item->details(),
                // Each stone-row answer on its own line, as Regray's inquiry page lists them.
                'answers' => $item->answerLines(),
                'quantity' => $item->quantity,
                'photo' => $item->product->images->first()?->file->url(),
                'is_furniture' => $item->product->type === ProductType::Furniture,
            ])->all()),
            'files' => array_values($project->files->map(fn (File $file): array => PrivateFiles::present($file))->all()),
        ];
    }
}
