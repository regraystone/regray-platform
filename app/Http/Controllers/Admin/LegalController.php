<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LegalDocumentType;
use App\Exceptions\ActionBlocked;
use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Services\AuditLogger;
use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
        $documents = LegalDocument::query()->orderByDesc('version')->get(['id', 'type', 'version', 'published_at', 'updated_at'])->groupBy(fn (LegalDocument $document): string => $document->type->value);
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        return Inertia::render('admin/legal', [
            'pages' => array_map(function (LegalDocumentType $type) use ($documents, $terms): array {
                $all = $documents->get($type->value, collect());
                $draft = $all->first(fn (LegalDocument $document): bool => $document->published_at === null);
                $published = $all->whereNotNull('published_at')->values();
                $current = $published->first();

                return [
                    'type' => $type->value,
                    'title' => $type->title(),
                    'current' => $current === null ? null : "Version {$current->version}, ".self::day($current->published_at),
                    'draft' => $draft === null ? null : "Version {$draft->version}, saved ".self::day($draft->updated_at),
                    // The number new wording gets.
                    'next' => $draft->version ?? ((int) $all->max('version')) + 1,
                    'agreed' => $type === LegalDocumentType::Terms && $terms !== null
                        ? TermsAcceptance::query()->where('legal_document_id', $terms->id)->whereHas('user', fn (Builder $user) => $user->whereDoesntHave('roles', fn (Builder $role) => $role->where('name', '!=', 'client')))->distinct()->count('user_id')
                        : null,
                    'versions' => $published->map(fn (LegalDocument $document): array => ['version' => $document->version, 'published' => self::day($document->published_at)]),
                ];
            }, LegalDocumentType::cases()),
            // Asked for when its window opens: the wording is long.
            'wording' => Inertia::optional(fn (): array => $this->wordingOf($request)),
        ]);
    }

    /** @return array{body: string, changes: string, seen: string} One published version, or what editing starts from. */
    private function wordingOf(Request $request): array
    {
        $type = $this->type($request->string('type')->toString());
        $version = $request->integer('version');
        $document = $version > 0
            ? LegalDocument::query()->where('type', $type)->where('version', $version)->whereNotNull('published_at')->firstOrFail()
            : self::latest($type);

        return [
            'body' => $document->body ?? '',
            // What changed in the published version is not what changes next.
            'changes' => $version > 0 || $document?->published_at === null ? (string) $document?->changes : '',
            'seen' => self::mark($document),
        ];
    }

    /** What editing starts from: the draft, or the version in force. */
    private static function latest(LegalDocumentType $type): ?LegalDocument
    {
        return LegalDocument::query()->where('type', $type)->whereNull('published_at')->first() ?? LegalDocument::current($type);
    }

    /** Another one means that someone saved or published since. */
    private static function mark(?LegalDocument $document): string
    {
        return sha1((string) $document?->toJson());
    }

    private static function day(?CarbonInterface $time): string
    {
        return $time === null ? '' : LocalTime::from($time)->format('M j, Y');
    }

    /** Keeps the new wording as a draft. Nothing changes on the website yet. */
    public function draft(Request $request, string $type, AuditLogger $audit): RedirectResponse
    {
        $type = $this->type($type);
        $data = $this->wording($request);

        DB::transaction(function () use ($request, $type, $data, $audit): void {
            $draft = $this->draftOf($type, $data);
            $audit->record($request->user(), 'legal.drafted', $draft, ['version' => [null, "{$type->title()}, version {$draft->version}"]], $data['changes']);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved. The website still shows the published version.']);

        return back(303);
    }

    public function publish(Request $request, string $type, AuditLogger $audit): RedirectResponse
    {
        $type = $this->type($type);
        $data = $this->wording($request, [
            'reviewed' => ['required', 'array', 'size:2'],
            'reviewed.*' => ['distinct', Rule::in(['lawyer', 'dpo'])],
        ], ['reviewed' => 'Tick both lines once the lawyer and the Data Protection Officer have reviewed the wording.', 'reviewed.*' => 'Tick both lines once the lawyer and the Data Protection Officer have reviewed the wording.']);

        $published = DB::transaction(function () use ($request, $type, $data, $audit): LegalDocument {
            $document = $this->draftOf($type, $data);

            // A second press or another tab would make clients agree again to the same words.
            if (LegalDocument::current($type)?->body === $document->body) {
                throw new ActionBlocked('This wording is already published.');
            }

            $document->update(['published_at' => now()]);
            $audit->record($request->user(), 'legal.published', $document, ['version' => [null, "{$type->title()}, version {$document->version}"]], $data['changes']);

            return $document;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $type === LegalDocumentType::Terms
            ? "Version {$published->version} is published. Clients agree to it the next time they sign in."
            : "Version {$published->version} is published."]);

        return back(303);
    }

    /** @param  array{body: string, changes: string, seen: string}  $data */
    private function draftOf(LegalDocumentType $type, array $data): LegalDocument
    {
        // The lock comes first, so what is read after it is what the other one saved.
        $last = (int) LegalDocument::query()->where('type', $type)->lockForUpdate()->pluck('version')->max();
        $latest = self::latest($type);

        if ($data['seen'] !== self::mark($latest)) {
            throw new ActionBlocked('Someone else changed this page after you opened it. Copy your wording, then open the page again to see theirs.');
        }

        if ($latest !== null && $latest->published_at === null) {
            $latest->update(['body' => $data['body'], 'changes' => $data['changes']]);

            return $latest;
        }

        return LegalDocument::create([
            'type' => $type,
            'version' => $last + 1,
            'body' => $data['body'],
            'changes' => $data['changes'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $more
     * @param  array<string, string>  $messages
     * @return array{body: string, changes: string, seen: string}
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

        return ['body' => str_replace("\r\n", "\n", $data['body']), 'changes' => trim($data['changes']), 'seen' => $request->string('seen')->toString()];
    }

    private function type(string $type): LegalDocumentType
    {
        return LegalDocumentType::tryFrom($type) ?? abort(404);
    }
}
