<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\BookingStatus;
use App\Enums\InquiryDecisionType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LeadPresenter;
use App\Http\Presenters\VisitPresenter;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\ShowroomBooking;
use App\Models\User;
use App\Queries\MarketingWork;
use App\Queries\StaffPicker;
use App\Services\LeadService;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    public function index(Request $request, MarketingWork $work, StaffPicker $staff): Response
    {
        $user = $request->user();
        $status = in_array($request->query('status'), ['qualified', 'lost'], true) ? (string) $request->query('status') : 'mine';
        $search = trim($request->string('q')->toString());

        $leads = $this->tab($user, $status)
            ->when($search !== '', fn (Builder $query) => $query->search($search));

        $rows = Paging::of($leads
            ->with([
                'client.contacts',
                'client.user',
                'client.teamChat',
                'client.inquiries.projects',
                'owner',
                'notes.user',
                'latestInquiry.projects',
                'latestInquiry.decision',
                'bookings' => fn ($booking) => $booking->whereIn('status', BookingStatus::upcoming())->with(['lead', 'sales', 'responses'])->orderBy('starts_at'),
            ])
            ->latest('claimed_at')
            ->latest('id'));

        $visits = ShowroomBooking::query()
            ->whereHas('lead', fn ($lead) => $lead->where('owner_id', $user->id))
            ->where('status', BookingStatus::Pending)
            ->where('starts_at', '>', now())
            ->with(['lead.client', 'lead.inquiries.staff.user', 'sales', 'responses.sales'])
            ->orderBy('starts_at')
            ->get();

        $qualify = $this->toQualify($user, $request->query('inquiry'));

        return Inertia::render('marketing/leads', [
            'unclaimed' => $work->unclaimedLeads()->map(fn (Lead $lead): array => LeadPresenter::unclaimed($lead)),
            'filters' => ['q' => $search, 'status' => $status],
            'paging' => Paging::present($rows),
            'leads' => $rows->getCollection()->map(fn (Lead $lead): array => [...LeadPresenter::row($lead), 'view' => LeadPresenter::view($lead)]),
            'qualify' => $qualify === null ? null : [
                'reference' => $qualify->reference,
                'title' => $qualify->title(),
                'client' => $qualify->client->full_name,
                'has_account' => $qualify->client->user_id !== null,
                // Opened from a button, so the page moves down to it.
                'asked' => $request->filled('inquiry'),
            ],
            'salesPeople' => $staff->withOpenInquiries(Role::Sales),
            'draftsmen' => $staff->withOpenInquiries(Role::Draftsman),
            'visitsToAssign' => $visits->map(fn (ShowroomBooking $visit): array => [
                ...VisitPresenter::row($visit),
                'people' => $staff->forVisit($visit),
            ]),
        ]);
    }

    public function claim(Request $request, Lead $lead, LeadService $leads): RedirectResponse
    {
        Gate::authorize('claim', $lead);
        $leads->claim($lead, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$lead->client->full_name} is now your lead."]);

        return back();
    }

    public function storeNote(Request $request, Lead $lead, LeadService $leads): RedirectResponse
    {
        Gate::authorize('update', $lead);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $leads->addNote($lead, $request->user(), $data['body']);

        return back();
    }

    /** @return Builder<Lead> */
    private function tab(User $user, string $tab): Builder
    {
        $mine = Lead::query()->ownedBy($user);

        return match ($tab) {
            'qualified' => $mine->decided(InquiryDecisionType::Qualified),
            'lost' => $mine->decided(InquiryDecisionType::Lost),
            default => $mine->undecided(),
        };
    }

    /** The inquiry asked for, or the latest one waiting for a decision. */
    private function toQualify(User $user, mixed $reference): ?Inquiry
    {
        return Inquiry::query()
            ->whereHas('lead', fn ($lead) => $lead->where('owner_id', $user->id))
            ->whereDoesntHave('decision')
            ->where('status', 'pending')
            ->when(is_string($reference), fn ($query) => $query->orderByRaw('reference = ? desc', [$reference]))
            ->with(['client', 'projects'])
            // In the order of the list above it.
            ->orderByDesc(Lead::query()->select('claimed_at')->whereColumn('leads.client_id', 'inquiries.client_id'))
            ->latest('id')
            ->first();
    }
}
