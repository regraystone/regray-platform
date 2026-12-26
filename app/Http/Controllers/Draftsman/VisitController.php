<?php

namespace App\Http\Controllers\Draftsman;

use App\Http\Controllers\Controller;
use App\Http\Presenters\DraftsmanPresenter;
use App\Models\SiteVisit;
use App\Queries\DraftsmanWork;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The site visits a draftsman goes to with Sales. Only Sales books or changes them. */
class VisitController extends Controller
{
    private const int PAST = 12;

    public function __invoke(Request $request, DraftsmanWork $work): Response
    {
        $user = $request->user();
        $present = fn (SiteVisit $visit): array => DraftsmanPresenter::visit($visit, $user);

        $coming = $work->comingVisits($user)->with(DraftsmanPresenter::VISIT)->get();
        $past = $work->siteVisits($user)
            ->where(fn (Builder $query) => $query->whereNotNull('cancelled_at')->orWhereNotNull('visited_at')->orWhere('ends_at', '<=', now()))
            ->with(DraftsmanPresenter::VISIT)
            ->reorder()->latest('starts_at')
            ->limit(self::PAST)
            ->get();

        return Inertia::render('draftsman/visits', [
            'coming' => array_values($coming->map($present)->all()),
            'past' => array_values($past->map($present)->all()),
        ]);
    }
}
