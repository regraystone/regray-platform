<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\LeadSource;
use App\Enums\PropertyType;
use App\Enums\QuotationResponseDecision;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * One to five projects at the same site. The status changes only through
 * App\Services\InquiryService, which keeps its history.
 *
 * @property int $id
 * @property string $reference
 * @property int $client_id
 * @property LeadSource $source
 * @property PropertyType|null $property_type
 * @property DeliveryMethod|null $delivery_method Null when every project is installed
 * @property Carbon|null $target_date
 * @property InquiryStatus $status
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Client $client
 * @property-read Lead|null $lead
 * @property-read InquiryAddress|null $address
 * @property-read InquiryDecision|null $decision
 * @property-read Conversation|null $conversation
 * @property-read OrderVerification|null $orderVerification
 * @property-read JobOrder|null $jobOrder
 * @property-read Collection<int, InquiryProject> $projects
 * @property-read Collection<int, InstallerAssignment> $installerAssignments
 * @property-read Collection<int, InquiryStaff> $staff
 * @property-read Collection<int, InquiryNote> $notes
 * @property-read Collection<int, InquiryStatusHistory> $statusHistory
 * @property-read Collection<int, SiteVisit> $siteVisits
 * @property-read Collection<int, Quotation> $quotations
 * @property-read Collection<int, PaymentRequest> $paymentRequests
 * @property-read Collection<int, Refund> $refunds
 * @property-read Collection<int, Schedule> $schedules
 */
#[Fillable(['reference', 'client_id', 'source', 'property_type', 'delivery_method', 'target_date', 'status', 'created_by'])]
class Inquiry extends Model
{
    public const int MAX_PROJECTS = 5;

    /** How far ahead the client may ask for the work. */
    public const int TARGET_YEARS_AHEAD = 2;

    /** The most stone rows a project holds. */
    public const int MAX_STONE_ROWS = 20;

    protected function casts(): array
    {
        return [
            'source' => LeadSource::class,
            'property_type' => PropertyType::class,
            'delivery_method' => DeliveryMethod::class,
            'target_date' => 'date',
            'status' => InquiryStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'client_id', 'client_id');
    }

    /** @return HasOne<InquiryAddress, $this> */
    public function address(): HasOne
    {
        return $this->hasOne(InquiryAddress::class);
    }

    /** @return HasMany<InquiryProject, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(InquiryProject::class)->orderBy('position');
    }

    /**
     * Its installer, and the past ones, oldest first.
     *
     * @return HasMany<InstallerAssignment, $this>
     */
    public function installerAssignments(): HasMany
    {
        return $this->hasMany(InstallerAssignment::class)->orderBy('id');
    }

    /** @return HasMany<InquiryStaff, $this> */
    public function staff(): HasMany
    {
        return $this->hasMany(InquiryStaff::class)->whereNull('removed_at');
    }

    /** @return HasOne<InquiryDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(InquiryDecision::class);
    }

    /** @return HasMany<InquiryNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class);
    }

    /** @return HasMany<InquiryStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(InquiryStatusHistory::class)->orderBy('changed_at')->orderBy('id');
    }

    /** @return HasOne<Conversation, $this> */
    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    /** @return HasOne<OrderVerification, $this> */
    public function orderVerification(): HasOne
    {
        return $this->hasOne(OrderVerification::class);
    }

    /** @return HasOne<JobOrder, $this> */
    public function jobOrder(): HasOne
    {
        return $this->hasOne(JobOrder::class);
    }

    /** @return HasMany<SiteVisit, $this> */
    public function siteVisits(): HasMany
    {
        return $this->hasMany(SiteVisit::class)->orderByDesc('starts_at')->orderByDesc('id');
    }

    /**
     * Every revision, the latest first.
     *
     * @return HasMany<Quotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderByDesc('revision')->chaperone();
    }

    /**
     * What the client was asked to pay, on any revision.
     *
     * @return HasManyThrough<PaymentRequest, Quotation, $this>
     */
    public function paymentRequests(): HasManyThrough
    {
        return $this->hasManyThrough(PaymentRequest::class, Quotation::class)->orderBy('payment_requests.id');
    }

    /** @return HasManyThrough<Refund, Quotation, $this> */
    public function refunds(): HasManyThrough
    {
        return $this->hasManyThrough(Refund::class, Quotation::class)->orderBy('refunds.id');
    }

    /**
     * Every version of the schedule sent to the client, the latest first.
     *
     * @return HasMany<Schedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class)->orderByDesc('version')->chaperone();
    }

    /** The version the client saw last. Reads schedules. */
    public function latestSchedule(): ?Schedule
    {
        return $this->schedules->sortByDesc('version')->first();
    }

    /** The version in force: the latest the client approved. Reads schedules.response. */
    public function approvedSchedule(): ?Schedule
    {
        return $this->schedules->sortByDesc('version')->first(fn (Schedule $schedule): bool => $schedule->response?->decision === ScheduleDecision::Approved);
    }

    /** The name of the first project, and how many more there are: "Staircase and 1 more". */
    public function title(): string
    {
        $more = $this->projects->count() - 1;

        return ($this->projects->first()->name ?? $this->reference).($more > 0 ? " and {$more} more" : '');
    }

