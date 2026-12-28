<?php

namespace App\Queries;

use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Everything that happened to an inquiry, from the audit log: one timeline
 * of every history in docs/system-documentation.md, each entry marked with
 * the history it belongs to.
 */
class InquiryHistory
{
    /** The histories an inquiry can have so far, in the order the page lists them. */
    public const array KINDS = [
        'status' => 'Status',
        'approval' => 'Approvals',
        'quotation' => 'Quotations',
        'payment' => 'Payments',
        'inventory' => 'Inventory',
        'schedule' => 'Schedule',
        'inquiry' => 'Inquiry and lead',
        'file' => 'Files',
        'chat' => 'Chat',
    ];

    private const array FIELDS = [
        'property_type' => 'Property type',
        'delivery_method' => 'How they get it',
        'target_date' => 'Target date',
        'address' => 'Address',
    ];

    /** @return list<array<string, mixed>> */
    public function of(Inquiry $inquiry): array
    {
        $subjects = [
            [$inquiry, [$inquiry->id]],
            [new Quotation, $inquiry->quotations->modelKeys()],
            [new SiteVisit, $inquiry->siteVisits->modelKeys()],
        ];

        if ($inquiry->lead !== null) {
            $subjects[] = [$inquiry->lead, [$inquiry->lead->id]];
            $subjects[] = [new ShowroomBooking, $inquiry->lead->bookings()->pluck('id')->all()];
        }

        if ($inquiry->conversation !== null) {
            $subjects[] = [$inquiry->conversation, [$inquiry->conversation->id]];
        }

        return array_values(AuditLog::query()
            ->where(function (Builder $query) use ($subjects): void {
                foreach ($subjects as [$model, $ids]) {
                    $query->orWhere(fn (Builder $one) => $one->where('subject_type', $model->getMorphClass())->whereIn('subject_id', $ids));
                }
            })
            ->with(['user', 'values'])
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map(fn (AuditLog $log): array => $this->entry($log))
            ->all());
    }

    /** "Today" or "Tuesday, Dec 15" */
    private function day(CarbonInterface $time): string
    {
        $local = LocalTime::from($time);

        return $local->isSameDay(LocalTime::now()) ? 'Today' : $local->format('l').', '.LocalTime::shortDay($time);
    }

    /** @return array<string, mixed> */
    private function entry(AuditLog $log): array
    {
        [$title, $detail] = AuditPresenter::describe($log);

        return [
            'id' => $log->id,
            'kind' => AuditPresenter::kind($log->event),
            'title' => $title,
            'detail' => $detail,
            'reason' => $log->reason,
            'by' => $log->user === null ? 'The system' : $log->user->name.($log->role === null ? '' : ', '.AuditPresenter::role($log->role)),
            'when' => Str::ucfirst(LocalTime::since($log->created_at)).', '.LocalTime::clock($log->created_at),
            'day' => $this->day($log->created_at),
            'time' => LocalTime::clock($log->created_at),
            'changes' => $log->event !== 'inquiry.edited' ? [] : $log->values->map(fn ($value): array => [
                'label' => self::FIELDS[$value->field] ?? 'Project',
                'old' => $value->old_value,
                'new' => $value->new_value,
            ])->all(),
        ];
    }
}
