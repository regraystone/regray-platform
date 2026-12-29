<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FailedSignIn;
use App\Models\User;
use App\Queries\SignIns;
use App\Services\SignOut;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Who is signed in, and on what. */
class SignInController extends Controller
{
    public function index(Request $request, SignIns $signIns): Response
    {
        $isFailed = $request->query('tab') === 'failed';
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'person' => in_array($request->query('person'), ['staff', 'clients'], true) ? (string) $request->query('person') : null,
            'sort' => $request->query('sort') === 'name' ? 'name' : 'newest',
        ];

        return Inertia::render('admin/sign-ins', [
            'filters' => [...$filters, 'tab' => $isFailed ? 'failed' : null],
            'counts' => ['open' => SignIns::open()->count(), 'failed' => FailedSignIn::query()->count()],
            'is_kept' => SignIns::isKept(),
            'keep_days' => FailedSignIn::KEEP_DAYS,
            'devices' => $isFailed ? null : $signIns->devices($filters, $request->session()->getId()),
            'failed' => $isFailed ? $signIns->failed($filters) : null,
        ]);
    }

    public function destroy(Request $request, User $user, SignOut $signOut): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'size:64'], 'everywhere' => ['required', 'boolean']]);
        $signOut->from($request->user(), $user, $data['key'], $request->boolean('everywhere'), $request->session()->getId());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} is signed out."]);

        return back(303);
    }
}
