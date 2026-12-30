<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Queries\FailedTasks;
use App\Services\FailedTaskActions;
use App\Support\Paging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Emails and messages that did not go through. */
class FailedTaskController extends Controller
{
    public function index(Request $request, FailedTasks $tasks): Response
    {
        $search = trim($request->string('q')->toString());
        $type = array_key_exists($request->string('type')->toString(), FailedTasks::TYPES) ? $request->string('type')->toString() : null;
        $isOldest = $request->query('sort') === 'oldest';
        $all = $tasks->all();
        $rows = $all
            ->when($type !== null, fn ($rows) => $rows->where('type', $type))
            ->when($search !== '', fn ($rows) => $rows->filter(fn (array $row): bool => mb_stripos("{$row['name']} {$row['note']} {$row['about']}", $search) !== false))
            ->when($isOldest, fn ($rows) => $rows->reverse())
            ->values();
        $page = Paging::slice($rows);

        return Inertia::render('admin/failed', [
            'filters' => ['q' => $search, 'type' => $type, 'sort' => $isOldest ? 'oldest' : 'newest'],
            'types' => collect(FailedTasks::TYPES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'counts' => $all->whereNotNull('again')->countBy('type'),
            'keep_days' => FailedTasks::KEEP_DAYS,
            'paging' => Paging::present($page),
            'tasks' => $page->items(),
        ]);
    }

    /** Tries one again, or all of them. */
    public function retry(Request $request, FailedTaskActions $actions, ?string $id = null): RedirectResponse
    {
        $count = $actions->retry($request->user(), $id);
        Inertia::flash('toast', ['type' => 'success', 'message' => $count === 1 ? 'The task is being tried again.' : "{$count} tasks are being tried again."]);

        return back(303);
    }

    public function destroy(Request $request, string $id, FailedTaskActions $actions): RedirectResponse
    {
        $actions->dismiss($request->user(), $id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The task is dismissed.']);

        return back(303);
    }
}
