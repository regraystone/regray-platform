<?php

namespace App\Enums;

/**
 * Every status of an inquiry, as docs/system-documentation.md lists them.
 * Marketing sets only Negotiation and Cancelled; later features set the rest.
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

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $status): bool => $status !== self::Completed && $status !== self::Cancelled,
        ));
    }
}
