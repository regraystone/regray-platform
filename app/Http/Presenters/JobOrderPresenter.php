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

/**
 * The Operations Coordinator's page of one job order: the order the Records
 * Coordinator approved, with their note, each line to prepare, and the file.
 */
class JobOrderPresenter
{
    public const array LOAD = [
        ...JobOrderService::LOAD,
        'client.contacts', 'address.barangay.city.province', 'orderVerification.verifiedBy', 'statusHistory',
        'projects.items.product.images.file', 'quotations.drawings', 'quotations.items.inquiryItem.product.images.file',
        'jobOrder.createdBy', 'jobOrder.file',
    ];

    /** @return array<string, mixed> */
    public static function of(Inquiry $inquiry): array
    {
        $jobOrder = $inquiry->jobOrder;
        $check = $inquiry->orderVerification;
        $quotation = $inquiry->acceptedQuotation();
        $lines = JobOrderService::lines($inquiry);
        $notes = JobOrderService::notes($inquiry);
        $installers = JobOrderService::needsInstallers($inquiry);
        $preorders = $lines->where('is_preorder', true)->pluck('expected_on')->filter();

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'approved' => $check === null ? null : "Order approved by {$check->verifiedBy->name} ".LocalTime::since($check->verified_at).'.',
            'note' => $check?->note,
            'state' => self::state($inquiry),
            'revision' => $quotation?->name(),
            'changes' => JobOrderService::needsUpdate($inquiry) ? JobOrderService::changes($inquiry) : [],
            'job_order' => $jobOrder === null ? null : [
                'number' => $jobOrder->number,
                'by' => $jobOrder->createdBy->name,
                'issued' => $jobOrder->issued_at === null ? null : LocalTime::day($jobOrder->issued_at).' at '.LocalTime::clock($jobOrder->issued_at),
                'file' => $jobOrder->file === null ? null : self::file($jobOrder->file),
            ],
            'projects' => self::projects($inquiry, $notes),
            'site' => [
                'address' => $inquiry->address?->line(),
                'landmark' => $inquiry->address?->landmark,
                'contact' => self::contact($inquiry),
                'method' => $inquiry->delivery_method?->label() ?? 'Installed on site',
                'target_date' => $inquiry->target_date?->format('M j, Y'),
                'preorder' => $preorders->isEmpty() ? null : $preorders->max()?->format('M j, Y'),
            ],
            'drawings' => array_values($quotation?->drawings->map(fn (File $file): array => PrivateFiles::present($file))->all() ?? []),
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
            'new' => ['label' => 'Not started', 'tone' => 'slate'],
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
                            ? ['label' => 'Preorder', 'tone' => 'green', 'note' => $line->expected_on === null ? 'No date yet' : 'Arrives '.$line->expected_on->format('M j, Y')]
                            : ['label' => 'In stock', 'tone' => 'blue', 'note' => null],
                        'note' => $notes[$line->id] ?? null,
                    ])->all()),
                ];
            })->all());
    }

    private static function contact(Inquiry $inquiry): ?string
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
     * A row of the job order list. Needs JobOrderService::LOAD and orderVerification.verifiedBy.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry): array
    {
        $state = self::state($inquiry);
        $check = $inquiry->orderVerification;
        $jobOrder = $inquiry->jobOrder;

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'number' => $jobOrder?->number,
            'status' => InquiryPresenter::status($inquiry),
            'state' => self::badge($state),
            'checked' => $check === null ? null : ['by' => $check->verifiedBy->name, 'when' => LocalTime::shortDay($check->verified_at)],
            'issued' => $jobOrder?->issued_at === null ? null : LocalTime::shortDay($jobOrder->issued_at),
            'action' => match ($state) {
                'new' => 'Create',
                'draft' => 'Continue',
                'update' => 'Update',
                default => 'Open',
            },
        ];
    }
}
