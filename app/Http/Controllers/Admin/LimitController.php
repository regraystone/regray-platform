<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Catalog\ProjectCatalog;
use App\Services\StockPhotos;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** How many files people can upload, and how large. A change applies to new files only. */
class LimitController extends Controller
{
    private const array NAMES = ['per_project' => 'files.per_project', 'largest_mb' => 'files.largest_mb', 'message_mb' => 'files.message_mb'];

    public function index(Settings $settings): Response
    {
        $changes = DB::table('audit_log_values')->join('audit_logs', 'audit_logs.id', '=', 'audit_log_values.audit_log_id')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->where('audit_logs.event', 'settings.changed')->whereIn('audit_log_values.field', self::NAMES)
            ->orderByDesc('audit_log_values.id')->limit(5)
            ->get(['audit_log_values.id', 'audit_log_values.field', 'audit_log_values.old_value', 'audit_log_values.new_value', 'audit_logs.created_at', 'users.name']);

        return Inertia::render('admin/limits', [
            'limits' => array_map($settings->int(...), self::NAMES),
            'most' => array_map(Settings::most(...), self::NAMES),
            'fixed' => ['mb' => Settings::FIXED_MB, 'stock' => StockPhotos::MOST, 'project' => ProjectCatalog::MOST_PHOTOS],
            'changes' => $changes->map(fn (object $row): array => [
                'id' => $row->id,
                'limit' => array_search($row->field, self::NAMES, true),
                'from' => (int) $row->old_value,
                'to' => (int) $row->new_value,
                'by' => $row->name ?? 'Deleted account',
                'when' => LocalTime::from(Carbon::parse($row->created_at))->format('M j, Y, g:i A'),
            ]),
        ]);
    }

    public function update(Request $request, Settings $settings, AuditLogger $audit): RedirectResponse
    {
        $range = fn (string $name): array => ['required', 'integer', 'min:'.Settings::RANGES[$name][0], 'max:'.Settings::most($name)];
        $data = $request->validate([
            'per_project' => $range('files.per_project'),
            'largest_mb' => $range('files.largest_mb'),
            'message_mb' => [...$range('files.message_mb'), 'gte:largest_mb'],
        ], [
            'message_mb.gte' => 'One message must hold at least one file of the largest size.',
        ], ['per_project' => 'number of files', 'largest_mb' => 'largest file', 'message_mb' => 'most in one message']);

        $isChanged = DB::transaction(function () use ($request, $settings, $audit, $data): bool {
            $changes = [];

            foreach (self::NAMES as $key => $name) {
                if ($settings->int($name) !== (int) $data[$key]) {
                    $changes[$name] = [$settings->int($name), (int) $data[$key]];
                }
            }

            if ($changes === []) {
                return false;
            }

            $settings->save(array_map(fn (array $pair): int => $pair[1], $changes));
            $audit->record($request->user(), 'settings.changed', Setting::query()->where('name', array_key_first($changes))->firstOrFail(), $changes);

            return true;
        });

        Inertia::flash('toast', ['type' => $isChanged ? 'success' : 'info', 'message' => $isChanged ? 'Limits saved. They apply to new files.' : 'Nothing changed.']);

        return back(303);
    }
}
