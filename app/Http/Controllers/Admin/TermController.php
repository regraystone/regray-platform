<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ActionBlocked;
use App\Http\Controllers\Controller;
use App\Models\QuotationTermTemplate;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The terms every new quotation starts with, under Other terms in its letter.
 * Quotations made before a change keep their own.
 */
class TermController extends Controller
{
    private const int MOST = 20;

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('admin/terms', [
            'terms' => self::terms()->map(fn (QuotationTermTemplate $term): array => ['id' => $term->id, 'body' => $term->body]),
            'most' => self::MOST,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $body = $this->body($request);

        return $this->change('Term added. New quotations have it.', function (Collection $terms) use ($request, $body): void {
            if ($terms->count() >= self::MOST) {
                throw new ActionBlocked('A quotation can have up to '.self::MOST.' terms.');
            }

            $term = QuotationTermTemplate::create(['position' => $terms->count() + 1, 'body' => $body]);
            $this->record($request, $term, null, $body);
        });
    }

    public function update(Request $request, int $term): RedirectResponse
    {
        $body = $this->body($request);

        return $this->change('Term saved. New quotations have it.', function (Collection $terms) use ($request, $term, $body): void {
            $row = self::find($terms, $term);

            if ($row->body !== $body) {
                $this->record($request, $row, $row->body, $body);
                $row->update(['body' => $body]);
            }
        });
    }

    public function move(Request $request, int $term): RedirectResponse
    {
        $by = $request->validate(['to' => ['required', 'in:up,down']])['to'] === 'up' ? -1 : 1;

        return $this->change('Term moved.', function (Collection $terms) use ($request, $term, $by): void {
            $row = self::find($terms, $term);
            $from = (int) $terms->search($row);

            if (! $terms->has($from + $by)) {
                return;
            }

            $order = $terms->all();
            [$order[$from], $order[$from + $by]] = [$order[$from + $by], $row];
            self::number(collect($order));
            $this->record($request, $row, 'Term '.($from + 1), 'Term '.($from + $by + 1));
        });
    }

    public function destroy(Request $request, int $term): RedirectResponse
    {
        return $this->change('Term removed. Quotations already sent keep it.', function (Collection $terms) use ($request, $term): void {
            $row = self::find($terms, $term);

            if ($terms->count() === 1) {
                throw new ActionBlocked('Keep at least one term.');
            }

            $this->record($request, $row, $row->body, null);
            $row->delete();
            self::number($terms->reject(fn (QuotationTermTemplate $one): bool => $one->is($row)));
        });
    }

    /** @param  Closure(Collection<int, QuotationTermTemplate>): void  $change */
    private function change(string $done, Closure $change): RedirectResponse
    {
        DB::transaction(function () use ($change): void {
            // One change of the list at a time, also while it has no rows to lock.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['quotation-terms']);
            $change(self::terms());
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => $done]);

        return back(303);
    }

    private function body(Request $request): string
    {
        return trim(str_replace("\r\n", "\n", $request->validate(
            ['body' => ['required', 'string', 'max:2000']],
            ['body.required' => 'Write the term.'],
        )['body']));
    }

    private function record(Request $request, QuotationTermTemplate $term, ?string $old, ?string $new): void
    {
        $this->audit->record($request->user(), 'settings.changed', $term, ['terms' => [$old, $new]]);
    }

    /** @return Collection<int, QuotationTermTemplate> */
    private static function terms(): Collection
    {
        return QuotationTermTemplate::query()->orderBy('position')->orderBy('id')->get()->toBase();
    }

    /** @param  Collection<int, QuotationTermTemplate>  $terms */
    private static function find(Collection $terms, int $id): QuotationTermTemplate
    {
        return $terms->firstWhere('id', $id) ?? throw new ActionBlocked('Someone else removed this term.');
    }

    /** @param  Collection<int, QuotationTermTemplate>  $terms */
    private static function number(Collection $terms): void
    {
        $terms->values()->each(fn (QuotationTermTemplate $term, int $index) => $term->update(['position' => $index + 1]));
    }
}
