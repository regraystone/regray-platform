<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\InquiryStatus;
use App\Exceptions\ActionBlocked;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\ScheduleExtraDay;
use App\Models\ScheduleProject;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Queries\ArchivedBy;
use App\Services\AuditLogger;
use App\Support\LocalTime;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The days nobody works. Visits cannot be booked on them, and project days
 * skip them unless the Project Coordinator adds one.
 */
class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = in_array($request->query('status'), ['current', 'archived'], true) ? (string) $request->query('status') : null;
        $today = LocalTime::now()->format('Y-m-d');

        $rows = Paging::of(Holiday::query()
            ->when($status === 'archived', fn (Builder $query) => $query->withoutGlobalScope('current')->whereNotNull('archived_at'))
            ->when($status === 'current', fn (Builder $query) => $query->where('holiday_date', '>=', $today))
            ->when($status === null, fn (Builder $query) => $query->whereYear('holiday_date', '>=', LocalTime::now()->year))
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            // The coming ones first, then those of this year that passed.
            ->orderByRaw('holiday_date < ?', [$today])->orderBy('holiday_date'));
        $holidays = $rows->getCollection();

        $visits = $this->visits();
        $projects = $this->projects($holidays);
        $archivedBy = ArchivedBy::names(Holiday::class, $holidays->toBase());
        $addedBy = AuditLog::query()->with('user')->where('event', 'holiday.added')
            ->where('subject_type', (new Holiday)->getMorphClass())->whereIn('subject_id', $holidays->modelKeys())
            ->get()->keyBy('subject_id');

        return Inertia::render('admin/holidays', [
            'filters' => ['q' => $search, 'status' => $status],
            'paging' => Paging::present($rows),
            'holidays' => $holidays->map(function (Holiday $holiday) use ($today, $visits, $projects, $archivedBy, $addedBy): array {
                $date = $holiday->holiday_date->format('Y-m-d');

                return [
                    'id' => $holiday->id,
                    'name' => $holiday->name,
                    'day' => $holiday->holiday_date->format('D, M j, Y'),
                    'short' => $holiday->holiday_date->format('M j'),
                    'past' => $date < $today,
                    'visits' => $visits[$date] ?? ['showroom' => 0, 'site' => 0],
                    'projects' => $projects[$date] ?? 0,
                    'added_by' => $addedBy->get($holiday->id)?->user->name ?? 'The system',
                    'archived' => $holiday->archived_at === null ? null : [
                        'by' => $archivedBy->get($holiday->id) ?? 'The system',
                        'on' => LocalTime::from($holiday->archived_at)->format('M j, Y'),
                    ],
                ];
            })->values(),
            'visits' => $visits,
            'today' => $today,
        ]);
    }

    /**
     * The visits already booked on each coming day, so adding a holiday warns first.
     *
     * @return array<string, array{showroom: int, site: int}>
     */
    private function visits(): array
    {
        $start = LocalTime::now()->startOfDay()->utc();
        $days = fn (Collection $times): Collection => $times->countBy(fn ($at): string => LocalTime::from($at)->format('Y-m-d'));
        $showroom = $days(ShowroomBooking::query()->whereIn('status', BookingStatus::upcoming())->where('starts_at', '>=', $start)->pluck('starts_at'));
        $site = $days(SiteVisit::query()->whereNull('cancelled_at')->where('starts_at', '>=', $start)->pluck('starts_at'));

        return $showroom->union($site)->map(fn (int $count, string $day): array => ['showroom' => $showroom[$day] ?? 0, 'site' => $site[$day] ?? 0])->all();
    }

    /**
     * How many projects at work over each holiday skip it, by the newest
     * schedule of their inquiry.
     *
     * @param  EloquentCollection<int, Holiday>  $holidays
     * @return array<string, int>
     */
    private function projects(EloquentCollection $holidays): array
    {
        if ($holidays->isEmpty()) {
            return [];
        }

        $rows = ScheduleProject::query()->with('extraDays')
            ->where('starts_on', '<=', $holidays->max('holiday_date'))->where('ends_on', '>=', $holidays->min('holiday_date'))
            ->whereHas('schedule', fn (Builder $schedule) => $schedule
                ->whereRaw('version = (select max(newest.version) from schedules newest where newest.inquiry_id = schedules.inquiry_id)')
                ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->where('status', '!=', InquiryStatus::Cancelled)))
            ->get();

        return $holidays->mapWithKeys(function (Holiday $holiday) use ($rows): array {
            $day = $holiday->holiday_date->format('Y-m-d');

            return [$day => $rows->filter(fn (ScheduleProject $row): bool => $row->starts_on->format('Y-m-d') <= $day && $row->ends_on->format('Y-m-d') >= $day
                && ! $row->extraDays->contains(fn (ScheduleExtraDay $extra): bool => $extra->work_date->format('Y-m-d') === $day))->count()];
        })->all();
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.LocalTime::now()->format('Y-m-d'), Rule::unique(Holiday::class, 'holiday_date')->whereNull('archived_at')],
            'name' => ['required', 'string', 'max:100'],
        ], [
            'date.after_or_equal' => 'Choose today or a later day.',
            'date.unique' => 'That day is already a holiday.',
            'name.required' => 'Name the holiday.',
        ]);

        try {
            $holiday = DB::transaction(function () use ($request, $audit, $data): Holiday {
                // Visits already booked that day are moved by the Holiday model's hook.
                $holiday = Holiday::create(['holiday_date' => $data['date'], 'name' => trim($data['name'])]);
                $audit->record($request->user(), 'holiday.added', $holiday, ['name' => [null, $holiday->name], 'date' => [null, $data['date']]]);

                return $holiday;
            });
        } catch (UniqueConstraintViolationException) {
            // Someone else added that day at the same moment.
            throw ValidationException::withMessages(['date' => 'That day is already a holiday.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$holiday->name} added. Nobody can book a visit that day."]);

        return back(303);
    }

    /** Archives it, so the day is a working day again. */
    public function destroy(Request $request, Holiday $holiday, AuditLogger $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $holiday, $audit): void {
            if (Holiday::query()->lockForUpdate()->find($holiday->id) === null) {
                throw new ActionBlocked('This holiday is already archived.');
            }

            $audit->record($request->user(), 'holiday.archived', $holiday, ['name' => [$holiday->name, null], 'date' => [$holiday->holiday_date->format('Y-m-d'), null]]);
            $holiday->update(['archived_at' => now()]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$holiday->name} archived."]);

        return back(303);
    }

    public function restore(Request $request, int $id, AuditLogger $audit): RedirectResponse
    {
        $holiday = DB::transaction(function () use ($request, $id, $audit): Holiday {
            $holiday = Holiday::query()->withoutGlobalScope('current')->whereNotNull('archived_at')->lockForUpdate()->find($id);

            if ($holiday === null) {
                throw new ActionBlocked('This holiday is not archived any more.');
            }

            $date = $holiday->holiday_date->format('Y-m-d');
            $same = Holiday::query()->firstWhere('holiday_date', $date);

            if ($same !== null) {
                throw new ActionBlocked("{$holiday->name} cannot be brought back: {$same->name} is already a holiday on that day.");
            }

            // Visits booked that day since are moved by the Holiday model's hook.
            $holiday->update(['archived_at' => null]);
            $audit->record($request->user(), 'holiday.restored', $holiday, ['name' => [null, $holiday->name], 'date' => [null, $date]]);

            return $holiday;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$holiday->name} restored. Nobody can book a visit that day."]);

        return back(303);
    }
}
