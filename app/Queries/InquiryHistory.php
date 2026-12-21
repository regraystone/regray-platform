<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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
        $old = $log->values->pluck('old_value', 'field');
        $new = $log->values->pluck('new_value', 'field');
        $revision = $new['revision'] ?? $old['revision'] ?? '';
        $total = isset($new['total']) ? 'Total '.Money::pesos($new['total']) : null;
        $starts = $new['starts_at'] ?? $old['starts_at'] ?? null;
        $at = $starts === null ? null : LocalTime::day(Carbon::parse($starts)).', '.LocalTime::clock(Carbon::parse($starts));
        $file = $new['file'] ?? $old['file'] ?? '';

        [$kind, $title, $detail] = match ($log->event) {
            'inquiry.created' => ['inquiry', 'Inquiry received', null],
            'inquiry.edited' => ['inquiry', 'Details changed', null],
            'inquiry.note_added' => ['inquiry', 'Note added', null],
            'inquiry.status_changed' => ['status', 'Moved to '.(InquiryStatus::tryFrom((string) $new['status'])?->label() ?? $new['status']), 'From '.(InquiryStatus::tryFrom((string) $old['status'])?->label() ?? $old['status'])],
            'lead.opened' => ['inquiry', 'Lead opened', null],
            'lead.claimed' => ['inquiry', 'Lead claimed', null],
            'lead.qualified' => ['inquiry', 'Lead qualified', "Sales {$new['sales']}, draftsman {$new['draftsman']}"],
            'lead.lost' => ['inquiry', 'Lead marked as lost', null],
            'lead.note_added' => ['inquiry', 'Follow-up note added', null],
            'booking.created' => ['schedule', 'Showroom visit booked', $at],
            'booking.assigned' => ['schedule', "Showroom visit given to {$new['sales']}", null],
            'booking.approved' => ['schedule', 'Showroom visit approved', $at],
            'booking.declined' => ['schedule', 'Showroom visit declined', $at],
            'booking.moved' => ['schedule', 'Showroom visit moved', $at],
            'booking.cancelled' => ['schedule', 'Showroom visit cancelled', null],
            'booking.attended' => ['schedule', 'Client came to the showroom', null],
            'booking.missed' => ['schedule', 'Client did not come to the showroom', null],
            'booking.expired' => ['schedule', 'Showroom visit expired', null],
            'site_visit.booked' => ['schedule', 'Site visit booked', $at],
            'site_visit.moved' => ['schedule', 'Site visit moved', $at],
            'site_visit.cancelled' => ['schedule', 'Site visit cancelled', $at],
            'site_visit.visited' => ['schedule', 'Site visited', $at],
            'site_visit.confirmed' => ['approval', 'Site visit confirmed', $at],
            'site_visit.another_date' => ['approval', 'Another site visit date asked', $at],
            'quotation.created' => ['quotation', "Quotation {$revision} started", null],
            'quotation.submitted' => ['quotation', "Quotation {$revision} submitted to the owner", $total],
            'quotation.withdrawn' => ['quotation', "Quotation {$revision} withdrawn", null],
            'quotation.approved' => ['approval', "Quotation {$revision} approved by the owner", $total],
            'quotation.returned' => ['approval', "Quotation {$revision} returned by the owner", null],
            'quotation.accepted' => ['approval', "Quotation {$revision} approved by the client", $total],
            'quotation.changes_asked' => ['approval', "Client asked for changes to {$revision}", null],
            'quotation.declined' => ['approval', "Client declined {$revision}", null],
            'file.added' => ['file', 'File added', $file],
            'file.replaced' => ['file', 'File replaced', $file],
            'file.removed' => ['file', 'File removed', $file],
            'chat.member_added' => ['chat', "{$new['member']} joined the chat", null],
            'chat.member_removed' => ['chat', "{$old['member']} left the chat", null],
            'chat.message_edited' => ['chat', 'Message edited', null],
            'chat.message_deleted' => ['chat', 'Message deleted', null],
            default => ['inquiry', Str::ucfirst(str_replace(['.', '_'], ' ', $log->event)), null],
        };

        return [
            'id' => $log->id,
            'kind' => $kind,
            'title' => $title,
            'detail' => $detail,
            'reason' => $log->reason,
            'by' => $log->user === null ? 'The system' : $log->user->name.($log->role === null ? '' : ', '.Str::ucfirst($log->role)),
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
