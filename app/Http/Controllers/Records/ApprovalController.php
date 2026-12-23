<?php

namespace App\Http\Controllers\Records;

use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Enums\SiteVisitDecision;
use App\Http\Controllers\Controller;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\QuotationPresenter;
use App\Http\Requests\Accounting\PaymentDetails;
use App\Models\File;
use App\Models\Quotation;
use App\Models\QuotationResponse;
use App\Models\SiteVisit;
use App\Models\SiteVisitResponse;
use App\Queries\RecordsWork;
use App\Services\PrivateFiles;
use App\Services\RecordedAnswers;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\QuotationTotals;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where the Records Coordinator records a yes that a client with no account
 * gave outside the app: to a quotation, or to a site visit date. Proof is
 * required. Schedules join these once the Project Coordinator's side is built.
 */
class ApprovalController extends Controller
{
    /** The answers recorded before, as many as the page lists. */
    private const int RECORDED = 8;

    public function __construct(private readonly RecordsWork $work, private readonly RecordedAnswers $answers) {}

    public function index(Request $request): Response
    {
        $waiting = $this->waiting();
        $open = $waiting->first(fn (Quotation|SiteVisit $item): bool => $this->key($item) === $request->query('item')) ?? $waiting->first();

        return Inertia::render('records/approvals', [
            'waiting' => $waiting->map(fn (Quotation|SiteVisit $item): array => $this->card($item)),
            'open' => $open === null ? null : [...$this->card($open), ...$this->detail($open)],
            'recorded' => $this->recorded(),
            'now' => ['date' => LocalTime::now()->format('Y-m-d'), 'time' => LocalTime::now()->format('H:i')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'regex:/^(quotation|visit)-\d+$/'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'proof' => ['required', ...PaymentDetails::file()],
            'checks' => ['required', 'array', 'size:2'],
        ], [
            'item.*' => 'Choose what they approved.',
            'proof.required' => 'Attach the proof.',
            'checks.*' => 'Tick both lines once you have compared the proof.',
        ], ['date' => 'date', 'time' => 'time']);

        [$kind, $id] = explode('-', $data['item']);
        $subject = $kind === 'quotation'
            ? Quotation::query()->with(['inquiry.client', 'approval'])->find($id)
            : SiteVisit::query()->with('inquiry.client')->find($id);

        if ($subject === null) {
            throw ValidationException::withMessages(['item' => 'Choose what they approved.']);
        }

        Gate::authorize('recordAnswer', $subject->inquiry);

        // Stored in UTC, as every time is.
        $at = LocalTime::parse($data['date'], $data['time'])->utc();
        $since = $this->since($subject);

        if ($at->isFuture()) {
            throw ValidationException::withMessages(['date' => 'Choose a time that has passed.']);
        }

        // The form has no seconds.
        if ($since !== null && $at->lt(LocalTime::from($since)->startOfMinute())) {
            throw ValidationException::withMessages(['date' => 'They answered after it was sent to them, on '.LocalTime::shortDay($since).' at '.LocalTime::clock($since).'.']);
        }

        $this->answers->record($subject, $request->user(), $at, $data['proof']);
        Inertia::flash('toast', ['type' => 'success', 'message' => $subject instanceof Quotation
            ? "Recorded. {$subject->inquiry->reference} now waits for the initial payment."
            : 'Recorded. The site visit goes ahead.']);

        return to_route('records.approvals');
    }

    /**
     * The longest waiting first.
     *
     * @return Collection<int, Quotation|SiteVisit>
     */
    private function waiting(): Collection
    {
        return Collection::make($this->work->quotations()->all())->concat($this->work->visits()->all())
            ->sortBy(fn (Quotation|SiteVisit $item): int => $this->since($item)?->getTimestamp() ?? 0)->values();
    }

    /** "quotation-12" or "visit-5", as the form sends it back. */
    private function key(Quotation|SiteVisit $item): string
    {
        return ($item instanceof Quotation ? 'quotation-' : 'visit-').$item->id;
    }

    /** When the client could first answer it. */
    private function since(Quotation|SiteVisit $item): ?CarbonInterface
    {
        return $item instanceof Quotation ? $item->approval?->decided_at : $item->created_at;
    }

    /**
     * One answer in the list of those that wait.
     *
     * @return array<string, string|null>
     */
    private function card(Quotation|SiteVisit $item): array
    {
        $by = $this->by($item);

        return [
            'url' => route('records.approvals', ['item' => $this->key($item)], absolute: false),
            'kind' => match (true) {
                $item instanceof SiteVisit => 'Site visit',
                $item->revision > 1 => 'Revision',
                default => 'Quotation',
            },
            'waiting' => $this->since($item)?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE),
            'heading' => $item->inquiry->reference.($item instanceof Quotation ? " · {$item->name()}" : ''),
            'who' => $item->inquiry->client->full_name.($by === null ? '' : ", by {$by}"),
            'amount' => $item instanceof Quotation ? Money::pesos($item->total) : LocalTime::shortDay($item->starts_at).', '.LocalTime::clock($item->starts_at),
        ];
    }

    /** Who sent the quotation or booked the visit. */
    private function by(Quotation|SiteVisit $item): ?string
    {
        return $item instanceof Quotation ? $item->createdBy?->name : $item->bookedBy?->name;
    }

