<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\BackupRequest;
use App\Models\User;
use App\Services\ApprovalBackups;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Who approves while the owner is away. */
class BackupController extends Controller
{
    public function store(BackupRequest $request, ApprovalBackups $backups): RedirectResponse
    {
        $data = $request->validated();
        $person = User::query()->whereKey($data['backup_id'])->firstOrFail();
        $backups->name($request->user(), $person, LocalTime::parse($data['from']), LocalTime::parse($data['to']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$person->name} is your backup."]);

        return back();
    }

    public function destroy(Request $request, ApprovalBackups $backups): RedirectResponse
    {
        $backups->end($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'You have no backup now.']);

        return back();
    }
}
