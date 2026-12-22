<?php

namespace App\Enums;

/**
 * Every status of an inquiry, as docs/system-documentation.md lists them.
 * Marketing and Sales set those up to the client's approval; later features
 * set the rest.
 */
enum InquiryStatus: string
{
    case Pending = 'pending';
    case Negotiation = 'negotiation';
    case SiteVisited = 'site_visited';
    case ForApproval = 'for_approval';
    case Quoted = 'quoted';
    case ForRevision = 'for_revision';
    case AwaitingPayment = 'awaiting_payment';
    case PartiallyPaid = 'partially_paid';
    case FullyPaid = 'fully_paid';
    case ForJobOrder = 'for_job_order';
    case AssigningInstallers = 'assigning_installers';
    case PreparingMaterials = 'preparing_materials';
    case Sourcing = 'sourcing';
    case NotStarted = 'not_started';
    case Production = 'production';
    case ForDelivery = 'for_delivery';
    case ForInstallation = 'for_installation';
    case Ongoing = 'ongoing';
    case Delayed = 'delayed';
    case Completed = 'completed';
    case OnHold = 'on_hold';
    case ForRefund = 'for_refund';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /** What the client sees. They never hear that a quotation waits for the owner. */
    public function clientLabel(): string
    {
        return match ($this) {
            self::ForApproval => self::Negotiation->label(),
            self::AwaitingPayment => 'Awaiting initial payment',
            self::ForJobOrder, self::AssigningInstallers => 'Order confirmed',
            default => $this->label(),
        };
    }

    /** The colour of its badge. */
    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::NotStarted, self::OnHold => 'slate',
            self::Negotiation, self::SiteVisited, self::ForJobOrder, self::AssigningInstallers, self::PreparingMaterials => 'blue',
            self::ForApproval, self::ForRevision, self::AwaitingPayment, self::Sourcing => 'amber',
            self::PartiallyPaid => 'yellow',
            self::Quoted => 'violet',
            self::Production, self::ForDelivery, self::ForInstallation, self::Ongoing => 'sky',
            self::FullyPaid, self::Completed => 'green',
            self::Delayed, self::ForRefund, self::Cancelled => 'rose',
        };
    }

    /**
     * The statuses before the client approves a quotation, while the details
     * can still change.
     *
     * @return list<self>
     */
    public static function beforeApproval(): array
    {
        return [self::Pending, self::Negotiation, self::SiteVisited, self::ForApproval, self::Quoted, self::ForRevision, self::OnHold];
    }

    /**
     * Where Sales can cancel an unpaid inquiry for the client: after the client
     * approves the quotation, or before that too when the client has no account
     * to cancel it themselves. A quotation with the owner is withdrawn first.
     *
     * @return list<self>
     */
    public static function salesCancels(bool $clientHasAccount): array
    {
        return $clientHasAccount
            ? [self::AwaitingPayment]
            : [self::Negotiation, self::SiteVisited, self::Quoted, self::ForRevision, self::OnHold, self::AwaitingPayment];
    }

    /**
     * While Sales works towards a quotation, so a site visit can still be booked.
     *
     * @return list<self>
     */
    public static function inNegotiation(): array
    {
        return [self::Negotiation, self::SiteVisited, self::Quoted, self::ForRevision];
    }

    /**
     * Where Sales can pause the work. A quotation with the owner is withdrawn first.
     *
     * @return list<self>
     */
    public static function canBeHeld(): array
    {
        return self::inNegotiation();
    }

    /**
     * How far the payment is. The staff pages show it beside the inquiry
     * status, which reads Quoted until the order moves on.
     *
     * @return list<self>
     */
    public static function payments(): array
    {
        return [self::AwaitingPayment, self::PartiallyPaid, self::FullyPaid];
    }

    /**
     * The initial payment is in, and the order waits for the Records
     * Coordinator to check it.
     *
     * @return list<self>
     */
    public static function paidAndWaiting(): array
    {
        return [self::PartiallyPaid, self::FullyPaid];
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $status): bool => $status !== self::Completed && $status !== self::Cancelled,
        ));
    }
}
