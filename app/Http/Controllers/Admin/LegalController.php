<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LegalDocumentType;
use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use App\Services\AuditLogger;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Terms, the Privacy Policy and the Return & Refund Policy. A published
 * version is never changed: new wording is a draft until it is published as a
 * new version with its own date, and clients agree to new Terms when they
 * next sign in.
 */
class LegalController extends Controller
{
    public function index(Request $request): Response
    {
        $type = LegalDocumentType::tryFrom($request->string('type')->toString()) ?? LegalDocumentType::Terms;
        $versions = LegalDocument::query()->where('type', $type)->orderByDesc('version')->get();
        $draft = $versions->first(fn (LegalDocument $document): bool => $document->published_at === null);
        $current = LegalDocument::current($type);

        return Inertia::render('admin/legal', [
            'type' => $type->value,
            'pages' => array_map(function (LegalDocumentType $one): array {
                $current = LegalDocument::current($one);

                return [
                    'type' => $one->value,
                    'title' => $one->title(),
                    'version' => $current?->version,
                    'published' => $current?->published_at === null ? null : LocalTime::shortDay($current->published_at),
                    'draft' => LegalDocument::query()->where('type', $one)->whereNull('published_at')->exists(),
                ];
            }, LegalDocumentType::cases()),
            'editing' => [
                'is_draft' => $draft !== null,
                'body' => ($draft ?? $current)->body ?? '',
                'changes' => $draft->changes ?? '',
            ],
            'history' => $versions->whereNotNull('published_at')->map(fn (LegalDocument $document): array => [
                'version' => $document->version,
                'published' => LocalTime::shortDay($document->published_at),
                'changes' => $document->changes,
                'current' => $document->is($current),
            ])->values(),
        ]);
    }

    /** Keeps the new wording as a draft. Nothing changes on the website yet. */
    public function draft(Request $request, string $type): RedirectResponse
    {
        $type = $this->type($type);
        $data = $this->wording($request);

        DB::transaction(fn () => $this->draftOf($type, $data['body'], $data['changes']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved. The website still shows the published version.']);

        return back(303);
    }

    public function publish(Request $request, string $type, AuditLogger $audit): RedirectResponse
    {
        $type = $this->type($type);
        $data = $this->wording($request, [
            'reviewed' => ['required', 'array', 'size:2'],
        ], ['reviewed.*' => 'Tick both lines once the lawyer and the Data Protection Officer have reviewed the wording.']);

        $published = DB::transaction(function () use ($request, $type, $data, $audit): LegalDocument {
            $document = $this->draftOf($type, $data['body'], $data['changes']);
            $document->update(['published_at' => now()]);
            $audit->record($request->user(), 'legal.published', $document, ['version' => [null, "{$type->title()}, version {$document->version}"]], $data['changes']);

            return $document;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $type === LegalDocumentType::Terms
            ? "Version {$published->version} is published. Clients agree to it the next time they sign in."
            : "Version {$published->version} is published."]);

        return back(303);
    }

    private function draftOf(LegalDocumentType $type, string $body, string $changes): LegalDocument
    {
        $draft = LegalDocument::query()->where('type', $type)->whereNull('published_at')->lockForUpdate()->first();

        if ($draft !== null) {
            $draft->update(['body' => $body, 'changes' => $changes]);

            return $draft;
        }

        return LegalDocument::create([
            'type' => $type,
            'version' => ((int) LegalDocument::query()->where('type', $type)->lockForUpdate()->pluck('version')->max()) + 1,
            'body' => $body,
            'changes' => $changes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $more
     * @param  array<string, string>  $messages
     * @return array{body: string, changes: string}
     */
    private function wording(Request $request, array $more = [], array $messages = []): array
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:100000'],
            'changes' => ['required', 'string', 'max:2000'],
            ...$more,
        ], [
            'body.required' => 'Write the wording of the page.',
            'changes.required' => 'Say what changed. Readers see it above the page.',
            ...$messages,
        ]);

        return ['body' => str_replace("\r\n", "\n", $data['body']), 'changes' => trim($data['changes'])];
    }

    private function type(string $type): LegalDocumentType
    {
        return LegalDocumentType::tryFrom($type) ?? abort(404);
    }
}
