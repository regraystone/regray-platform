<?php

namespace App\Http\Requests\Marketing;

use App\Enums\Role;
use App\Models\Holiday;
use App\Services\ShowroomBookingService;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The day and time of a visit, when booking one or moving it. Who may do it is checked against the visit itself. */
class VisitTimeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $moving = $this->route('booking') !== null;

        return [
            'client_id' => [Rule::requiredIf(! $moving), 'integer'],
            'sales_id' => ['nullable', 'integer', QualifyInquiryRequest::hasRole(Role::Sales)],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', Rule::in(array_column(ShowroomBookingService::startTimes(), 'value'))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => [Rule::requiredIf($moving), 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['date', 'time'])) {
                return;
            }

            $holiday = Holiday::query()->firstWhere('holiday_date', $this->string('date')->toString());

            if ($holiday !== null) {
                $validator->errors()->add('date', "The showroom is closed that day, for {$holiday->name}.");
            } elseif ($this->startsAt()->isPast()) {
                $validator->errors()->add('time', 'Pick a time that has not passed yet.');
            }
        }];
    }

    public function startsAt(): CarbonImmutable
    {
        return LocalTime::parse($this->string('date')->toString(), $this->string('time')->toString());
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['client_id' => 'client', 'sales_id' => 'sales person'];
    }
}
