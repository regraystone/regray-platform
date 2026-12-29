<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\QuotationTermTemplate;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The quotation letter's other terms, with the bank details, and the file
 * limits. A change applies to new quotations and uploads only, and every
 * change is kept in the audit log.
 */
class SettingsController extends Controller
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('admin/settings', [
            'terms' => QuotationTermTemplate::query()->orderBy('position')->pluck('body'),
            'files' => [
                'per_project' => $settings->int('files.per_project'),
                'largest_mb' => $settings->int('files.largest_mb'),
                'message_mb' => $settings->int('files.message_mb'),
            ],
        ]);
    }

    public function update(Request $request, Settings $settings, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'terms' => ['required', 'array', 'min:1', 'max:20'],
            'terms.*' => ['required', 'string', 'max:2000'],
            'files.per_project' => ['required', 'integer', 'min:1', 'max:50'],
            'files.largest_mb' => ['required', 'integer', 'min:1', 'max:50'],
            'files.message_mb' => ['required', 'integer', 'min:1', 'max:200', 'gte:files.largest_mb'],
        ], [
            'terms.min' => 'Keep at least one term.',
            'terms.*.required' => 'Write the term, or remove it.',
            'files.message_mb.gte' => 'One message must hold at least one file of the largest size.',
        ], [
            'files.per_project' => 'files for each project',
            'files.largest_mb' => 'largest file',
            'files.message_mb' => 'most in one message',
        ]);

        $terms = array_values(array_map(fn (string $term): string => trim(str_replace("\r\n", "\n", $term)), $data['terms']));
        $files = [
            'files.per_project' => (int) $data['files']['per_project'],
            'files.largest_mb' => (int) $data['files']['largest_mb'],
            'files.message_mb' => (int) $data['files']['message_mb'],
        ];

        $changed = DB::transaction(function () use ($request, $settings, $audit, $terms, $files): bool {
            $before = QuotationTermTemplate::query()->orderBy('position')->pluck('body')->all();
            $limits = array_filter($files, fn (int $value, string $name): bool => $settings->int($name) !== $value, ARRAY_FILTER_USE_BOTH);

            if ($before !== $terms) {
                QuotationTermTemplate::query()->delete();

                foreach ($terms as $index => $body) {
                    QuotationTermTemplate::create(['position' => $index + 1, 'body' => $body]);
                }

                $audit->record($request->user(), 'settings.changed', QuotationTermTemplate::query()->orderBy('position')->firstOrFail(), [
                    'terms' => [implode("\n\n", $before), implode("\n\n", $terms)],
                ]);
            }

            if ($limits !== []) {
                $values = [];

                foreach ($limits as $name => $value) {
                    $values[$name] = [$settings->int($name), $value];
                }

                $settings->save($limits);
                $audit->record($request->user(), 'settings.changed', Setting::query()->where('name', array_key_first($limits))->firstOrFail(), $values);
            }

            return $before !== $terms || $limits !== [];
        });

        Inertia::flash('toast', ['type' => $changed ? 'success' : 'info', 'message' => $changed ? 'Settings saved. They apply to new quotations and uploads.' : 'Nothing changed.']);

        return back(303);
    }
}
