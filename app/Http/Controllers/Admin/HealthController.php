<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\BackUpDatabase;
use App\Services\AuditLogger;
use App\Services\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Whether every part of the system works. */
class HealthController extends Controller
{
    public function index(SystemHealth $health): Response
    {
        return Inertia::render('admin/health', [
            'checked' => $health->checkedAt(),
            'parts' => $health->parts(),
            'jobs' => $health->jobs(),
            'backup' => $health->backup(),
        ]);
    }

    public function check(SystemHealth $health): RedirectResponse
    {
        $health->check();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Every part is checked.']);

        return back(303);
    }

    public function backUp(Request $request, AuditLogger $audit): RedirectResponse
    {
        BackUpDatabase::dispatch();
        $audit->record($request->user(), 'system.backup_asked', $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The backup is on its way. Look here again in a few minutes.']);

        return back(303);
    }
}
