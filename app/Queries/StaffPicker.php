<?php

namespace App\Queries;

use App\Enums\BookingDecision;
use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Models\InquiryStaff;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Services\ShowroomBookingService;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Collection;

/** The sales people and draftsmen Marketing picks from, with how busy each one is. */
class StaffPicker
{
    /** @return list<array{id: int, name: string, open: int}> */
    public function withOpenInquiries(Role $role): array
    {
        $open = InquiryStaff::query()
            ->where('role', $role)
            ->whereNull('removed_at')
            ->whereHas('inquiry', fn ($inquiry) => $inquiry->whereIn('status', InquiryStatus::open()))
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as open')
            ->pluck('open', 'user_id');

        return array_values($this->people($role)
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'open' => (int) ($open[$user->id] ?? 0)])
            ->all());
    }

    /** @return list<array{id: int, name: string}> */
    public function marketing(): array
    {
        return array_values($this->people(Role::Marketing)->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all());
    }

    /**
     * Every sales person against one visit: their other visits that day, and
     * whether they already declined it. Those free come first.
     *
     * @return list<array{id: int, name: string, note: string, free: bool, declined: bool, busy: list<array{left: float, width: float, label: string}>}>
     */
    public function forVisit(ShowroomBooking $visit): array
    {
        $day = LocalTime::from($visit->starts_at)->startOfDay();

        $visits = ShowroomBooking::query()
            ->whereKeyNot($visit->id)
            ->whereNotNull('sales_id')
            ->whereIn('status', [BookingStatus::AwaitingSales, BookingStatus::Confirmed])
            ->whereBetween('starts_at', [$day->utc(), $day->endOfDay()->utc()])
            ->orderBy('starts_at')
            ->get()
            ->groupBy('sales_id');

        // Someone who declined can be asked again once the visit moves to another time.
        $declined = $visit->responses
            ->filter(fn ($response): bool => $response->decision === BookingDecision::Declined && $response->starts_at->equalTo($visit->starts_at))
            ->keyBy('sales_id');

        $people = [];

        foreach ($this->people(Role::Sales) as $user) {
            $busy = $visits->get($user->id, collect());
            $clash = $busy->first(fn (ShowroomBooking $other): bool => $other->starts_at->lt($visit->ends_at) && $other->ends_at->gt($visit->starts_at));
            $refusal = $declined->get($user->id);

            $people[] = [
                'id' => $user->id,
                'name' => $user->name,
                'note' => match (true) {
                    $refusal !== null => 'Declined: '.($refusal->reason ?? 'no reason given'),
                    $clash !== null => 'Has a visit at '.LocalTime::clock($clash->starts_at).', at about the same time',
                    default => 'Free at '.LocalTime::clock($visit->starts_at),
                },
                'free' => $refusal === null && $clash === null,
                'declined' => $refusal !== null,
                'busy' => array_values($busy->map(fn (ShowroomBooking $other): array => $this->block($other))->all()),
            ];
        }

        usort($people, fn (array $a, array $b): int => [$a['declined'], ! $a['free'], $a['name']] <=> [$b['declined'], ! $b['free'], $b['name']]);

        return $people;
    }

    /**
     * Where a visit sits on a bar of the showroom's opening hours, in percent.
     *
     * @return array{left: float, width: float, label: string}
     */
    public function block(ShowroomBooking $visit): array
    {
        $start = LocalTime::from($visit->starts_at);
        $hours = ShowroomBookingService::CLOSES_AT - ShowroomBookingService::OPENS_AT;

        return [
            'left' => round(($start->hour + $start->minute / 60 - ShowroomBookingService::OPENS_AT) / $hours * 100, 2),
            'width' => round($visit->starts_at->diffInMinutes($visit->ends_at) / 60 / $hours * 100, 2),
            'label' => $start->format('g:i A'),
        ];
    }

    /** @return Collection<int, User> */
    private function people(Role $role): Collection
    {
        return User::role($role->value)->active()->orderBy('name')->get();
    }
}
