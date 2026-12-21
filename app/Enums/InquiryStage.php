<?php

namespace App\Enums;

/** The part of the work an open inquiry is in, which puts its statuses together for the Owner. */
enum InquiryStage: string
{
    case New = 'new';
    case Quotation = 'quotation';
    case Payment = 'payment';
    case Materials = 'materials';
    case Installation = 'installation';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Quotation => 'Quotation',
            self::Payment => 'First payment',
            self::Materials => 'Order and materials',
            self::Installation => 'Installation',
        };
    }

    /**
     * Every open status is in one of them.
     *
     * @return list<InquiryStatus>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::New => [InquiryStatus::Pending],
            // Only what is still negotiated can go on hold.
            self::Quotation => [InquiryStatus::Negotiation, InquiryStatus::SiteVisited, InquiryStatus::ForApproval, InquiryStatus::Quoted, InquiryStatus::ForRevision, InquiryStatus::OnHold],
            self::Payment => [InquiryStatus::AwaitingPayment],
            self::Materials => [InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid, InquiryStatus::ForJobOrder, InquiryStatus::AssigningInstallers, InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing, InquiryStatus::Production, InquiryStatus::ForRefund],
            self::Installation => [InquiryStatus::NotStarted, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation, InquiryStatus::Ongoing, InquiryStatus::Delayed],
        };
    }
}
