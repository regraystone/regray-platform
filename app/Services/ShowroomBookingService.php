<?php

namespace App\Services;

use App\Enums\BookingDecision;
use App\Enums\BookingStatus;
use App\Exceptions\ActionBlocked;
use App\Models\Holiday;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Books showroom visits and gives them to Sales. */
class ShowroomBookingService
{
    /** The showroom's hours, in Philippine time. */
    public const int OPENS_AT = 10;

    public const int CLOSES_AT = 18;

    public const int STEP_MINUTES = 30;

    public const int VISIT_MINUTES = 60;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
    ) {}

    public function book(Lead $lead, User $by, CarbonImmutable $startsAt, ?string $notes): ShowroomBooking
    {
        return DB::transaction(function () use ($lead, $by, $startsAt, $notes): ShowroomBooking {
            $booking = $lead->bookings()->create([
                'booked_by' => $by->id,
                ...$this->times($startsAt),
                'status' => BookingStatus::Pending,
                'notes' => $notes,
            ]);
            $booking->setRelation('lead', $lead);

            $this->audit->record($by, 'booking.created', $booking, [
                'status' => [null, BookingStatus::Pending],
                'starts_at' => [null, $booking->starts_at->toIso8601String()],
            ]);
            $this->notifier->visitBooked($booking, $by);

            return $booking;
        });
    }

    /** Asks a sales person to take the visit. They then approve or decline it. */
    public function assign(ShowroomBooking $booking, User $by, User $sales): void
    {
        DB::transaction(function () use ($booking, $by, $sales): void {
            $booking = $this->locked($booking);
            $old = [$booking->status, $booking->sales?->name];

            $booking->update([
                'sales_id' => $sales->id,
                'assigned_at' => now(),
                'status' => BookingStatus::AwaitingSales,
            ]);
            $booking->setRelation('sales', $sales);

            $this->audit->record($by, 'booking.assigned', $booking, [
                'status' => [$old[0], BookingStatus::AwaitingSales],
                'sales' => [$old[1], $sales->name],
            ]);
            $this->notifier->visitAssigned($booking);
        });
    }

    /** Moves a visit. A sales person who had it is asked again for the new time. */
    public function move(ShowroomBooking $booking, User $by, CarbonImmutable $startsAt, string $reason): void
    {
        DB::transaction(function () use ($booking, $by, $startsAt, $reason): void {
            $booking = $this->locked($booking);
            $old = [$booking->status, $booking->starts_at];

            $booking->update([
                ...$this->times($startsAt),
                'status' => $booking->sales_id === null ? BookingStatus::Pending : BookingStatus::AwaitingSales,
                'assigned_at' => $booking->sales_id === null ? null : now(),
            ]);

            $this->audit->record($by, 'booking.moved', $booking, [
                'status' => [$old[0], $booking->status],
                'starts_at' => [$old[1]->toIso8601String(), $booking->starts_at->toIso8601String()],
            ], $reason);
            $this->notifier->visitChanged($booking, $by, $reason);
        });
    }

    public function cancel(ShowroomBooking $booking, User $by, string $reason): void
    {
        DB::transaction(function () use ($booking, $by, $reason): void {
            $booking = $this->locked($booking);
            $old = $booking->status;
            $booking->update(['status' => BookingStatus::Cancelled]);

            $this->audit->record($by, 'booking.cancelled', $booking, ['status' => [$old, BookingStatus::Cancelled]], $reason);
            $this->notifier->visitCancelled($booking, $by, $reason);
        });
    }

    /** The assigned sales person takes the visit. */
    public function approve(ShowroomBooking $booking, User $by): void
    {
        DB::transaction(function () use ($booking, $by): void {
            $booking = $this->awaiting($booking, $by);
            $this->answer($booking, $by, BookingDecision::Approved);
            $booking->update(['status' => BookingStatus::Confirmed]);

            $this->audit->record($by, 'booking.approved', $booking, [
                'status' => [BookingStatus::AwaitingSales, BookingStatus::Confirmed],
                'starts_at' => [null, $booking->starts_at->toIso8601String()],
            ]);
            $this->notifier->visitApproved($booking, $by);
        });
    }

    /** Sends the visit back to the lead owner, to pick someone else. */
    public function decline(ShowroomBooking $booking, User $by, string $reason): void
    {
        DB::transaction(function () use ($booking, $by, $reason): void {
            $booking = $this->awaiting($booking, $by);
            $this->answer($booking, $by, BookingDecision::Declined, $reason);
            $booking->update(['status' => BookingStatus::Pending, 'sales_id' => null, 'assigned_at' => null]);

            $this->audit->record($by, 'booking.declined', $booking, [
                'status' => [BookingStatus::AwaitingSales, BookingStatus::Pending],
                'sales' => [$by->name, null],
                'starts_at' => [null, $booking->starts_at->toIso8601String()],
            ], $reason);
            $this->notifier->visitDeclined($booking, $by, $reason);
        });
    }

    /** Whether the client came. A visit they missed is cancelled. */
    public function markAttended(ShowroomBooking $booking, User $by, bool $came): void
    {
        DB::transaction(function () use ($booking, $by, $came): void {
            $booking = $this->locked($booking);

            if ($booking->status !== BookingStatus::Confirmed || $booking->starts_at->isFuture()) {
                throw new ActionBlocked('Mark the visit once it has started.');
            }

            $status = $came ? BookingStatus::Attended : BookingStatus::Cancelled;
            $booking->update(['status' => $status]);
            $reason = $came ? null : 'The client did not come.';

            $this->audit->record($by, $came ? 'booking.attended' : 'booking.missed', $booking, ['status' => [BookingStatus::Confirmed, $status]], $reason);

            if ($reason !== null) {
                $this->notifier->visitCancelled($booking, $by, $reason);
            }
        });
    }

    /** Visits whose time passed before Sales approved them. Run by the scheduler. */
    public function expirePassed(): int
    {
        $passed = ShowroomBooking::query()
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::AwaitingSales])
            ->where('starts_at', '<=', now())
            ->get();

        foreach ($passed as $booking) {
            DB::transaction(function () use ($booking): void {
                $old = $booking->status;
                $booking->update(['status' => BookingStatus::Expired]);
                $this->audit->record(null, 'booking.expired', $booking, ['status' => [$old, BookingStatus::Expired]]);
            });
        }

        return $passed->count();
    }

    /** Sends the reminder a newly added holiday needs. Called when a holiday is saved. */
    public function holidayAdded(Holiday $holiday): void
    {
        $day = LocalTime::parse($holiday->holiday_date->format('Y-m-d'));

        ShowroomBooking::query()
            ->with(['lead.client', 'lead.owner'])
            ->whereIn('status', BookingStatus::upcoming())
            ->whereBetween('starts_at', [$day->utc(), $day->endOfDay()->utc()])
            ->where('starts_at', '>', now())
            ->get()
            ->each(fn (ShowroomBooking $booking) => $this->notifier->holidayOnVisit($booking, $holiday->name));
    }

    /**
     * The start times of a day: every 30 minutes, the last one ending at closing time.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function startTimes(): array
    {
        $times = [];

        for ($minute = self::OPENS_AT * 60; $minute <= self::CLOSES_AT * 60 - self::VISIT_MINUTES; $minute += self::STEP_MINUTES) {
            $time = CarbonImmutable::createFromTime(intdiv($minute, 60), $minute % 60);
            $times[] = ['value' => $time->format('H:i'), 'label' => $time->format('g:i A')];
        }

        return $times;
    }

    /** @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable} */
    private function times(CarbonImmutable $startsAt): array
    {
        return ['starts_at' => $startsAt->utc(), 'ends_at' => $startsAt->utc()->addMinutes(self::VISIT_MINUTES)];
    }

    private function awaiting(ShowroomBooking $booking, User $by): ShowroomBooking
    {
        $booking = $this->locked($booking);

        if ($booking->status !== BookingStatus::AwaitingSales || $booking->sales_id !== $by->id) {
            throw new ActionBlocked('This visit is no longer waiting for your answer.');
        }

        if ($booking->starts_at->isPast()) {
            throw new ActionBlocked('The time of this visit has already passed.');
        }

        return $booking;
    }

    private function answer(ShowroomBooking $booking, User $by, BookingDecision $decision, ?string $reason = null): void
    {
        $booking->responses()->create([
            'sales_id' => $by->id,
            'decision' => $decision,
            'reason' => $reason,
            'starts_at' => $booking->starts_at,
            'responded_at' => now(),
        ]);
    }

    /** The visit, locked, if it can still be changed. */
    private function locked(ShowroomBooking $booking): ShowroomBooking
    {
        $booking = ShowroomBooking::query()->lockForUpdate()->with(['lead.client.user', 'lead.owner', 'sales'])->findOrFail($booking->id);

        if (! in_array($booking->status, BookingStatus::upcoming(), true)) {
            throw new ActionBlocked('This visit is already over or cancelled.');
        }

        return $booking;
    }
}
