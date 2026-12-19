<?php

namespace App\Enums;

/**
 * The staff roles built so far, as docs/system-documentation.md names them.
 * Draftsman and Owner are here so others can assign and notify them; their own
 * pages and the rest of their permissions come with their features.
 */
enum Role: string
{
    case Marketing = 'marketing';
    case Sales = 'sales';
    case Draftsman = 'draftsman';
    case Owner = 'owner';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Sales => 'Sales',
            self::Draftsman => 'Draftsman',
            self::Owner => 'Owner',
        };
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        // What all staff may do.
        $everyone = [Permission::CalendarView, Permission::ChatsSend, Permission::ChatsDirect];

        return match ($this) {
            self::Marketing => [
                Permission::LeadsClaim,
                Permission::LeadsUpdate,
                Permission::ClientsCreate,
                Permission::InquiriesCreate,
                Permission::InquiriesAssignStaff,
                Permission::InquiriesEdit,
                Permission::BookingsCreate,
                Permission::BookingsUpdate,
                Permission::BookingsAssign,
                ...$everyone,
            ],
            self::Sales => [
                Permission::InquiriesEdit,
                Permission::InquiriesCancel,
                Permission::InquiriesStatusSales,
                Permission::InquiriesAddNotes,
                Permission::QuotationsSubmit,
                Permission::BookingsConfirm,
                Permission::BookingsAttend,
                Permission::SiteVisitsManage,
                ...$everyone,
            ],
            self::Draftsman => $everyone,
            self::Owner => [Permission::QuotationsDecide, ...$everyone],
        };
    }
}
