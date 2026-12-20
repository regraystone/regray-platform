<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ContactType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\Client;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * The Profile hub, as in Regray: who is signed in, and the doors to their
     * account. Quotations, addresses and rewards stay null until those pages
     * are built, so their doors are not drawn yet.
     */
    public function show(Request $request): Response
    {
        return Inertia::render('settings/index', [
            'summary' => [
                'phone' => $this->phone($request->user()),
                'company' => $request->user()->client?->company,
                'openQuotations' => null,
                'hasDefaultAddress' => null,
                'rewards' => null,
            ],
        ]);
    }

    /** The Settings hub: the account, and this session. */
    public function settings(): Response
    {
        return Inertia::render('settings/menu');
    }

    /** Account & Security: the profile, the email switch and deactivating the account. */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'phone' => $this->phone($user),
            'closingRefusal' => $user->closingRefusal(),
            'emailPreferences' => [
                'on' => $user->wantsEmail(),
                'termsAcceptedAt' => $user->termsAcceptances()->latest('accepted_at')->first()?->accepted_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * Update the user's profile information. A client's name is also on their
     * client record, which is the one staff see.
     */
    public function update(ProfileUpdateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user()->fill($request->safe()->only(['name', 'email']));
        $changed = array_keys($user->getDirty());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        DB::transaction(function () use ($request, $audit, $user, $changed): void {
            $user->save();

            if (! $user->isStaff()) {
                $before = $this->phone($user);
                $client = Client::query()->updateOrCreate(['user_id' => $user->id], ['full_name' => $user->name]);
                $client->savePhone($request->validated('phone'));

                if ($this->phone($user->refresh()) !== $before) {
                    $changed[] = 'phone';
                }
            }

            // What changed, but not the values: entries are never deleted, and the account may be.
            if ($changed !== []) {
                $audit->record($user, 'account.updated', $user, array_fill_keys($changed, [null, null]));
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Deactivate the user's account, to be deleted in 30 days unless they take it
     * back. One whose records must be kept stays open, and they are told why.
     */
    public function destroy(ProfileDeleteRequest $request, AccountService $accounts): RedirectResponse
    {
        $refusal = $accounts->deactivate($request->user());

        if ($refusal !== null) {
            return back()->withErrors(['account' => $refusal]);
        }

        // Not logout(): it would give the account a new remember token.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function phone(User $user): ?string
    {
        $phone = $user->client?->contact(ContactType::Phone);

        return $phone === null ? null : PhoneNumber::display($phone);
    }
}
