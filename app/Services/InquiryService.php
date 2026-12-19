<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Creates inquiries and changes their status. */
class InquiryService
{
    /** The first reference is INQ-1001. */
    private const int REFERENCE_START = 1000;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly PrivateFiles $files,
    ) {}

    /**
     * Saves an inquiry that App\Http\Requests\Marketing\StoreInquiryRequest has checked.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Client $client, User $by, array $data): Inquiry
    {
        return DB::transaction(function () use ($client, $by, $data): Inquiry {
            // The id is taken first, so the reference can be made from it.
            $id = (int) DB::scalar("select nextval(pg_get_serial_sequence('inquiries', 'id'))");

            $inquiry = new Inquiry([
                'reference' => 'INQ-'.(self::REFERENCE_START + $id),
                'client_id' => $client->id,
                'source' => $data['source'],
                'property_type' => $data['property_type'] ?? null,
                'delivery_method' => $data['delivery_method'],
                'target_date' => $data['target_date'] ?? null,
                'status' => InquiryStatus::Pending,
                'created_by' => $by->id,
            ]);
            $inquiry->id = $id;
            $inquiry->save();

            $inquiry->statusHistory()->create([
                'status' => InquiryStatus::Pending,
                'changed_by' => $by->id,
                'changed_at' => now(),
            ]);

            if ($inquiry->delivery_method === DeliveryMethod::Delivery) {
                $address = $data['address'];

                if (filled($address['contact_phone'] ?? null)) {
                    $address['contact_phone'] = ClientContact::normalize(ContactType::Phone, $address['contact_phone']);
                }

                $inquiry->address()->create($address);
            }

            foreach (array_values($data['projects']) as $index => $project) {
                $this->addProject($inquiry, $project, $index + 1, $by);
            }

            $inquiry->setRelation('client', $client);
            $this->audit->record($by, 'inquiry.created', $inquiry, ['status' => [null, InquiryStatus::Pending]]);
            $this->notifier->inquiryReceived($inquiry, $by);

            return $inquiry;
        });
    }

    /** The only way an inquiry's status changes, so its history is always complete. */
    public function changeStatus(Inquiry $inquiry, InquiryStatus $status, ?User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($inquiry, $status, $by, $reason): void {
            $old = $inquiry->status;
            $inquiry->update(['status' => $status]);

            $inquiry->statusHistory()->create([
                'status' => $status,
                'reason' => $reason,
                'changed_by' => $by?->id,
                'changed_at' => now(),
            ]);

            $this->audit->record($by, 'inquiry.status_changed', $inquiry, ['status' => [$old, $status]], $reason);
        });
    }

    /** @param  array<string, mixed>  $data */
    private function addProject(Inquiry $inquiry, array $data, int $position, User $by): void
    {
        $project = $inquiry->projects()->create([
            'position' => $position,
            'name' => $data['name'],
            'service_id' => $data['service_id'],
            'application_id' => $data['application_id'] ?? null,
            'wants_stone_advice' => $data['wants_stone_advice'] ?? false,
            'notes' => $data['notes'] ?? null,
        ]);

        $project->brands()->attach($data['brand_ids'] ?? []);

        foreach ($data['items'] ?? [] as $item) {
            $project->items()->create($item);
        }

        foreach ($data['files'] ?? [] as $file) {
            if ($file instanceof UploadedFile) {
                $project->files()->attach($this->files->store($file, 'inquiries', $by), ['type' => InquiryProject::CLIENT_FILE]);
            }
        }
    }
}
