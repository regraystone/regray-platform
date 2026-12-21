<?php

namespace App\Queries;

use App\Http\Presenters\AuditPresenter;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The audit log of the whole system, by history, person, inquiry and date. */
class AuditTrail
{
    /** Changes the system made by itself, and those of any client. */
    public const string SYSTEM = 'system';

    public const string CLIENTS = 'clients';

    /**
     * The filters in the address of the page. What cannot be read is left out.
     *
     * @return array{q: string, history: string|null, person: string|null, from: string|null, to: string|null}
     */
    public static function filters(Request $request): array
    {
        $history = $request->string('history')->toString();
        $person = $request->string('person')->toString();
        $day = fn (string $name): ?string => Validator::make($request->only($name), [$name => ['required', 'date_format:Y-m-d']])->passes()
            ? $request->string($name)->toString()
            : null;

        return [
            'q' => trim($request->string('q')->toString()),
            'history' => isset(AuditPresenter::KINDS[$history]) ? $history : null,
            'person' => in_array($person, [self::SYSTEM, self::CLIENTS], true) || ctype_digit($person) ? $person : null,
            'from' => $day('from'),
            'to' => $day('to'),
        ];
    }

    /**
     * The latest first.
     *
     * @param  array{q: string, history: string|null, person: string|null, from: string|null, to: string|null}  $filters
     * @return Builder<AuditLog>
     */
    public function entries(array $filters): Builder
    {
        ['q' => $search, 'history' => $history, 'person' => $person, 'from' => $from, 'to' => $to] = $filters;

        return AuditLog::query()
            ->when($history === 'inquiry', fn (Builder $query) => $query->whereNotIn('event', array_merge(...array_values(AuditPresenter::EVENTS))))
            ->when($history !== null && $history !== 'inquiry', fn (Builder $query) => $query->whereIn('event', AuditPresenter::EVENTS[$history] ?? []))
            ->when($person === self::SYSTEM, fn (Builder $query) => $query->whereNull('user_id'))
            ->when($person === self::CLIENTS, fn (Builder $query) => $query
                ->whereNotNull('user_id')
                ->where(fn (Builder $role) => $role->whereNull('role')->orWhere('role', 'client')))
            ->when($person !== null && ctype_digit($person), fn (Builder $query) => $query->where('user_id', (int) $person))
            ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', LocalTime::parse((string) $from)->utc()))
            ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<', LocalTime::parse((string) $to)->addDay()->utc()))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $this->about($any, $search)))
            ->with([
                'user',
                'values',
                'subject' => fn (MorphTo $subject) => $subject->morphWith([
                    Quotation::class => ['inquiry'],
                    SiteVisit::class => ['inquiry'],
                    Conversation::class => ['inquiry', 'client'],
                    Lead::class => ['client'],
                    ShowroomBooking::class => ['lead.client'],
                ]),
            ])
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * About an inquiry or a client, or done by that client.
     *
     * @param  Builder<AuditLog>  $query
     */
    private function about(Builder $query, string $search): void
    {
        $inquiries = Inquiry::query()->search($search)->select('id');
        $clients = Client::query()->where('full_name', 'ilike', '%'.addcslashes($search, '%_\\').'%')->select('id');

        $query
            ->whereHasMorph('subject', [Inquiry::class], fn (Builder $one) => $one->whereIn('inquiries.id', $inquiries))
            ->orWhereHasMorph('subject', [Quotation::class, SiteVisit::class], fn (Builder $one) => $one->whereIn('inquiry_id', $inquiries))
            ->orWhereHasMorph('subject', [Conversation::class], fn (Builder $one) => $one->where(fn (Builder $any) => $any->whereIn('inquiry_id', $inquiries)->orWhereIn('client_id', $clients)))
            ->orWhereHasMorph('subject', [Lead::class], fn (Builder $one) => $one->whereIn('client_id', $clients))
            ->orWhereHasMorph('subject', [ShowroomBooking::class], fn (Builder $one) => $one->whereHas('lead', fn (Builder $lead) => $lead->whereIn('client_id', $clients)))
            ->orWhereHasMorph('subject', [Client::class], fn (Builder $one) => $one->whereIn('clients.id', $clients))
            ->orWhereHas('user.client', fn (Builder $one) => $one->whereIn('clients.id', $clients));
    }
}
