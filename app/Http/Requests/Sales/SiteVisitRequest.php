<?php

namespace App\Http\Requests\Sales;

use App\Models\Holiday;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The day, time and length of a site visit, when booking one or moving it. */
class SiteVisitRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', Rule::in(array_column(self::startTimes(), 'value'))],
            'minutes' => ['required', 'integer', Rule::in(SiteVisitService::DURATIONS)],
            'reason' => [Rule::requiredIf($this->route('siteVisit') !== null), 'nullable', 'string', 'max:1000'],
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
                $validator->errors()->add('date', "That day is a holiday, {$holiday->name}. Pick another day.");
            } elseif ($this->startsAt()->isPast()) {
                $validator->errors()->add('time', 'Pick a time that has not passed yet.');
            }
        }];
    }

    public function startsAt(): CarbonImmutable
    {
        return LocalTime::parse($this->string('date')->toString(), $this->string('time')->toString());
    }

    /**
     * Every 30 minutes of the day.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function startTimes(): array
    {
        $times = [];

        for ($minute = SiteVisitService::FROM_HOUR * 60; $minute <= SiteVisitService::TO_HOUR * 60; $minute += 30) {
            $time = CarbonImmutable::createFromTime(intdiv($minute, 60), $minute % 60);
            $times[] = ['value' => $time->format('H:i'), 'label' => $time->format('g:i A')];
        }

        return $times;
    }
}
