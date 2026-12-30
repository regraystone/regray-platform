<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\ProfileValidationRules;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AccountPresenter;
use App\Models\User;
use App\Services\StaffAccounts;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use SensitiveParameter;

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

        $work = StaffAccounts::openWork(array_values($rows->getCollection()->modelKeys()));

        return Inertia::render('admin/accounts', [
            'filters' => ['q' => $search, 'role' => $role?->value, 'tab' => $tab],
            'counts' => [
                'active' => $staff()->whereDoesntHave('profile', $deactivated)->count(),
                'deactivated' => $staff()->whereHas('profile', $deactivated)->count(),
            ],
            'roles' => AccountPresenter::roles(),
            'permissions' => count(Permission::cases()),
            'paging' => Paging::present($rows),
            'accounts' => $rows->getCollection()->map(fn (User $user): array => AccountPresenter::row($user, $work))->values(),
        ]);
    }

    public function store(Request $request, StaffAccounts $accounts): RedirectResponse
    {
        $this->lowercaseEmail($request);
        $data = $request->validate([
            ...$this->profileRules(),
            'phone' => ['nullable', ...array_slice($this->phoneRules(), 2)],
            'role' => ['required', Rule::enum(Role::class)],
        ], $this->messages());

        $user = $accounts->create($request->user(), [
            'name' => trim($data['name']),
            'email' => $data['email'],
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'role' => Role::from($data['role']),
        ], $password = StaffAccounts::newPassword());

        return $this->withPassword($user, $password, "{$user->name}’s account is ready.");
    }

    public function update(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $this->lowercaseEmail($request);
        $data = $request->validate([
            ...$this->profileRules($user->id),
            'phone' => ['nullable', ...array_slice($this->phoneRules(), 2)],
            'role' => ['required', Rule::enum(Role::class)],
        ], $this->messages());

        $accounts->update($request->user(), $user, [
            'name' => trim($data['name']),
            'email' => $data['email'],
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'role' => Role::from($data['role']),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} saved."]);

        return back(303);
    }

    public function resetPassword(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        $accounts->resetPassword($request->user(), $user, $password = StaffAccounts::newPassword());

        return $this->withPassword($user, $password, "{$user->name} has a new password.");
    }

    public function turnOffTwoFactor(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        $accounts->turnOffTwoFactor($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Two-factor is off for {$user->name}."]);

        return back(303);
    }

    public function deactivate(Request $request, User $user, StaffAccounts $accounts): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write why you deactivate it.']);

        $accounts->deactivate($request->user(), $user, trim($data['reason']));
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

    /** Before the check, so the same email in other letters is found. */
    private function lowercaseEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
    }

    /** The password goes to the next page only. After that nobody can see it again. */
    private function withPassword(User $user, #[SensitiveParameter] string $password, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        Inertia::flash('new_password', ['name' => $user->name, 'email' => $user->email, 'password' => $password]);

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
