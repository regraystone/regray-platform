<?php

namespace App\Http\Presenters;

use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\QuotationItem;
use App\Services\JobOrderService;
use App\Services\PrivateFiles;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;

/**
 * The Operations Coordinator's page of one job order: the order the Records
 * Coordinator approved, with their note, each line to prepare, and the file.
 */
class JobOrderPresenter
{
    public const array LOAD = [
        ...JobOrderService::LOAD,
        'client.contacts', 'address.barangay.city.province', 'orderVerification.verifiedBy', 'statusHistory',
        'projects.items.product.images.file', 'quotations.items.inquiryItem.product.images.file', 'quotations.items.inquiryItem.preorders',
        'projects.files', 'quotations.letters',
        'jobOrder.createdBy', 'jobOrder.file',
    ];

    /** @return array<string, mixed> */
    public static function of(Inquiry $inquiry): array
    {
        $state = self::state($inquiry);
        $jobOrder = $inquiry->jobOrder;
        $check = $inquiry->orderVerification;
        $quotation = $inquiry->acceptedQuotation();
        $lines = JobOrderService::lines($inquiry);
        $notes = JobOrderService::notes($inquiry);
        $installers = JobOrderService::needsInstallers($inquiry);
        $preorders = $lines->where('is_preorder', true)->map(self::arrives(...))->filter();

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'approved_by' => $check?->verifiedBy->name,
            'waiting' => $state === 'issued' ? null : self::waiting($inquiry),
            'badge' => self::badge($state),
            'note' => $check?->note,
            'state' => $state,
            'revision' => $quotation?->name(),
            'changes' => JobOrderService::changes($inquiry),
            'job_order' => $jobOrder === null ? null : [
                'number' => $jobOrder->number,
                'by' => $jobOrder->createdBy->name,
                'issued' => $jobOrder->issued_at === null ? null : LocalTime::day($jobOrder->issued_at).' at '.LocalTime::clock($jobOrder->issued_at),
                'file' => $jobOrder->file === null ? null : self::file($jobOrder->file),
            ],
            'projects' => self::projects($inquiry, $notes),
            'files' => self::files($inquiry),
            'site' => [
                'address' => $inquiry->address?->line(),
                'landmark' => $inquiry->address?->landmark,
                'contact' => self::contact($inquiry),
                'method' => $inquiry->delivery_method?->label() ?? 'Installed on site',
                'target_date' => $inquiry->target_date?->format('M j, Y'),
                'preorder' => $preorders->isEmpty() ? null : $preorders->max()?->format('M j, Y'),
            ],
            'next' => $installers
                ? ['status' => InquiryStatus::AssigningInstallers->label(), 'who' => 'the Installation Coordinator']
                : ['status' => InquiryStatus::PreparingMaterials->label(), 'who' => 'Supply Operations'],
            'blocker' => JobOrderService::blocker($inquiry),
        ];
    }

    /** Not made yet, a draft, out, or out but changed by a revision. Needs JobOrderService::LOAD. */
    public static function state(Inquiry $inquiry): string
    {
        return match (true) {
            $inquiry->jobOrder === null => 'new',
            ! $inquiry->jobOrder->isIssued() => 'draft',
            JobOrderService::needsUpdate($inquiry) => 'update',
            default => 'issued',
        };
    }

    /** @return array{label: string, tone: string} */
    public static function badge(string $state): array
    {
        return match ($state) {
            'new' => ['label' => 'New', 'tone' => 'slate'],
            'draft' => ['label' => 'Draft', 'tone' => 'amber'],
            'update' => ['label' => 'Update needed', 'tone' => 'rose'],
            default => ['label' => 'Submitted', 'tone' => 'green'],
        };
    }

    /** @return array<string, mixed> */
    public static function file(File $file): array
    {
        return [...PrivateFiles::present($file), 'added' => LocalTime::since($file->created_at)];
    }

    /**
     * The lines to prepare, under the project each belongs to.
     *
     * @param  array<int, string|null>  $notes
     * @return list<array<string, mixed>>
     */
    private static function projects(Inquiry $inquiry, array $notes): array
    {
        return array_values(JobOrderService::lines($inquiry)
            ->groupBy(fn (QuotationItem $line): string => (string) ($line->inquiry_project_id ?? $line->project_name))
            ->map(function ($lines) use ($inquiry, $notes): array {
                $first = $lines->first();
                $project = $inquiry->projects->first(fn (InquiryProject $project): bool => $project->id === $first->inquiry_project_id);

                return [
                    'key' => (string) ($first->inquiry_project_id ?? $first->project_name),
                    'name' => $first->project_name,
                    'service' => $project?->service->name,
                    'photo' => $project === null ? null : QuotationPresenter::photo($project),
                    'lines' => array_values($lines->map(fn (QuotationItem $line): array => [
                        'id' => $line->id,
                        'name' => $line->name,
                        'details' => $line->details,
                        'quantity' => QuotationPresenter::input($line->quantity).' '.$line->unit->value,
                        'stock' => $line->is_preorder
                            ? ['label' => 'Preorder', 'tone' => 'green', 'note' => self::preorderNote($line)]
                            : ['label' => 'In stock', 'tone' => 'blue', 'note' => null],
                        'note' => $notes[$line->id] ?? null,
                    ])->all()),
                ];
            })->all());
    }

    /** When a preorder line arrives: the date Supply Operations has now, or the quotation's before the order is paid. Null once it arrived. */
    private static function arrives(QuotationItem $line): ?CarbonInterface
    {
        $preorders = $line->inquiryItem->preorders ?? collect();

        return $preorders->isEmpty() ? $line->expected_on : $preorders->firstWhere('arrived_at', null)?->expected_at;
    }

    private static function preorderNote(QuotationItem $line): string
    {
        $preorders = $line->inquiryItem->preorders ?? collect();
        $arrived = $preorders->contains('arrived_at', null) ? null : $preorders->max('arrived_at');

        return $arrived !== null
            ? 'Arrived '.LocalTime::from($arrived)->format('M j, Y')
            : (($date = self::arrives($line)) === null ? 'No date yet' : 'Arrives '.$date->format('M j, Y'));
    }

    /**
     * What the job order is made from: the approved quotation, then what the client sent.
     *
     * @return list<array<string, mixed>>
     */
    private static function files(Inquiry $inquiry): array
    {
        $quotation = $inquiry->acceptedQuotation();
        $letter = $quotation?->letters->first();
        $approved = $quotation?->response?->responded_at;

        return [
            ...($letter === null ? [] : [[
                ...PrivateFiles::present($letter),
                'about' => "Quotation {$quotation->name()}, approved by {$inquiry->client->full_name}".($approved === null ? '' : ' on '.LocalTime::shortDay($approved)),
            ]]),
            ...$inquiry->projects->flatMap(fn (InquiryProject $project): array => $project->files->map(fn (File $file): array => [
                ...PrivateFiles::present($file),
                'about' => "From the client, {$project->name}",
            ])->all())->values()->all(),
        ];
    }

    public static function contact(Inquiry $inquiry): ?string
    {
        $address = $inquiry->address;

        if ($address?->contact_name !== null) {
            return $address->contact_name.($address->contact_phone === null ? '' : ', '.PhoneNumber::display($address->contact_phone));
        }

        $phone = $inquiry->client->contact(ContactType::Phone);

        return $inquiry->delivery_method === DeliveryMethod::Pickup && $phone === null
            ? null
            : $inquiry->client->full_name.($phone === null ? '' : ', '.PhoneNumber::display($phone));
    }

    /**
     * One that waits, in the queue. Needs JobOrderService::LOAD, client and orderVerification.
     *
     * @return array<string, mixed>
     */
    public static function card(Inquiry $inquiry): array
    {
        $state = self::state($inquiry);

        return [
            'url' => route('operations.job-orders.show', $inquiry, absolute: false),
            'kind' => $state === 'update' ? 'Update' : self::badge($state)['label'],
            'waiting' => self::waiting($inquiry),
            'heading' => $inquiry->reference,
            'who' => $inquiry->client->full_name,
            'amount' => $inquiry->target_date === null ? 'No target date' : 'Due '.$inquiry->target_date->format('M j, Y'),
        ];
    }

    private static function waiting(Inquiry $inquiry): ?string
    {
        return JobOrderService::waitingSince($inquiry)?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE);
    }
}
