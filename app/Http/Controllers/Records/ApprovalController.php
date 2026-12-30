<?php

namespace App\Http\Controllers\Records;

use App\Enums\Permission;
use App\Enums\ScheduleDecision;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ClientAnswerPresenter;
use App\Http\Requests\Accounting\PaymentDetails;
use App\Models\Quotation;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Queries\RecordsWork;
use App\Services\RecordedAnswers;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where the Records Coordinator records a yes that a client gave outside the
 * app: a client with no account, to a quotation or a site visit date, and any
 * client to their schedule, who may also ask for another date. Proof is required.
 */
class ApprovalController extends Controller
{
    public function __construct(private readonly RecordsWork $work, private readonly RecordedAnswers $answers) {}

    public function index(Request $request): Response
    {
        $waiting = $this->work->answers();
        $open = $waiting->first(fn (Quotation|SiteVisit|Schedule $item): bool => ClientAnswerPresenter::key($item) === $request->query('item')) ?? $waiting->first();

        return Inertia::render('records/approvals', [
            'waiting' => $waiting->map(fn (Quotation|SiteVisit|Schedule $item): array => ClientAnswerPresenter::card($item)),
            'open' => $open === null ? null : [...ClientAnswerPresenter::card($open), ...ClientAnswerPresenter::detail($open)],
            'recorded' => ClientAnswerPresenter::recorded(),
            'now' => ['date' => LocalTime::now()->format('Y-m-d'), 'time' => LocalTime::now()->format('H:i')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'regex:/^(quotation|visit|schedule)-\d+$/'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'proof' => ['required', ...PaymentDetails::file()],
            'checks' => ['required', 'array', 'size:2'],
            'decision' => ['nullable', Rule::enum(ScheduleDecision::class)],
            'reason' => ['nullable', 'required_if:decision,'.ScheduleDecision::AnotherDate->value, 'string', 'max:500'],
        ], [
            'item.*' => 'Choose what they approved.',
            'proof.required' => 'Attach the proof.',
            'checks.*' => 'Tick both lines once you have compared the proof.',
            'reason.required_if' => 'Write down which dates suit them better.',
        ], ['date' => 'date', 'time' => 'time']);

        [$kind, $id] = explode('-', $data['item']);
        $subject = match ($kind) {
            'quotation' => Quotation::query()->with(['inquiry.client', 'approval'])->find($id),
            'schedule' => Schedule::query()->with('inquiry.client')->find($id),
            default => SiteVisit::query()->with('inquiry.client')->find($id),
        };

        if ($subject === null) {
            throw ValidationException::withMessages(['item' => 'Choose what they approved.']);
        }

        // Any client may answer their schedule by phone. The others only when they have no account.
        Gate::authorize(...($subject instanceof Schedule ? [Permission::ApprovalsRecord->value] : ['recordAnswer', $subject->inquiry]));

        // Stored in UTC, as every time is.
        $at = LocalTime::parse($data['date'], $data['time'])->utc();
        $since = RecordsWork::since($subject);

        if ($at->isFuture()) {
            throw ValidationException::withMessages(['date' => 'Choose a time that has passed.']);
        }

        // The form has no seconds.
        if ($since !== null && $at->lt(LocalTime::from($since)->startOfMinute())) {
            throw ValidationException::withMessages(['date' => 'They answered after it was sent to them, on '.LocalTime::shortDay($since).' at '.LocalTime::clock($since).'.']);
        }

        // Only dates can be answered with other ones.
        $another = $subject instanceof Schedule && ($data['decision'] ?? null) === ScheduleDecision::AnotherDate->value ? $data['reason'] : null;
        $this->answers->record($subject, $request->user(), $at, $data['proof'], $another);
        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            $subject instanceof Quotation => "Recorded. {$subject->inquiry->reference} now waits for the initial payment.",
            $another !== null => 'Recorded. The Project Coordinator sends new dates.',
            $subject instanceof Schedule => 'Recorded. Work can start on the approved dates.',
            default => 'Recorded. The site visit goes ahead.',
        }]);

        return to_route($request->user()->isAdministrator() ? 'admin.approvals' : 'records.approvals');
    }
}
