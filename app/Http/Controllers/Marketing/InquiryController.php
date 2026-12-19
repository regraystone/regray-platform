<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\ContactType;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\Permission;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\LeadPresenter;
use App\Http\Requests\Marketing\QualifyInquiryRequest;
use App\Http\Requests\Marketing\StoreInquiryRequest;
use App\Models\Brand;
use App\Models\Client;
use App\Models\EdgeProfile;
use App\Models\Finish;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Queries\MarketingWork;
use App\Queries\StaffPicker;
use App\Services\InquiryService;
use App\Services\LeadService;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InquiryController extends Controller
{
    private const int PAGE = 10;

    public function index(Request $request, MarketingWork $work, StaffPicker $staff): Response
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), ['completed', 'cancelled'], true) ? (string) $request->query('tab') : 'open';
        $show = max(self::PAGE, min(500, $request->integer('show', self::PAGE)));
        $search = trim($request->string('q')->toString());
        $status = InquiryStatus::tryFrom($request->string('status')->toString());
        $sales = $request->integer('sales') ?: null;

        $inquiries = $this->tab($user, $tab)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn (Builder $any) => $any
                    ->where('reference', 'ilike', $like)
                    ->orWhereHas('client', fn (Builder $client) => $client->where('full_name', 'ilike', $like))
                    ->orWhereHas('projects', fn (Builder $project) => $project->where('name', 'ilike', $like)));
            })
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($sales !== null, fn (Builder $query) => $query->whereHas('staff', fn (Builder $row) => $row->where('role', Role::Sales)->where('user_id', $sales)));

        return Inertia::render('marketing/inquiries', [
            'unclaimed' => $work->unclaimedLeads()
                ->filter(fn (Lead $lead): bool => $lead->latestInquiry !== null)
                ->map(fn (Lead $lead): array => [...LeadPresenter::unclaimed($lead), 'reference' => $lead->latestInquiry?->reference])
                ->values(),
            'tab' => $tab,
            'counts' => [
                'open' => $this->tab($user, 'open')->count(),
                'completed' => $this->tab($user, 'completed')->count(),
                'cancelled' => $this->tab($user, 'cancelled')->count(),
            ],
            'filters' => ['q' => $search, 'status' => $status?->value, 'sales' => $sales],
            'statuses' => array_map(fn (InquiryStatus $case): array => ['value' => $case->value, 'label' => $case->label()], InquiryStatus::open()),
            'salesPeople' => $staff->withOpenInquiries(Role::Sales),
            'total' => $inquiries->clone()->count(),
            'inquiries' => $inquiries
                ->with(['client', 'projects', 'decision', 'staff.user'])
                ->latest()
                ->latest('id')
                ->limit($show)
                ->get()
                ->map(fn (Inquiry $inquiry): array => InquiryPresenter::row($inquiry)),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, StaffPicker $staff): Response
    {
        Gate::authorize('view', $inquiry);

        $inquiry->load([
            'client.contacts', 'client.user', 'client.teamChat', 'lead.owner', 'lead.notes.user', 'address.barangay.city.province', 'decision', 'conversation',
            'projects.service', 'projects.application', 'projects.brands', 'projects.files',
            'projects.items.product', 'projects.items.finish', 'projects.items.edgeProfile',
            'staff.user', 'notes.user', 'statusHistory.changedBy',
        ]);

        return Inertia::render('marketing/inquiry', [
            'inquiry' => InquiryPresenter::detail($inquiry),
            'mine' => $request->user()->can('update', $inquiry),
            'salesPeople' => $staff->withOpenInquiries(Role::Sales),
            'draftsmen' => $staff->withOpenInquiries(Role::Draftsman),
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
            'propertyTypes' => array_map(fn (PropertyType $case): array => ['value' => $case->value, 'label' => $case->label()], PropertyType::cases()),
            'deliveryMethods' => array_map(fn (DeliveryMethod $case): array => ['value' => $case->value, 'label' => $case->label()], DeliveryMethod::cases()),
            'services' => Service::query()->where('is_active', true)->with('serviceType')->orderBy('service_type_id')->orderBy('sort_order')->get()
                ->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'type' => $service->serviceType->name,
                    'requires_stones' => $service->requires_stones,
                    'is_application' => $service->is_application,
                    'has_applications' => $service->has_applications,
                ]),
            'products' => Product::query()->shown()->with('brand')->get()->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'type' => $product->type->value,
                'brand' => $product->brand?->name,
            ]),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'finishes' => Finish::query()->orderBy('id')->get(['id', 'name']),
            'edges' => EdgeProfile::query()->orderBy('id')->get(['id', 'name']),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
    }

    public function store(StoreInquiryRequest $request, InquiryService $inquiries): RedirectResponse
    {
        $inquiry = $inquiries->create($request->client(), $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is saved. Qualify it when you are ready."]);

        return to_route('marketing.inquiries.show', $inquiry);
    }

    public function qualify(QualifyInquiryRequest $request, Inquiry $inquiry, LeadService $leads): RedirectResponse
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

        return to_route('marketing.inquiries.show', $inquiry);
    }

    public function markLost(Request $request, Inquiry $inquiry, LeadService $leads): RedirectResponse
    {
        Gate::authorize('update', $inquiry);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $leads->markLost($inquiry, $request->user(), $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference} is marked as lost."]);

        return to_route('marketing.inquiries.show', $inquiry);
    }

    /**
     * The clients whose lead the user owns, to pick from.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function clientsOf(User $user): array
    {
        return array_values(Client::query()
            ->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id))
            ->orderBy('full_name')
            ->get(['id', 'full_name'])
            ->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->full_name])
            ->all());
    }

    /** @return Builder<Inquiry> */
    private function tab(User $user, string $tab): Builder
    {
        $mine = Inquiry::query()->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id));

        return match ($tab) {
            'completed' => $mine->where('status', InquiryStatus::Completed),
            'cancelled' => $mine->where('status', InquiryStatus::Cancelled),
            default => $mine->whereIn('status', InquiryStatus::open()),
        };
    }
}
