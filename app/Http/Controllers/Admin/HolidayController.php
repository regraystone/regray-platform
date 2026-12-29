<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Services\AuditLogger;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The days nobody works. Visits cannot be booked on them, and project days
 * skip them unless the Project Coordinator adds one.
 */
class HolidayController extends Controller
{
    public function index(): Response
    {
        $today = LocalTime::now();
        $holidays = Holiday::query()->whereYear('holiday_date', '>=', $today->year)->orderBy('holiday_date')->get();

        // Visits already booked, so adding a holiday on one of these days warns first.
        $visits = ShowroomBooking::query()
            ->whereIn('status', BookingStatus::upcoming())
            ->where('starts_at', '>=', $today->startOfDay()->utc())
            ->pluck('starts_at')
            ->concat(SiteVisit::query()->whereNull('cancelled_at')->where('starts_at', '>=', $today->startOfDay()->utc())->pluck('starts_at'))
            ->countBy(fn ($at): string => LocalTime::from($at)->format('Y-m-d'));

        return Inertia::render('admin/holidays', [
            'years' => $holidays->groupBy(fn (Holiday $holiday): int => $holiday->holiday_date->year)
                ->map(fn ($days, int $year): array => [
                    'year' => $year,
                    'left' => $year === $today->year ? $days->filter(fn (Holiday $holiday): bool => $holiday->holiday_date->format('Y-m-d') >= $today->format('Y-m-d'))->count() : null,
                    'days' => $days->map(fn (Holiday $holiday): array => [
                        'id' => $holiday->id,
                        'date' => $holiday->holiday_date->format('Y-m-d'),
                        'day' => $holiday->holiday_date->format('D, M j'),
                        'name' => $holiday->name,
                        'past' => $holiday->holiday_date->format('Y-m-d') < $today->format('Y-m-d'),
                    ])->values(),
                ])->values(),
            'visits' => $visits,
            'today' => $today->format('Y-m-d'),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::now()->format('Y-m-d'), Rule::unique(Holiday::class, 'holiday_date')],
            'name' => ['required', 'string', 'max:120'],
        ], [
            'date.after_or_equal' => 'Choose today or a later day.',
            'date.unique' => 'That day is already a holiday.',
            'name.required' => 'Name the holiday.',
        ]);

        $holiday = DB::transaction(function () use ($request, $audit, $data): Holiday {
            // Visits already booked that day are moved by the Holiday model's hook.
            $holiday = Holiday::create(['holiday_date' => $data['date'], 'name' => trim($data['name'])]);
            $audit->record($request->user(), 'holiday.added', $holiday, ['name' => [null, $holiday->name], 'date' => [null, $data['date']]]);

            return $holiday;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$holiday->name} added. Nobody can book a visit that day."]);

        return back(303);
    }

    public function destroy(Request $request, Holiday $holiday, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $holiday, $audit): void {
            $audit->record($request->user(), 'holiday.removed', $holiday, ['name' => [$holiday->name, null], 'date' => [$holiday->holiday_date->format('Y-m-d'), null]]);
            $holiday->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$holiday->name} removed."]);

        return back(303);
    }
}
