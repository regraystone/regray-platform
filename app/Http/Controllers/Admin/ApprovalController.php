<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AccountPresenter;
use App\Http\Presenters\ApprovalPresenter;
use App\Http\Presenters\ClientAnswerPresenter;
use App\Http\Presenters\OrderCheckPresenter;
use App\Http\Presenters\QuotationPresenter;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\AdminWork;
use App\Services\ApprovalBackups;
use App\Support\LocalTime;
use App\Support\PaymentLedger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everything waiting for someone's yes, on one page. The Administrator can give
 * any of them. Each answer goes where the role itself sends it, so the steps stay
 * in order and the yes is recorded under the Administrator's own name.
 */
class ApprovalController extends Controller
{
    public function index(Request $request, AdminWork $work, ApprovalBackups $backups): Response
    {
        $waiting = $work->waiting($request->user());
        // One that is not waiting any more, from an old link, gives way to the first.
        $open = $waiting->firstWhere('key', $request->query('item')) ?? $waiting->first();

        return Inertia::render('admin/approvals', [
            'waiting' => $waiting->map(fn (array $row): array => $this->card($row))->values(),
            'open' => $open === null ? null : $this->open($open),
            'owners' => User::role(Role::Owner->value)->active()->orderBy('name')->get()->map(function (User $owner) use ($backups): array {
                $named = $backups->of($owner);

                return [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'backup' => $named === null ? null : [
                        'id' => $named->backup_id,
                        'name' => $named->backup->name,
                        'from' => LocalTime::from($named->starts_at)->format('Y-m-d'),
                        'to' => LocalTime::from($named->ends_at->subSecond())->format('Y-m-d'),
                    ],
                ];
            }),
            'colleagues' => User::query()->active()->whereHas('roles', fn ($role) => $role->whereNotIn('name', ['client', Role::Owner->value, Role::Administrator->value]))
                ->with('roles')->orderBy('name')->get()
                ->map(fn (User $person): array => ['value' => (string) $person->id, 'label' => "{$person->name}, ".AccountPresenter::role($person)?->label()]),
            'now' => ['date' => LocalTime::now()->format('Y-m-d'), 'time' => LocalTime::now()->format('H:i')],
        ]);
    }

    /**
     * One in the list, as the page of its role shows it.
     *
     * @param  array{key: string, type: string, item: Quotation|Refund|Inquiry|SiteVisit|Schedule}  $row
     * @return array<string, string|null>
     */
    private function card(array $row): array
    {
        $item = $row['item'];

        return [
            ...match (true) {
                $item instanceof Inquiry => [...OrderCheckPresenter::card($item), 'kind' => 'Order check'],
                $item instanceof Refund => $this->decision(ApprovalPresenter::refundCard($item)),
                $item instanceof Quotation && $row['type'] === 'quotation' => $this->decision(ApprovalPresenter::card($item)),
                default => [...ClientAnswerPresenter::card($item), 'kind' => 'Client’s answer'],
            },
            'url' => $this->url($row['key']),
        ];
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, string|null>
     */
    private function decision(array $card): array
    {
        return [
            'kind' => $card['kind'],
            'waiting' => $card['waiting'],
            'heading' => $card['reference'].' · '.($card['name'] ?? 'Refund'),
            'who' => $card['client'].($card['by'] === null ? '' : ", by {$card['by']}"),
            'amount' => $card['total'],
        ];
    }

    /**
     * The one that is open, in full, under its own type.
     *
     * @param  array{key: string, type: string, item: Quotation|Refund|Inquiry|SiteVisit|Schedule}  $row
     * @return array<string, mixed>
     */
    private function open(array $row): array
    {
        $item = $row['item'];
        $inquiry = match (true) {
            $item instanceof Inquiry => $item,
            $item instanceof Refund => $item->quotation->inquiry,
            default => $item->inquiry,
        };

        if ($item instanceof Quotation) {
            QuotationPresenter::load($inquiry);
        }

        return [
            'url' => $this->url($row['key']),
            'title' => $inquiry->reference.($item instanceof Refund ? ' refund' : ''),
            ...match (true) {
                $item instanceof Inquiry => ['check' => $this->check($item)],
                $item instanceof Refund => ['refund' => ApprovalPresenter::refund($item->load([
                    ...array_map(fn (string $relation): string => "quotation.inquiry.{$relation}", PaymentLedger::LOAD),
                    'quotation.inquiry.projects', 'quotation.inquiry.statusHistory', 'quotation.inquiry.staff.user',
                ]))],
                $item instanceof Quotation && $row['type'] === 'quotation' => ['quotation' => ApprovalPresenter::detail($item)],
                default => [
                    'answer' => [...ClientAnswerPresenter::card($item), ...ClientAnswerPresenter::detail($item)],
                    'recorded' => ClientAnswerPresenter::recorded(),
                ],
            },
        ];
    }

    /** @return array<string, mixed> */
    private function check(Inquiry $inquiry): array
    {
        return OrderCheckPresenter::of(
            $inquiry->load(OrderCheckPresenter::LOAD),
            fn (string $tab): string => route('owner.inquiries.show', ['inquiry' => $inquiry, 'tab' => $tab], absolute: false),
        );
    }

    private function url(string $key): string
    {
        return route('admin.approvals', ['item' => $key], absolute: false);
    }
}
