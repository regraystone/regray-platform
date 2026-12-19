<?php

namespace App\Enums;

/**
 * What Marketing may do, from the permissions table in
 * docs/system-documentation.md. Code checks these, never a role's name.
 */
enum Permission: string
{
    case LeadsClaim = 'leads.claim';
    case LeadsUpdate = 'leads.update';
    case ClientsCreate = 'clients.create';
    case InquiriesCreate = 'inquiries.create';
    case InquiriesAssignStaff = 'inquiries.assign-staff';
    case BookingsCreate = 'bookings.create';
    case BookingsUpdate = 'bookings.update';
    case BookingsAssign = 'bookings.assign';
    case ChatsSend = 'chats.send';
    case ChatsDirect = 'chats.direct';
}
