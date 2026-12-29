<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryForm;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\LeadPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Http\Requests\Marketing\QualifyInquiryRequest;
use App\Http\Requests\Marketing\StoreInquiryRequest;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\User;
use App\Queries\InquiryHistory;
use App\Queries\MarketingWork;
use App\Queries\SalesWork;
use App\Queries\StaffPicker;
use App\Services\InquiryService;
use App\Services\LeadService;
use App\Services\WorkNotifier;
use App\Support\Paging;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InquiryController extends Controller
{
    public function index(Request $request, MarketingWork $work): Response
    {
        $user = $request->user();
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sort = InquiryPresenter::sort($request->string('sort')->toString());

        $inquiries = Inquiry::query()
            ->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            // Completed and cancelled ones show only when asked for.
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status), fn (Builder $query) => $query->whereIn('status', InquiryStatus::open()));

        $rows = Paging::of($inquiries->with([...SalesInquiryPresenter::LISTED, 'client.teamChat', 'conversation', 'lead', 'projects', 'decision'])
            ->when($sort === 'oldest', fn (Builder $query) => $query->oldest()->oldest('id'), fn (Builder $query) => $query->latest()->latest('id')));

        return Inertia::render('marketing/inquiries', [
            'unclaimed' => $work->unclaimedLeads()
                ->filter(fn (Lead $lead): bool => $lead->latestInquiry !== null)
                ->map(fn (Lead $lead): array => [...LeadPresenter::unclaimed($lead), 'reference' => $lead->latestInquiry?->reference])
                ->values(),
            'filters' => ['q' => $search, 'status' => $status?->value, 'sort' => $sort],
            'sorts' => InquiryPresenter::sorts(),
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], [...InquiryStatus::open(), InquiryStatus::Completed, InquiryStatus::Cancelled]),
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => [
                ...SalesInquiryPresenter::listed($inquiry),
                'can_qualify' => $inquiry->awaitsDecision(),
                'can_edit' => $user->can('edit', $inquiry),
                'client_id' => $inquiry->client_id,
                // The client's own chat, until the inquiry has its group chat.
                'chat_id' => $inquiry->conversation->id ?? $inquiry->client->teamChat?->id,
            ]),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, StaffPicker $staff, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);

        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE]);

        return Inertia::render('marketing/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            'inquiry' => InquiryPresenter::detail($inquiry),
            'progress' => OwnerInquiryPresenter::progress($inquiry, forOwner: false),
            'mine' => $request->user()->can('update', $inquiry),
            'canEdit' => $request->user()->can('edit', $inquiry),
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'salesPeople' => $staff->withOpenInquiries(Role::Sales),
            'draftsmen' => $staff->withOpenInquiries(Role::Draftsman),
            'booking' => VisitController::times(),
        ]);
    }

    /** Recording an inquiry for a client whose lead the user owns. */
    public function create(Request $request): Response
    {
        Gate::authorize(Permission::InquiriesCreate->value);
        $user = $request->user();

        $client = $request->integer('client') > 0
            ? Client::query()->with(['contacts', 'lead', 'user'])->find($request->integer('client'))
            : null;

        if ($client !== null && ($client->lead === null || ! $user->can('createInquiry', $client->lead))) {
            abort(403);
        }

        return Inertia::render('marketing/record-inquiry', [
            'client' => $client === null ? null : [
                'id' => $client->id,
                'name' => $client->full_name,
                'company' => $client->company,
                'phone' => $client->contact(ContactType::Phone) === null ? null : PhoneNumber::display((string) $client->contact(ContactType::Phone)),
                'email' => $client->contact(ContactType::Email) ?? $client->user?->email,
                'has_account' => $client->user_id !== null,
                'source' => $client->lead->source->value,
            ],
            'clients' => $client !== null ? [] : self::clientsOf($user),
            'sources' => LeadSource::options(LeadSource::cases()),
            ...InquiryForm::options(),
        ]);
    }

    public function store(StoreInquiryRequest $request, InquiryService $inquiries, WorkNotifier $notifier): RedirectResponse
    {
        $inquiry = $inquiries->create($request->client(), $request->user(), $request->details());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is saved. Qualify it when you are ready."]);

        return redirect()->to($notifier->inquiryUrl($request->user(), $inquiry));
    }

    public function qualify(QualifyInquiryRequest $request, Inquiry $inquiry, LeadService $leads, WorkNotifier $notifier): RedirectResponse
    {
        $leads->qualify(
            $inquiry,
            $request->user(),
            User::query()->findOrFail($request->integer('sales_id')),
            User::query()->findOrFail($request->integer('draftsman_id')),
            $request->validated('note'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $inquiry->client->user_id === null
            ? "{$inquiry->reference} is qualified. Sales will contact the client."
            : "{$inquiry->reference} is qualified, and the group chat is open."]);

        return redirect()->to($notifier->inquiryUrl($request->user(), $inquiry));
    }

    public function markLost(Request $request, Inquiry $inquiry, LeadService $leads, WorkNotifier $notifier): RedirectResponse
    {
        Gate::authorize('update', $inquiry);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $leads->markLost($inquiry, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is marked as lost."]);

        return redirect()->to($notifier->inquiryUrl($request->user(), $inquiry));
    }

    /**
     * The clients whose lead the user works on, to pick from.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function clientsOf(User $user): array
    {
        return array_values(Client::query()
            ->whereHas('lead', fn (Builder $lead) => $lead->handledBy($user))
            ->orderBy('full_name')
            ->get(['id', 'full_name'])
            ->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->full_name])
            ->all());
    }
}
