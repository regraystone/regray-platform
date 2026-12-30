<?php

namespace App\Http\Controllers\Admin\Loyalty;

use App\Enums\LoyaltyEntryType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LoyaltyPresenter;
use App\Models\LoyaltyEntry;
use App\Queries\AuditTrail;
use App\Support\LocalTime;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every change to a client’s points. */
class HistoryController extends Controller
{
    /** The days before today that each choice of "When" shows. */
    private const array WHEN = ['today' => 0, 'week' => 6, 'month' => 29];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $type = LoyaltyEntryType::tryFrom($request->string('change')->toString());
        $when = $request->string('when')->toString();
        $when = isset(self::WHEN[$when]) || $when === 'dates' ? $when : null;
        ['from' => $from, 'to' => $to] = $when === 'dates' ? AuditTrail::filters($request) : ['from' => null, 'to' => null];
        $start = isset(self::WHEN[$when]) ? LocalTime::now()->startOfDay()->subDays(self::WHEN[$when]) : ($from === null ? null : LocalTime::parse($from));

        $rows = Paging::of(LoyaltyEntry::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->whereHas('client', fn (Builder $client) => $client->search($search))
                ->orWhereHas('inquiry', fn (Builder $inquiry) => $inquiry->where('reference', 'ilike', '%'.addcslashes($search, '%_\\').'%'))))
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->when($start !== null, fn (Builder $query) => $query->where('created_at', '>=', $start->utc()))
            ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<', LocalTime::parse((string) $to)->addDay()->utc()))
            ->select('loyalty_entries.*')
            ->selectRaw('(select sum(e.points) from loyalty_entries e where e.client_id = loyalty_entries.client_id and e.id <= loyalty_entries.id) as points_after')
            ->selectRaw('(select count(*) from loyalty_entries e where e.client_id = loyalty_entries.client_id) as client_entries')
            ->with(['client', 'inquiry'])
            ->latest('id'));

        return Inertia::render('admin/loyalty/history', [
            'filters' => ['q' => $search, 'change' => $type?->value, 'when' => $when, 'from' => $from, 'to' => $to],
            'changes' => array_map(fn (LoyaltyEntryType $type): array => ['value' => $type->value, 'label' => $type->label()], LoyaltyEntryType::cases()),
            'paging' => Paging::present($rows),
            'entries' => $rows->getCollection()->map(fn (LoyaltyEntry $entry): array => [
                ...LoyaltyPresenter::entry($entry),
                'client' => $entry->client->full_name,
                'client_id' => $entry->client_id,
                'after' => (int) $entry->getAttribute('points_after'),
                'can_remove' => $entry->type === LoyaltyEntryType::Opening && (int) $entry->getAttribute('client_entries') === 1,
            ]),
        ]);
    }
}
