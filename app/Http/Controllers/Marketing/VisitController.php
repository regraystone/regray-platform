<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\BookingStatus;
use App\Enums\ContactType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\VisitPresenter;
use App\Http\Requests\Marketing\QualifyInquiryRequest;
use App\Http\Requests\Marketing\VisitTimeRequest;
use App\Models\Client;
use App\Models\Holiday;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Queries\MarketingWork;
use App\Queries\StaffPicker;
use App\Services\ShowroomBookingService;
use App\Services\WorkNotifier;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    private const array LOADS = ['lead.client', 'lead.owner', 'lead.inquiries.staff.user', 'sales', 'responses.sales'];

    /** What the tables read. */
    private const array LISTED = [...self::LOADS, 'lead.client.contacts', 'lead.client.inquiries.conversation', 'lead.client.user', 'lead.client.teamChat', 'bookedBy'];

    public function index(Request $request, MarketingWork $work, StaffPicker $staff): Response
    {
        $user = $request->user();
        $past = $request->boolean('past');

        $needsAction = $work->visitsToAct($user)->with(self::LOADS)->get();
        $upcoming = $this->mine($user)->where('starts_at', '>', now())->with(self::LISTED)->orderBy('starts_at')->get();

        $selected = $this->selected($user, $request->integer('visit'))
            ?? $needsAction->first(fn (ShowroomBooking $visit): bool => $visit->lead->isHandledBy($user));

        return Inertia::render('marketing/visits', [
            'needsAction' => $needsAction->map(fn (ShowroomBooking $visit): array => VisitPresenter::row($visit, $user)),
            'waiting' => $upcoming->where('status', BookingStatus::AwaitingSales)->map(fn (ShowroomBooking $visit): array => VisitPresenter::listed($visit, $user))->values(),
            'confirmed' => $upcoming->where('status', BookingStatus::Confirmed)->map(fn (ShowroomBooking $visit): array => VisitPresenter::listed($visit, $user))->values(),
            'past' => ! $past ? null : $this->mine($user)
                ->where(fn (Builder $visit) => $visit
                    ->where('starts_at', '<=', now())
                    ->orWhereNotIn('status', BookingStatus::upcoming()))
                ->with(self::LISTED)
                ->latest('starts_at')
                ->limit(50)
                ->get()
                ->map(fn (ShowroomBooking $visit): array => VisitPresenter::listed($visit, $user)),
            'selected' => $selected === null ? null : [
                ...VisitPresenter::selected($selected, $user),
                'block' => $staff->block($selected),
                'people' => $staff->forVisit($selected),
                'asked' => $request->filled('visit'),
            ],
            // What the window to book needs. Marketing books on its own page.
            'booking' => $user->isAdministrator() ? [
                'clients' => Client::query()->whereHas('lead', fn (Builder $lead) => $lead->handledBy($user))->with('contacts')->orderBy('full_name')->get()
                    ->map(fn (Client $client): array => ['id' => $client->id, 'name' => implode(', ', array_filter([$client->full_name, self::phone($client)]))]),
                'salesPeople' => $staff->withOpenInquiries(Role::Sales),
                'client' => $request->integer('book') ?: null,
            ] : null,
            'times' => ShowroomBookingService::startTimes(),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
    }

    /** Booking for a client whose lead the user owns. */
    public function create(Request $request): Response
    {
        $user = $request->user();
        $client = $request->integer('client') > 0 ? Client::query()->with(['contacts', 'lead'])->find($request->integer('client')) : null;

        if ($client !== null && ($client->lead === null || ! $user->can('book', $client->lead))) {
            abort(403);
        }

        return Inertia::render('marketing/book-visit', [
            'client' => $client === null ? null : [
                'id' => $client->id,
                'name' => $client->full_name,
                'phone' => self::phone($client),
                'has_account' => $client->user_id !== null,
            ],
            'clients' => $client !== null ? [] : InquiryController::clientsOf($user),
            ...self::times(),
        ]);
    }

    /**
     * The times, the first day and the closed days to book with.
     *
     * @return array{times: list<array{value: string, label: string}>, today: string, closed: list<array{id: int, day: string, name: string}>}
     */
    public static function times(): array
    {
        $today = LocalTime::now()->format('Y-m-d');

        return [
            'times' => ShowroomBookingService::startTimes(),
            'today' => $today,
            'closed' => array_values(Holiday::query()
                ->where('holiday_date', '>=', $today)
                ->orderBy('holiday_date')
                ->get()
                ->map(fn (Holiday $holiday): array => ['id' => $holiday->id, 'day' => $holiday->holiday_date->format('D, M j'), 'name' => $holiday->name])
                ->all()),
        ];
    }

    public function store(VisitTimeRequest $request, ShowroomBookingService $visits): RedirectResponse
    {
        $client = Client::query()->with('lead.client')->findOrFail($request->integer('client_id'));
        abort_if($client->lead === null, 403);
        Gate::authorize('book', $client->lead);

        $sales = $request->filled('sales_id') ? User::query()->findOrFail($request->integer('sales_id')) : null;
        Gate::allowIf($sales === null || $request->user()->can(Permission::BookingsAssign->value));

        $visit = DB::transaction(function () use ($request, $visits, $client, $sales): ShowroomBooking {
            $visit = $visits->book($client->lead, $request->user(), $request->startsAt(), $request->validated('notes'));

            if ($sales !== null) {
                $visits->assign($visit, $request->user(), $sales);
            }

            return $visit;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $sales === null
            ? 'The visit is booked. Now pick a sales person.'
            : "The visit is booked, and {$sales->name} has been asked to take it."]);

        return to_route('marketing.visits', $sales === null ? ['visit' => $visit->id] : []);
    }

    public function assign(Request $request, ShowroomBooking $booking, ShowroomBookingService $visits): RedirectResponse
    {
        Gate::authorize('assign', $booking);
        $request->validate(
            ['sales_id' => ['required', 'integer', QualifyInquiryRequest::hasRole(Role::Sales)]],
            attributes: ['sales_id' => 'sales person'],
        );

        $sales = User::query()->findOrFail($request->integer('sales_id'));
        $visits->assign($booking, $request->user(), $sales);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$sales->name} has been asked to take the visit."]);

        // The Leads page keeps its search and filters.
        return url()->previousPath() === route('marketing.leads', absolute: false) ? back() : to_route('marketing.visits');
    }

    /** Asks the sales person again about a visit they have not answered. */
    public function remind(ShowroomBooking $booking, WorkNotifier $notifier): RedirectResponse
    {
        Gate::authorize('update', $booking);
        abort_unless($booking->status === BookingStatus::AwaitingSales, 409);
        $notifier->visitAssigned($booking);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$booking->sales?->name} has been reminded."]);

        return back();
    }

    public function update(VisitTimeRequest $request, ShowroomBooking $booking, ShowroomBookingService $visits): RedirectResponse
    {
        Gate::authorize('update', $booking);
        $visits->move($booking, $request->user(), $request->startsAt(), (string) $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The visit is moved, and everyone has been told.']);

        return to_route('marketing.visits');
    }

    public function cancel(Request $request, ShowroomBooking $booking, ShowroomBookingService $visits): RedirectResponse
    {
        Gate::authorize('update', $booking);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $visits->cancel($booking, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The visit is cancelled, and everyone has been told.']);

        return to_route('marketing.visits');
    }

    private static function phone(Client $client): ?string
    {
        $phone = $client->contact(ContactType::Phone);

        return $phone === null ? null : PhoneNumber::display($phone);
    }

    /** @return Builder<ShowroomBooking> */
    private function mine(User $user): Builder
    {
        return ShowroomBooking::query()->whereHas('lead', fn (Builder $lead) => $lead->handledBy($user));
    }

    private function selected(User $user, int $id): ?ShowroomBooking
    {
        return $id === 0 ? null : $this->mine($user)
            ->whereKey($id)
            ->whereIn('status', BookingStatus::upcoming())
            ->with(self::LOADS)
            ->first();
    }
}
