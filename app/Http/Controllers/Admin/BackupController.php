<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BackupRequest;
use App\Models\User;
use App\Services\ApprovalBackups;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Who approves while the owner is away. Only the Administrator names them, and for which days. */
class BackupController extends Controller
{
    public function store(BackupRequest $request, ApprovalBackups $backups): RedirectResponse
    {
        $data = $request->validated();
        $owner = User::query()->whereKey($data['owner_id'])->firstOrFail();
        $person = User::query()->whereKey($data['backup_id'])->firstOrFail();
        $backups->name($owner, $person, LocalTime::parse($data['from']), LocalTime::parse($data['to']), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$person->name} approves for {$owner->name} on those days."]);

        return back(303);
    }

    public function destroy(Request $request, User $owner, ApprovalBackups $backups): RedirectResponse
    {
        abort_unless($owner->hasRole(Role::Owner->value), 404);
        $backups->end($owner, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$owner->name} has no backup now."]);

        return back(303);
    }
}
