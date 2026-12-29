<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\User;
use App\Services\ClientLinks;
use App\Services\StaffReassignment;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Linking a client to their new account, and changing who looks after a client. */
class PeopleController extends Controller
{
    public function index(Request $request, ClientLinks $links): Response
    {
        $user = $request->user();

        return Inertia::render('admin/people', [
            'links' => $user->can('clients.link') ? $links->waiting()->map(fn (array $match): array => [
                'record' => self::record($match['record']),
                'account' => [
                    'id' => $match['user']->id,
                    'name' => $match['user']->name,
                    'email' => $match['user']->email,
                    'verified' => $match['user']->email_verified_at !== null,
                    'phone' => self::phone(Client::query()->where('user_id', $match['user']->id)->with('contacts')->first()),
                    'added' => $match['user']->created_at === null ? null : LocalTime::since($match['user']->created_at),
                ],
                'by' => $match['by'],
            ])->values() : [],
            'marketing' => self::people(Role::Marketing),
            'sales' => self::people(Role::Sales),
            'draftsmen' => self::people(Role::Draftsman),
        ]);
    }

    /** Claimed leads whose client matches the search. */
    public function leads(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->toString());

        return response()->json(Lead::query()->whereNotNull('owner_id')
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with(['client', 'owner'])->withCount('inquiries')
            ->latest('id')->limit(10)->get()
            ->map(fn (Lead $lead): array => [
                'id' => $lead->id,
                'label' => $lead->client->full_name,
                'note' => "Lead owner {$lead->owner?->name}, {$lead->inquiries_count} ".($lead->inquiries_count === 1 ? 'inquiry' : 'inquiries'),
                'owner_id' => $lead->owner_id,
            ]));
    }

    /** Open inquiries with a team, whose reference or client matches the search. */
    public function inquiries(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->toString());

        return response()->json(Inquiry::query()->whereIn('status', InquiryStatus::open())->whereHas('staff')
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with(['client', 'projects', 'staff.user'])
            ->latest('id')->limit(10)->get()
            ->map(fn (Inquiry $inquiry): array => [
                'id' => $inquiry->reference,
                'label' => "{$inquiry->reference}, {$inquiry->client->full_name}",
                'note' => $inquiry->title(),
                'sales' => $inquiry->assigned(Role::Sales)?->only(['id', 'name']),
                'draftsman' => $inquiry->assigned(Role::Draftsman)?->only(['id', 'name']),
            ]));
    }

    public function link(Request $request, Client $client, User $user, ClientLinks $links): RedirectResponse
    {
        $links->link($request->user(), $client, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} now sees their inquiries in their account."]);

        return back(303);
    }

    public function dismiss(Request $request, Client $client, User $user, ClientLinks $links): RedirectResponse
    {
        $links->dismiss($request->user(), $client, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$client->full_name} and {$user->name} stay apart."]);

        return back(303);
    }

    public function moveLead(Request $request, Lead $lead, StaffReassignment $staff): RedirectResponse
    {
        $data = $request->validate([
            'owner_id' => ['required', 'integer', Rule::in(User::role(Role::Marketing->value)->active()->pluck('id'))],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'owner_id.required' => 'Choose the new lead owner.',
            'owner_id.in' => 'Choose someone from Marketing.',
            'reason.required' => 'Say why the lead moves.',
        ]);
        $owner = User::query()->whereKey($data['owner_id'])->firstOrFail();

        $staff->moveLead($request->user(), $lead, $owner, trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$owner->name} owns {$lead->client->full_name} now."]);

        return back(303);
    }

    public function replace(Request $request, Inquiry $inquiry, StaffReassignment $staff): RedirectResponse
    {
        $role = Role::tryFrom($request->string('role')->toString());
        $data = $request->validate([
            'role' => ['required', Rule::in([Role::Sales->value, Role::Draftsman->value])],
            'user_id' => ['required', 'integer', Rule::in($role === null ? [] : User::role($role->value)->active()->pluck('id'))],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'user_id.required' => 'Choose who takes over.',
            'user_id.in' => 'Choose someone with that role.',
            'reason.required' => 'Say why they are replaced.',
        ]);
        $person = User::query()->whereKey($data['user_id'])->firstOrFail();

        $staff->replaceStaff($request->user(), $inquiry, Role::from($data['role']), $person, trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$person->name} is on {$inquiry->reference} now."]);

        return back(303);
    }

    /** @return array<string, mixed> */
    private static function record(Client $record): array
    {
        $inquiries = $record->inquiries->count();

        return [
            'id' => $record->id,
            'name' => $record->full_name,
            'email' => $record->contact(ContactType::Email),
            'phone' => self::phone($record),
            'added' => LocalTime::since($record->created_at),
            'holds' => collect([
                $record->lead === null ? null : ($record->lead->owner === null ? 'An unclaimed lead' : "A lead of {$record->lead->owner->name}"),
                $inquiries === 0 ? null : $inquiries.' '.($inquiries === 1 ? 'inquiry' : 'inquiries'),
            ])->filter()->implode(', ') ?: 'No inquiries yet',
        ];
    }

    private static function phone(?Client $client): ?string
    {
        $phone = $client?->contact(ContactType::Phone);

        return $phone === null ? null : PhoneNumber::display($phone);
    }

    /** @return list<array{value: int, label: string, open: int}> */
    private static function people(Role $role): array
    {
        return array_values(User::role($role->value)->active()->orderBy('name')
            ->withCount(['inquiryAssignments as open' => fn (Builder $row) => $row->whereNull('removed_at')
                ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->whereIn('status', InquiryStatus::open()))])
            ->get()
            ->map(fn (User $user): array => ['value' => $user->id, 'label' => $user->name, 'open' => (int) $user->getAttribute('open')])
            ->all());
    }
}