    public function assigned(Role $role): ?User
    {
        return $this->staff->firstWhere('role', $role)?->user;
    }

    /** The status it had before this one, such as before it went on hold. */
    public function statusBefore(InquiryStatus $status): InquiryStatus
    {
        // A hold comes back after a refund that was declined. Otherwise a pause is no place to go back to.
        $skipped = $status === InquiryStatus::ForRefund ? [$status] : [$status, InquiryStatus::OnHold, InquiryStatus::ForRefund];

        return $this->statusHistory->sortByDesc('id')->first(fn (InquiryStatusHistory $row): bool => ! in_array($row->status, $skipped, true))->status
            ?? InquiryStatus::Negotiation;
    }

    /** On hold after its materials were released. The Project Coordinator paused the work, not Sales the talks. Reads statusHistory. */
    public function isHeldWork(): bool
    {
        return $this->status === InquiryStatus::OnHold && $this->statusHistory->contains('status', InquiryStatus::NotStarted);
    }

    /** How far the payment is, once the client has approved a quotation. Reads statusHistory. */
    public function paymentStatus(): ?InquiryStatus
    {
        return in_array($this->status, self::withoutPayment(), true) && ! $this->isHeldWork()
            ? null
            : $this->statusHistory->last(fn (InquiryStatusHistory $row): bool => in_array($row->status, InquiryStatus::payments(), true))?->status;
    }

    /** @return list<InquiryStatus> */
    private static function withoutPayment(): array
    {
        return [...InquiryStatus::beforeApproval(), InquiryStatus::Cancelled];
    }

    public function latestQuotation(): ?Quotation
    {
        return $this->quotations->first();
    }

    /** The revision in force: the last one the client approved. Reads quotations.response. */
    public function acceptedQuotation(): ?Quotation
    {
        return $this->quotations->first(fn (Quotation $quotation): bool => $quotation->response?->decision === QuotationResponseDecision::Approved);
    }

    /**
     * The client approved the quotation and Accounting has not billed it yet,
     * so the status still reads Quoted. Reads quotations.response.
     */
    public function isApprovedUnbilled(): bool
    {
        return $this->status === InquiryStatus::Quoted && $this->acceptedQuotation() !== null;
    }

    /**
     * Sales can cancel it for the client before they pay: once they approved
     * the quotation, or at any time before that when the client has no account
     * to cancel it themselves. Reads client and quotations.response.
     */
    public function salesCanCancel(): bool
    {
        return $this->client->user_id === null
            ? in_array($this->status, InquiryStatus::salesCancels(false), true)
            : $this->status === InquiryStatus::AwaitingPayment || $this->isApprovedUnbilled();
    }

    /** Sales can still pause it, mark it for revision or book a site visit: the client has not approved it. Reads quotations.response. */
    public function isNegotiating(): bool
    {
        return in_array($this->status, InquiryStatus::inNegotiation(), true) && ! $this->isApprovedUnbilled() && ! $this->isHeldWork();
    }

    /** Once the client approves a quotation, its details are locked. Reads quotations.response. */
    public function isLocked(): bool
    {
        return in_array($this->status, [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund], true)
            || $this->acceptedQuotation() !== null
            || ! in_array($this->status, InquiryStatus::beforeApproval(), true);
    }

    /** Waiting for Marketing to mark it qualified or lost. */
    public function awaitsDecision(): bool
    {
        return $this->status === InquiryStatus::Pending && $this->decision === null;
    }

    /** The group chat, for staff who joined it. Reads conversation.members. */
    public function chatIdFor(User $user): ?int
    {
        return $this->conversation?->members->contains('user_id', $user->id) ? $this->conversation->id : null;
    }

    /**
     * The inquiries a sales person or draftsman is assigned to now.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAssignedTo(Builder $query, User $user): void
    {
        $query->whereHas('staff', fn (Builder $row) => $row->where('user_id', $user->id));
    }

    /**
     * The inquiries whose client approved a quotation, which is when Accounting gets them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAccepted(Builder $query): void
    {
        $query->whereHas('quotations.response', fn (Builder $response) => $response->where('decision', QuotationResponseDecision::Approved));
    }

    /**
     * Those whose paymentStatus() is this one.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithPaymentStatus(Builder $query, InquiryStatus $status): void
    {
        $query->whereNotIn('status', self::withoutPayment())
            ->where(fn (QueryBuilder $latest) => $latest
                ->from('inquiry_status_history')
                ->select('status')
                ->whereColumn('inquiry_id', 'inquiries.id')
                ->whereIn('status', InquiryStatus::payments())
                ->latest('changed_at')
                ->latest('id')
                ->limit(1), '=', $status->value);
    }

    /**
     * By reference, client or project.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $like = '%'.addcslashes($text, '%_\\').'%';

        $query->where(fn (Builder $any) => $any
            ->where('reference', 'ilike', $like)
            ->orWhereHas('client', fn (Builder $client) => $client->where('full_name', 'ilike', $like))
            ->orWhereHas('projects', fn (Builder $project) => $project->where('name', 'ilike', $like)));
    }

    /**
     * The inquiries a Marketing user may open: those of unclaimed leads and of their own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('lead', fn (Builder $lead) => $lead
            ->whereNull('owner_id')
            ->orWhere('owner_id', $user->id));
    }
}
