<?php

namespace App\Http\Controllers\Draftsman;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\DraftsmanPresenter;
use App\Http\Presenters\InquiryPresenter;
use App\Http\Presenters\OwnerInquiryPresenter;
use App\Http\Presenters\SalesInquiryPresenter;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Queries\DraftsmanWork;
use App\Queries\InquiryHistory;
use App\Queries\SalesWork;
use App\Support\LocalTime;
use App\Support\Paging;
use App\Support\SalesStep;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The inquiries a draftsman is assigned to. They only read them: they answer
 * questions in the group chat and go to the site visit with Sales.
 */
class InquiryController extends Controller
{
    public function index(Request $request, DraftsmanWork $work): Response
    {
        $user = $request->user();
        $search = trim($request->string('q')->toString());
        $questions = $work->questions($user);
        $open = $work->openInquiries($user);
        $sales = Inquiry::query()->whereIn('id', $open->clone()->reorder()->select('inquiries.id'))->with('staff.user')->get()
            ->map(fn (Inquiry $inquiry): ?string => $inquiry->assigned(Role::Sales)?->name)->filter()->unique()->sort()->values()->all();
        $coming = $work->comingVisits($user)->with(DraftsmanPresenter::VISIT)->get();
        $next = $coming->first(fn (SiteVisit $visit): bool => $visit->ends_at->isFuture());

        $rows = Paging::of($open
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->with(DraftsmanPresenter::LOAD));

        return Inertia::render('draftsman/inquiries', [
            'filters' => ['q' => $search],
            'stats' => [
                'assigned' => $open->count(),
                'sales' => $sales,
                'visits' => $coming->count(),
                'next_visit' => $next === null ? null : LocalTime::shortDay($next->starts_at).' at '.LocalTime::clock($next->starts_at),
                'questions' => array_sum($questions),
            ],
            'paging' => Paging::present($rows),
            'inquiries' => $rows->getCollection()->map(fn (Inquiry $inquiry): array => DraftsmanPresenter::row($inquiry, $user, $questions[$inquiry->id] ?? 0)),
            'next_visit' => $next === null ? null : DraftsmanPresenter::visit($next, $user),
        ]);
    }

    public function show(Request $request, Inquiry $inquiry, InquiryHistory $history): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load([...InquiryPresenter::DETAIL, ...SalesWork::STEP, ...SalesInquiryPresenter::MORE, ...DraftsmanPresenter::LOAD]);
        $user = $request->user();
        $visit = DraftsmanPresenter::comingVisit($inquiry);
        $progress = OwnerInquiryPresenter::progress($inquiry, forOwner: false);
        $step = SalesStep::of($inquiry);

        // A step that is Sales' own reads as theirs, not as the draftsman's.
        if ($step->isMine && rtrim($progress['next']['title'], '.') === $step->text) {
            $progress['next']['title'] = 'Sales to '.lcfirst($progress['next']['title']);
        }

        return Inertia::render('draftsman/inquiry', [
            'tab' => SalesInquiryPresenter::tab($request->query('tab')),
            'inquiry' => [...InquiryPresenter::detail($inquiry), 'group_chat_id' => $inquiry->chatIdFor($user)],
            'progress' => $progress,
            'history' => $history->of($inquiry),
            'histories' => InquiryHistory::KINDS,
            'draftsman' => [
                'chat_url' => DraftsmanPresenter::chatUrl($inquiry, $user),
                'next' => DraftsmanPresenter::nextStep($inquiry, 0),
                'where' => DraftsmanPresenter::where($inquiry),
                'sales' => $inquiry->assigned(Role::Sales)?->name,
                'visit' => $visit === null ? null : DraftsmanPresenter::visit($visit->load(DraftsmanPresenter::VISIT), $user),
            ],
        ]);
    }
}
