<?php

namespace App\Queries;

use App\Http\Presenters\ClientAnswerPresenter;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\ClientLinks;
use App\Support\PaymentLedger;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What waits for the Administrator. They can give every approval, so their
 * list joins the owner's decisions, the order checks and the answers a client
 * with no account gave outside the app.
 */
class AdminWork
{
    public function __construct(
        private readonly ApprovalWork $approvals,
        private readonly RecordsWork $records,
        private readonly UnreadChats $unread,
        private readonly ClientLinks $links,
    ) {}

    public function approvals(User $user): int
    {
        return $this->approvals->count($user)
            + $this->records->toCheck()->count()
            + $this->records->quotations()->count()
            + $this->records->visits()->count()
            + $this->records->schedules()->count();
    }

    /**
     * The same approvals one by one: the owner's decisions, then the order
     * checks, then the answers to record, each the longest waiting first.
     *
     * @return Collection<int, array{key: string, type: string, since: CarbonInterface|null, item: Quotation|Refund|Inquiry|SiteVisit|Schedule}>
     */
    public function waiting(User $user): Collection
    {
        return collect([
            ...collect([
                ...$this->approvals->waiting($user)->with(['inquiry.client', 'createdBy'])->get()
                    ->map(fn (Quotation $item): array => self::row('quotation', "quotation-{$item->id}", $item->submitted_at, $item)),
                ...$this->approvals->refunds($user)->with(['quotation.inquiry.client', 'requestedBy'])->get()
                    ->map(fn (Refund $item): array => self::row('refund', "refund-{$item->id}", $item->created_at, $item)),
            ])->sortBy('since'),
            ...$this->records->toCheck()->with([...PaymentLedger::LOAD, 'client', 'statusHistory'])
                ->select('inquiries.*')->selectRaw(RecordsWork::PAID_AT.' as paid_at')->withCasts(['paid_at' => 'datetime'])->get()
                ->map(fn (Inquiry $item): array => self::row('order', "order-{$item->id}", $item->getAttribute('paid_at'), $item)),
            ...$this->records->answers()
                ->map(fn (Quotation|SiteVisit|Schedule $item): array => self::row('answer', 'answer-'.ClientAnswerPresenter::key($item), RecordsWork::since($item), $item)),
        ]);
    }

    /** @return array{approvals: int, links: int, inbox: int, failed: int} */
    public function counts(User $user): array
    {
        return [
            'approvals' => $this->approvals($user),
            'links' => $this->links->waiting()->count(),
            'inbox' => $this->unread->total($user),
            'failed' => FailedTasks::count(),
        ];
    }

    /**
     * @param  string  $type  quotation, refund, order or answer
     * @return array{key: string, type: string, since: CarbonInterface|null, item: Quotation|Refund|Inquiry|SiteVisit|Schedule}
     */
    private static function row(string $type, string $key, ?CarbonInterface $since, Quotation|Refund|Inquiry|SiteVisit|Schedule $item): array
    {
        return ['key' => $key, 'type' => $type, 'since' => $since, 'item' => $item];
    }
}
