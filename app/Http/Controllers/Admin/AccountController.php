<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\ProfileValidationRules;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AccountPresenter;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\User;
use App\Services\StaffAccounts;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** The staff accounts. Clients make their own, so they are not listed here. */
class AccountController extends Controller
{
    use ProfileValidationRules;

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $role = Role::tryFrom($request->string('role')->toString());
        $tab = $request->string('tab')->toString() === 'deactivated' ? 'deactivated' : 'active';
        $deactivated = fn (Builder $profile) => $profile->whereNotNull('deactivated_at');

        $staff = fn (): Builder => User::query()->whereHas('roles', fn (Builder $any) => $any->where('name', '!=', 'client'));
        $rows = Paging::of($staff()
            ->when($tab === 'active', fn (Builder $query) => $query->whereDoesntHave('profile', $deactivated), fn (Builder $query) => $query->whereHas('profile', $deactivated))
            ->when($role !== null, fn (Builder $query) => $query->role($role->value))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('email', 'ilike', '%'.addcslashes($search, '%_\\').'%')))
            ->with(['roles', 'profile'])
            ->select('users.*')->selectRaw(AccountPresenter::LAST_SIGN_IN.' as last_sign_in')
            ->orderBy('name'));

        return Inertia::render('admin/accounts', [
            'filters' => ['q' => $search, 'role' => $role?->value, 'tab' => $tab],
            'counts' => [
                'active' => $staff()->whereDoesntHave('profile', $deactivated)->count(),
                'deactivated' => $staff()->whereHas('profile', $deactivated)->count(),
            ],
            'roles' => AccountPresenter::roles(),
            'paging' => Paging::present($rows),
            'accounts' => $rows->getCollection()->map(fn (User $user): array => AccountPresenter::row($user))->values(),
        ]);
    }

    public function show(User $user): Response
    {
        abort_unless($user->isStaff(), 404);
        $user->load(['roles', 'profile']);

        $inquiries = Inquiry::query()->assignedTo($user)->whereIn('status', InquiryStatus::open())
            ->with(['client', 'projects', 'staff'])->latest('id')->get();
        $leads = Lead::query()->ownedBy($user)->undecided()->count();

        return Inertia::render('admin/account', [
            'account' => AccountPresenter::detail($user),
            'roles' => AccountPresenter::roles(),
            'inquiries' => $inquiries->map(fn (Inquiry $inquiry): array => [
                'reference' => $inquiry->reference,
                'title' => $inquiry->title(),
                'client' => $inquiry->client->full_name,
                'as' => $inquiry->staff->firstWhere('user_id', $user->id)?->role->label(),
            ])->values(),
            'leads' => $leads,
        ]);
    }

    public function store(Request $request, StaffAccounts $accounts): RedirectResponse
    {
        $data = $request->validate([
            ...$this->profileRules(),
            'phone' => ['nullable', ...array_slice($this->phoneRules(), 2)],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', 'string', Password::defaults()],
        ], $this->messages());

        $user = $accounts->create($request->user(), [
            'name' => trim($data['name']),
            'email' => strtolower($data['email']),
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'role' => Role::from($data['role']),
            'password' => $data['password'],
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name}’s account is ready. Give them the temporary password."]);

        return back(303);
    }

    public function update(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate([
            ...$this->profileRules($user->id),
            'phone' => ['nullable', ...array_slice($this->phoneRules(), 2)],
            'role' => ['required', Rule::enum(Role::class)],
        ], $this->messages());

        $accounts->update($request->user(), $user, [
            'name' => trim($data['name']),
            'email' => strtolower($data['email']),
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'role' => Role::from($data['role']),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} saved."]);

        return back(303);
    }

    public function resetPassword(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate(['password' => ['required', 'string', Password::defaults()]]);

        $accounts->resetPassword($request->user(), $user, $data['password']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} has a new temporary password. They choose their own when they sign in."]);

        return back(303);
    }

    public function deactivate(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $accounts->deactivate($request->user(), $user, blank($data['reason'] ?? null) ? null : trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} can no longer sign in."]);

        return back(303);
    }

    public function reactivate(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        $accounts->reactivate($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} can sign in again."]);

        return back(303);
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'name.required' => 'Enter their full name.',
            'email.unique' => 'Someone already uses this email.',
            'role.required' => 'Choose their role.',
        ];
    }
}
