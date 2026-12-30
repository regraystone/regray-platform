<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\User;
use App\Services\StaffReassignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Inertia\Inertia;

/** Changes who looks after a client. */
class ReassignmentController extends Controller
{
    public function lead(Request $request, Lead $lead, StaffReassignment $staff): RedirectResponse
    {
        $data = $request->validate([
            'owner_id' => ['required', 'integer', self::has(Role::Marketing)],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'owner_id.required' => 'Choose the new lead owner.',
            'owner_id.in' => 'Choose someone from Marketing.',
            'reason.required' => 'Say why the lead moves.',
        ]);
        $owner = User::query()->findOrFail($request->integer('owner_id'));

        $staff->moveLead($request->user(), $lead, $owner, trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$owner->name} is the lead owner of {$lead->client->full_name} now."]);

        return back(303);
    }

    /** Only the one who changes is sent. */
    public function team(Request $request, Inquiry $inquiry, StaffReassignment $staff): RedirectResponse
    {
        $data = $request->validate([
            'sales_id' => ['nullable', 'required_without:draftsman_id', 'integer', self::has(Role::Sales)],
            'draftsman_id' => ['nullable', 'integer', self::has(Role::Draftsman)],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'sales_id.required_without' => 'Choose another sales person or draftsman.',
            '*.in' => 'Choose someone with that role.',
            'reason.required' => 'Say why the team changes.',
        ]);

        $staff->changeTeam(
            $request->user(),
            $inquiry,
            User::query()->find($request->integer('sales_id')),
            User::query()->find($request->integer('draftsman_id')),
            trim($data['reason']),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => "The team of {$inquiry->reference} is changed."]);

        return back(303);
    }

    private static function has(Role $role): In
    {
        return Rule::in(User::role($role->value)->active()->pluck('id'));
    }
}
