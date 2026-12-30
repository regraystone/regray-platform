<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Admin\Catalog\ProductController;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\AdminWork;
use App\Queries\FailedTasks;
use App\Queries\SignIns;
use App\Services\ClientLinks;
use App\Services\SystemHealth;
use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The Administrator’s first page: what needs them now. */
class HomeController extends Controller
{
    /** The parts of the system it always shows. Any other part shows when it does not work. */
    private const array PARTS = ['database', 'payments', 'email'];

    public function index(Request $request, AdminWork $work, ClientLinks $links, SystemHealth $health): Response
    {
        $approvals = $work->waiting($request->user())->sortBy('since')->values();
        $oldest = $approvals->first();

        return Inertia::render('admin/home', [
            'greeting' => LocalTime::greeting(),
            'today' => LocalTime::now()->format('l, F j, Y'),
            'figures' => [
                'approvals' => $approvals->count(),
                'oldest' => $oldest === null ? null : self::waited($oldest['since']),
                'inquiries' => Inquiry::query()->whereIn('status', InquiryStatus::open())->count(),
                'accounts' => User::query()->active()->whereHas('roles', fn (Builder $role) => $role->where('name', '!=', 'client'))->count(),
                // Null when the server does not keep who is signed in.
                'signed_in' => SignIns::isKept() ? SignIns::open()->count() : null,
            ],
            'waiting' => $this->waiting($approvals, $links),
            'longest' => $approvals->take(3)->map(fn (array $row): array => self::longest($row)),
            'health' => [
                'parts' => array_values(array_filter($health->parts(), fn (array $part): bool => in_array($part['key'], self::PARTS, true) || $part['state'] === 'down')),
                'backup' => $health->backup(),
            ],
            'closed' => Holiday::query()->where('holiday_date', '>=', LocalTime::now()->format('Y-m-d'))->orderBy('holiday_date')->limit(3)->get()
                ->map(fn (Holiday $day): array => ['id' => $day->id, 'name' => $day->name, 'date' => $day->holiday_date->format('D, M j, Y')]),
        ]);
    }

    /**
     * Only what there is to do.
     *
     * @param  Collection<int, covariant array<string, mixed>>  $approvals
     * @return list<array{key: string, title: string, body: string, action: string, url: string}>
     */
    private function waiting(Collection $approvals, ClientLinks $links): array
    {
        $rows = [];

        if ($approvals->isNotEmpty()) {
            $rows[] = [
                'key' => 'approvals',
                'title' => self::count($approvals->count(), 'approval').($approvals->count() === 1 ? ' is waiting' : ' are waiting'),
                'body' => self::each($approvals->countBy('type'), ['quotation' => 'quotation', 'refund' => 'refund', 'order' => 'order check', 'answer' => 'client’s answer']),
                'action' => 'Open approvals',
                'url' => route('admin.approvals', absolute: false),
            ];
        }

        $names = $links->waiting()->map(fn (array $match): string => $match['account']->full_name)->unique()->values();

        if ($names->isNotEmpty()) {
            $shown = $names->count() > 3 ? [...$names->take(2), ($names->count() - 2).' more'] : $names->all();
            $rows[] = [
                'key' => 'clients',
                'title' => self::count($names->count(), 'new account').($names->count() === 1 ? ' matches' : ' match').' a client on file',
                'body' => Arr::join($shown, ', ', ' and ').'.',
                'action' => 'Open client list',
                'url' => route('admin.clients', ['tab' => 'link'], absolute: false),
            ];
        }

        if (($failed = FailedTasks::count()) > 0) {
            $rows[] = [
                'key' => 'failed',
                'title' => self::count($failed, 'task').' failed',
                'body' => self::each(app(FailedTasks::class)->all()->countBy('type'), ['email' => 'email', 'payment' => 'payment message', 'notice' => 'notification', 'other' => 'other task']),
                'action' => 'Open failed tasks',
                'url' => route('admin.failed', absolute: false),
            ];
        }

        $unpriced = ProductController::catalog()
            ->whereDoesntHave('variants.prices', fn (Builder $price) => $price->where('effective_from', '<=', LocalTime::now()->format('Y-m-d')))
            ->count();

        if ($unpriced > 0) {
            $rows[] = [
                'key' => 'prices',
                'title' => self::count($unpriced, 'item').($unpriced === 1 ? ' has' : ' have').' no price',
                'body' => 'Edit an item to set its price.',
                'action' => 'Open inventory',
                'url' => route('admin.catalog.products', absolute: false),
            ];
        }

        return $rows;
    }

    /**
     * @param  array{key: string, type: string, since: CarbonInterface|null, item: Quotation|Refund|Inquiry|SiteVisit|Schedule}  $row
     * @return array{key: string, title: string, body: string, url: string}
     */
    private static function longest(array $row): array
    {
        $item = $row['item'];
        $inquiry = match (true) {
            $item instanceof Inquiry => $item,
            $item instanceof Refund => $item->quotation->inquiry,
            default => $item->inquiry,
        };
        $what = match (true) {
            $item instanceof Inquiry => 'order check',
            $item instanceof Refund => 'refund',
            $item instanceof Quotation => "quotation R{$item->revision}",
            $item instanceof Schedule => 'schedule',
            default => 'site visit',
        };

        return [
            'key' => $row['key'],
            'title' => "{$inquiry->reference}, {$what}",
            'body' => $inquiry->client->full_name.($row['type'] === 'answer' ? '’s answer, to record with proof. ' : '. ').Str::ucfirst((string) self::waited($row['since'])).'.',
            'url' => route('admin.approvals', ['item' => $row['key']], absolute: false),
        ];
    }

    /** "2 weeks" */
    private static function waited(?CarbonInterface $since): ?string
    {
        return $since?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE);
    }

    private static function count(int $count, string $what): string
    {
        return $count.' '.Str::plural($what, $count);
    }

    /**
     * "3 quotations, 1 refund and 3 order checks."
     *
     * @param  Collection<string, int>  $counts
     * @param  array<string, string>  $names
     */
    private static function each(Collection $counts, array $names): string
    {
        $parts = array_map(fn (string $type): string => self::count($counts[$type], $names[$type]), array_values(array_filter(array_keys($names), $counts->has(...))));

        return Arr::join($parts, ', ', ' and ').'.';
    }
}
