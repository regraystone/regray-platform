<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\ApprovalWork;
use App\Queries\RecordsWork;
use App\Services\ApprovalBackups;
use App\Support\LocalTime;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everything waiting for someone's yes. The Administrator can give any of
 * them, on the same page the role gives it, so the steps stay in order and
 * the yes is recorded under the Administrator's own name.
 */
class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalWork $approvals, RecordsWork $records, ApprovalBackups $backups): Response
    {
        $user = $request->user();

        $rows = collect()
            ->concat($approvals->waiting($user)->with(['inquiry.client', 'inquiry.projects', 'createdBy'])->get()->map(fn (Quotation $quotation): array => $this->row(
                "quotation-{$quotation->id}",
                $quotation->revision > 1 ? 'Revision' : 'Quotation',
                $quotation->revision > 1 ? 'violet' : 'blue',
                "{$quotation->inquiry->reference} {$quotation->name()}",
                $quotation->inquiry->client->full_name,
                'Owner',
                $quotation->submitted_at,
                route('owner.approvals.show', $quotation, absolute: false),
                'Total '.Money::pesos($quotation->total),
            )))
            ->concat($approvals->refunds($user)->with(['quotation.inquiry.client'])->get()->map(fn (Refund $refund): array => $this->row(
                "refund-{$refund->id}",
                'Refund',
                'rose',
                "{$refund->quotation->inquiry->reference} refund",
                $refund->quotation->inquiry->client->full_name,
                'Owner',
                $refund->created_at,
                route('owner.refunds.show', $refund, absolute: false),
                Money::pesos($refund->amount),
            )))
            ->concat($records->toCheck()->with('client')->addSelect(['inquiries.*', 'paid_at' => DB::raw(RecordsWork::PAID_AT)])->get()->map(fn (Inquiry $inquiry): array => $this->row(
                "order-{$inquiry->id}",
                'Order',
                'sky',
                "{$inquiry->reference} order check",
                $inquiry->client->full_name,
                'Records Coordinator',
                $inquiry->getAttribute('paid_at') === null ? null : Carbon::parse($inquiry->getAttribute('paid_at')),
                route('records.checks.show', $inquiry, absolute: false),
                null,
            )))
            ->concat($records->quotations()->map(fn (Quotation $quotation): array => $this->answer("quotation-{$quotation->id}", 'Client answer', $quotation->inquiry, "{$quotation->name()} for the client", $quotation->approval?->decided_at)))
            ->concat($records->visits()->map(fn (SiteVisit $visit): array => $this->answer("visit-{$visit->id}", 'Visit', $visit->inquiry, 'Site visit date', $visit->created_at)))
            ->concat($records->schedules()->map(fn (Schedule $schedule): array => $this->answer("schedule-{$schedule->id}", 'Schedule', $schedule->inquiry, 'Schedule', $schedule->sent_at)))
            ->sortBy('sort')
            ->values();

        $owners = User::role(Role::Owner->value)->active()->orderBy('name')->get();

        return Inertia::render('admin/approvals', [
            'waiting' => $rows->map(fn (array $row): array => collect($row)->except('sort')->all()),
            'owners' => $owners->map(function (User $owner) use ($backups): array {
                $named = $backups->of($owner);

                return [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'backup' => $named === null ? null : [
                        'id' => $named->backup_id,
                        'name' => $named->backup->name,
                        'days' => LocalTime::day($named->starts_at).' to '.LocalTime::day($named->ends_at->subSecond()),
                        'from' => LocalTime::from($named->starts_at)->format('Y-m-d'),
                        'to' => LocalTime::from($named->ends_at->subSecond())->format('Y-m-d'),
                    ],
                ];
            })->values(),
            'colleagues' => User::query()->active()->whereHas('roles', fn ($role) => $role->whereNotIn('name', ['client', Role::Owner->value, Role::Administrator->value]))
                ->orderBy('name')->get()
                ->map(fn (User $person): array => ['value' => (string) $person->id, 'label' => $person->name])->values(),
            'today' => LocalTime::now()->format('Y-m-d'),
        ]);
    }

    /** @return array<string, mixed> */
    private function row(string $key, string $kind, string $tone, string $what, string $client, string $waitingFor, ?CarbonInterface $since, string $url, ?string $note): array
    {
        return [
            'key' => $key,
            'kind' => ['label' => $kind, 'tone' => $tone],
            'what' => $what,
            'client' => $client,
            'note' => $note,
            'waiting_for' => $waitingFor,
            'since' => $since === null ? null : LocalTime::ago($since),
            'url' => $url,
            'sort' => $since?->getTimestamp() ?? PHP_INT_MAX,
        ];
    }

    /**
     * A yes a client gave outside the app, which the Records Coordinator, or the Administrator, records with proof.
     *
     * @return array<string, mixed>
     */
    private function answer(string $key, string $kind, Inquiry $inquiry, string $what, ?CarbonInterface $since): array
    {
        return $this->row($key, $kind, 'green', "{$inquiry->reference} {$what}", $inquiry->client->full_name, 'Client, recorded with proof', $since, route('records.approvals', ['item' => $key], absolute: false), null);
    }
}
