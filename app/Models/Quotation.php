<?php

namespace App\Models;

use App\Enums\QuotationDecision;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationSource;
use App\Enums\QuotationState;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * One revision of an inquiry's quotation. It covers every project. Changed
 * only through App\Services\QuotationService.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $revision
 * @property QuotationSource $source
 * @property string $discount
 * @property string $vat_rate
 * @property string $total
 * @property int $valid_days
 * @property Carbon|null $valid_until
 * @property string|null $letter_subject
 * @property string|null $opening_message
 * @property string|null $revision_reason
 * @property string|null $owner_note
 * @property int|null $created_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $withdrawn_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Inquiry $inquiry
 * @property-read User|null $createdBy
 * @property-read Collection<int, QuotationItem> $items
 * @property-read Collection<int, QuotationFee> $fees
 * @property-read Collection<int, QuotationPaymentStep> $paymentSteps
 * @property-read Collection<int, QuotationTerm> $terms
 * @property-read Collection<int, File> $drawings
 * @property-read Collection<int, File> $letters
 * @property-read QuotationApproval|null $approval
 * @property-read QuotationResponse|null $response
 */
#[Fillable(['inquiry_id', 'revision', 'source', 'discount', 'vat_rate', 'total', 'valid_days', 'valid_until', 'letter_subject', 'opening_message', 'revision_reason', 'owner_note', 'created_by', 'submitted_at', 'withdrawn_at'])]
class Quotation extends Model
{
    public const string DRAWING = 'drawing';

    public const string LETTER = 'letter';

    public const int VAT_RATE = 12;

    public const int VALID_DAYS = 30;

    protected function casts(): array
    {
        return [
            'source' => QuotationSource::class,
            'discount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'total' => 'decimal:2',
            'valid_until' => 'date',
            'submitted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<QuotationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('position');
    }

    /** @return HasMany<QuotationFee, $this> */
    public function fees(): HasMany
    {
        return $this->hasMany(QuotationFee::class)->orderBy('id');
    }

    /**
     * The order the client pays in, first to last.
     *
     * @return HasMany<QuotationPaymentStep, $this>
     */
    public function paymentSteps(): HasMany
    {
        return $this->hasMany(QuotationPaymentStep::class)->orderBy('position');
    }

    /** @return HasMany<QuotationTerm, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(QuotationTerm::class)->orderBy('position');
    }

    /** @return BelongsToMany<File, $this> */
    public function drawings(): BelongsToMany
    {
        return $this->filesOf(self::DRAWING);
    }

    /**
     * The quotation letter, made by the system or uploaded.
     *
     * @return BelongsToMany<File, $this>
     */
    public function letters(): BelongsToMany
    {
        return $this->filesOf(self::LETTER);
    }

    /** @return BelongsToMany<File, $this> */
    private function filesOf(string $type): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'quotation_files')
            ->withPivotValue('type', $type)
            ->withTimestamps()
            ->orderBy('quotation_files.id');
    }

    /**
     * The owner's latest decision. It counts only for the version sent last.
     *
     * @return HasOne<QuotationApproval, $this>
     */
    public function approval(): HasOne
    {
        return $this->hasOne(QuotationApproval::class)->latestOfMany();
    }

    /** @return HasOne<QuotationResponse, $this> */
    public function response(): HasOne
    {
        return $this->hasOne(QuotationResponse::class)->latestOfMany();
    }

    /**
     * Those that wait for the owner, as state() tells one.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNotNull('submitted_at')
            ->whereNull('withdrawn_at')
            ->whereNotExists(fn (QueryBuilder $decided) => $decided
                ->from('quotation_approvals')
                ->whereColumn('quotation_approvals.quotation_id', 'quotations.id')
                ->whereColumn('quotation_approvals.decided_at', '>=', 'quotations.submitted_at'));
    }

    /** @return HasMany<PaymentRequest, $this> */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** "R2" */
    public function name(): string
    {
        return "R{$this->revision}";
    }

    /** The owner's decision on the version sent last, if there is one. */
    public function decision(): ?QuotationDecision
    {
        $approval = $this->approval;

        return $approval !== null && $this->submitted_at !== null && $approval->decided_at->gte($this->submitted_at)
            ? $approval->decision
            : null;
    }

    public function isApprovedByOwner(): bool
    {
        return $this->withdrawn_at === null && $this->decision() === QuotationDecision::Approved;
    }

    /** Reads inquiry.quotations, with the approval and response of each. */
    public function state(): QuotationState
    {
        if ($this->withdrawn_at !== null) {
            return QuotationState::Withdrawn;
        }

        if ($this->submitted_at === null) {
            return QuotationState::Draft;
        }

        $decision = $this->decision();

        if ($decision === null) {
            return QuotationState::Waiting;
        }

        if ($decision === QuotationDecision::Returned) {
            return QuotationState::Returned;
        }

        $replaced = $this->inquiry->quotations
            ->contains(fn (self $other): bool => $other->revision > $this->revision && $other->isApprovedByOwner());

        return match (true) {
            $replaced => QuotationState::Replaced,
            $this->response?->decision === QuotationResponseDecision::Approved => QuotationState::Accepted,
            $this->response?->decision === QuotationResponseDecision::Declined => QuotationState::Declined,
            $this->response?->decision === QuotationResponseDecision::Changes => QuotationState::ChangesAsked,
            $this->isPastValidity() => QuotationState::Expired,
            default => QuotationState::WithClient,
        };
    }

    public function isPastValidity(): bool
    {
        return $this->valid_until !== null && $this->valid_until->format('Y-m-d') < LocalTime::now()->format('Y-m-d');
    }
}