    /** @return array<string, mixed> */
    private function detail(Quotation|SiteVisit $item): array
    {
        $inquiry = $item->inquiry;
        $client = $inquiry->client->full_name;
        $since = $this->since($item);

        return [
            'key' => $this->key($item),
            'reference' => $inquiry->reference,
            'client' => $client,
            'by' => $this->by($item),
            'since' => $since === null ? null : LocalTime::from($since)->format('Y-m-d'),
            'project' => [
                'title' => $inquiry->title(),
                'count' => $inquiry->projects->count(),
                'photo' => $inquiry->projects->map(fn ($project): ?string => QuotationPresenter::photo($project))->filter()->first(),
                'sales' => $inquiry->assigned(Role::Sales)?->name,
                'status' => InquiryPresenter::status($inquiry),
            ],
            ...$item instanceof Quotation ? $this->quotation($item, $client) : $this->visit($item, $client),
        ];
    }

    /** @return array<string, mixed> */
    private function quotation(Quotation $quotation, string $client): array
    {
        $name = $quotation->name();
        $total = Money::pesos($quotation->total);
        $share = QuotationPresenter::initial($quotation);
        $approval = $quotation->approval;
        $files = fn (iterable $files): array => array_values(collect($files)->map(fn (File $file): array => PrivateFiles::present($file))->all());

        return [
            'title' => "{$quotation->inquiry->reference}, quotation {$name}",
            'sent' => $approval === null ? null : 'approved by the owner '.LocalTime::shortDay($approval->decided_at),
            'total' => ['value' => $total, 'label' => 'Total, VAT included'],
            'rows' => [
                ['Client', $client],
                ['Approves', "Quotation {$name}"],
                ['Initial payment'.($share !== null && str_ends_with($share, '%') ? ", {$share}" : ''), Money::signed(QuotationTotals::initialOf($quotation, Money::centavos($quotation->total)))],
            ],
            'question' => "Record {$client}’s approval of {$name}?",
            'checks' => [
                ['title' => "The proof is for {$name}, with the total of {$total}", 'detail' => 'Same as the quotation '.($approval->decidedBy->name ?? 'the owner').' approved'.($approval === null ? '' : ' on '.LocalTime::shortDay($approval->decided_at))],
                ['title' => "It comes from {$client}", 'detail' => 'A signed copy, or a text or email from them that repeats the decision'],
            ],
            'after' => 'This locks the quotation. Accounting then asks for the initial payment.',
            'history' => "Quotation {$name} approved by {$client}",
            'letter' => $quotation->letters->first() === null ? null : PrivateFiles::link($quotation->letters->first()),
            'files' => $files($quotation->letters),
        ];
    }

    /** @return array<string, mixed> */
    private function visit(SiteVisit $visit, string $client): array
    {
        $hours = $visit->starts_at->diffInMinutes($visit->ends_at) / 60;
        $day = LocalTime::day($visit->starts_at);
        $time = LocalTime::clock($visit->starts_at);

        return [
            'title' => "{$visit->inquiry->reference}, site visit",
            'sent' => 'booked '.LocalTime::shortDay($visit->created_at),
            'total' => ['value' => LocalTime::shortDay($visit->starts_at), 'label' => "{$time}, ".rtrim(rtrim(number_format($hours, 1), '0'), '.').' '.str('hour')->plural((int) ceil($hours))],
            'rows' => [['Client', $client], ['Confirms', 'Site visit'], ['Date', $day]],
            'question' => "Record {$client}’s approval of the site visit?",
            'checks' => [
                ['title' => "The proof is for {$day} at {$time}", 'detail' => 'The date '.($visit->bookedBy->name ?? 'Sales').' booked'],
                ['title' => "It comes from {$client}", 'detail' => 'A text or email from them that confirms the date'],
            ],
            'after' => 'The visit goes ahead. Sales and the draftsman are told.',
            'history' => "Site visit confirmed by {$client}",
            'letter' => null,
            'files' => [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function recorded(): array
    {
        // Only a yes. Sales once noted other answers of such clients.
        $quotations = QuotationResponse::query()->whereNotNull('recorded_by')->where('decision', QuotationResponseDecision::Approved)->with(['proof', 'quotation.inquiry.client'])->latest('responded_at')->limit(self::RECORDED)->get();
        $visits = SiteVisitResponse::query()->whereNotNull('recorded_by')->where('decision', SiteVisitDecision::Confirmed)->with(['proof', 'visit.inquiry.client'])->latest('responded_at')->limit(self::RECORDED)->get();

        return array_values(Collection::make([...$quotations->all(), ...$visits->all()])
            ->sortByDesc(fn (QuotationResponse|SiteVisitResponse $row): int => $row->responded_at->getTimestamp())
            ->take(self::RECORDED)
            ->map(function (QuotationResponse|SiteVisitResponse $row): array {
                $inquiry = $row instanceof QuotationResponse ? $row->quotation->inquiry : $row->visit->inquiry;

                return [
                    'key' => ($row instanceof QuotationResponse ? 'q' : 'v').$row->id,
                    'date' => LocalTime::shortDay($row->responded_at),
                    'what' => ($row instanceof QuotationResponse ? "Quotation {$row->quotation->name()}" : 'Site visit')." for {$inquiry->reference}",
                    'client' => $inquiry->client->full_name,
                    'proof' => $row->proof === null ? null : ['name' => $row->proof->original_name, 'url' => PrivateFiles::link($row->proof)],
                ];
            })
            ->all());
    }
}
