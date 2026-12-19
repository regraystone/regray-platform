<?php

namespace App\Http\Requests\Marketing;

use App\Enums\LeadSource;
use App\Http\Requests\Staff\InquiryDetailsRequest;
use App\Models\Client;
use Illuminate\Validation\Rule;

/** An inquiry recorded for a client whose lead the user owns. */
class StoreInquiryRequest extends InquiryDetailsRequest
{
    public function authorize(): bool
    {
        $lead = $this->client()->lead;

        return $lead !== null && $this->user()->can('createInquiry', $lead);
    }

    public function client(): Client
    {
        return Client::query()->with(['lead.owner', 'user'])->findOrFail($this->integer('client_id'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer'],
            'source' => ['required', Rule::enum(LeadSource::class)],
            ...parent::rules(),
        ];
    }
}
