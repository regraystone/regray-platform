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
use App\Models\Inquiry;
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
        $inquiries = $waiting->groupBy(fn (Quotation|SiteVisit $item): int => $item->inquiry_id);
        $picked = $waiting->first(fn (Quotation|SiteVisit $item): bool => $item->inquiry->reference === $request->query('inquiry')) ?? $waiting->first();

        return Inertia::render('records/approvals', [
            'waiting' => array_values($inquiries->map(fn (Collection $items): array => [
                'reference' => $items->first()->inquiry->reference,
                'client' => $items->first()->inquiry->client->full_name,
                'what' => $items->map(fn (Quotation|SiteVisit $item): string => $item instanceof Quotation ? "Quotation {$item->name()}" : 'Site visit')->join(', '),
            ])->all()),
            'inquiry' => $picked === null ? null : $this->inquiry($picked->inquiry),
            'options' => $picked === null ? [] : array_values($inquiries[$picked->inquiry_id]->map(fn (Quotation|SiteVisit $item): array => $this->option($item))->all()),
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

    /** @return Collection<int, Quotation|SiteVisit> */
    private function waiting(): Collection
    {
        return Collection::make($this->work->quotations()->all())->concat($this->work->visits()->all())->sortBy(fn (Quotation|SiteVisit $item): int => $item->inquiry_id)->values();
    }

    /** When the client could first answer it. */
    private function since(Quotation|SiteVisit $item): ?CarbonInterface
    {
        return $item instanceof Quotation ? $item->approval?->decided_at : $item->created_at;
    }

    /** @return array<string, mixed> */
    private function inquiry(Inquiry $inquiry): array
    {
        $sales = $inquiry->assigned(Role::Sales);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'photo' => $inquiry->projects->map(fn ($project): ?string => QuotationPresenter::photo($project))->filter()->first(),
            'sales' => $sales?->name,
        ];
    }

    /** @return array<string, mixed> */
    private function option(Quotation|SiteVisit $item): array
    {
        $client = $item->inquiry->client->full_name;
        $since = $this->since($item);

        if ($item instanceof Quotation) {
            $initial = QuotationTotals::initialOf($item, Money::centavos($item->total));

            return [
                'key' => "quotation-{$item->id}",
                'label' => "Quotation {$item->name()}, ".Money::pesos($item->total),
                'title' => "Quotation {$item->name()}",
                'summary' => [
                    ['label' => 'Client', 'value' => $client],
                    ['label' => 'Approves', 'value' => "Quotation {$item->name()}"],
                    ['label' => 'Total', 'value' => Money::pesos($item->total), 'strong' => true],
                    ['label' => 'Initial payment'.(($share = QuotationPresenter::initial($item)) !== null && str_ends_with($share, '%') ? ", {$share}" : ''), 'value' => Money::signed($initial)],
                ],
                'checks' => [
                    ['title' => "The proof is for {$item->name()}, with the total of ".Money::pesos($item->total), 'detail' => 'Same as the quotation '.($item->approval?->decidedBy->name ?? 'the owner').' approved'.($item->approval === null ? '' : ' on '.LocalTime::shortDay($item->approval->decided_at))],
                    ['title' => "It comes from {$client}", 'detail' => 'A signed copy, or a text or email from them that repeats the decision'],
                ],
                'after' => 'This locks the quotation. Accounting then asks for the initial payment.',
                'history' => "Quotation {$item->name()} approved by {$client}",
                'files' => array_values(collect([...$item->letters->all(), ...$item->drawings->all()])->map(fn (File $file): array => PrivateFiles::present($file))->all()),
                'since' => $since === null ? null : LocalTime::from($since)->format('Y-m-d'),
            ];
        }

        $hours = $item->starts_at->diffInMinutes($item->ends_at) / 60;

        return [
            'key' => "visit-{$item->id}",
            'label' => 'Site visit on '.LocalTime::shortDay($item->starts_at).', '.LocalTime::clock($item->starts_at),
            'title' => 'Site visit',
            'summary' => [
                ['label' => 'Client', 'value' => $client],
                ['label' => 'Confirms', 'value' => 'Site visit'],
                ['label' => 'Date', 'value' => LocalTime::day($item->starts_at), 'strong' => true],
                ['label' => 'Time', 'value' => LocalTime::clock($item->starts_at).', '.rtrim(rtrim(number_format($hours, 1), '0'), '.').' '.str('hour')->plural((int) ceil($hours))],
            ],
            'checks' => [
                ['title' => 'The proof is for '.LocalTime::day($item->starts_at).' at '.LocalTime::clock($item->starts_at), 'detail' => 'The date '.($item->bookedBy->name ?? 'Sales').' booked'],
                ['title' => "It comes from {$client}", 'detail' => 'A text or email from them that confirms the date'],
            ],
            'after' => 'The visit goes ahead. Sales and the draftsman are told.',
            'history' => "Site visit confirmed by {$client}",
            'files' => [],
            'since' => LocalTime::from($item->created_at)->format('Y-m-d'),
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
