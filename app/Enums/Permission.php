<?php

namespace App\Enums;

/**
 * What the staff roles built so far may do, from the permissions table in
 * docs/system-documentation.md. Code checks these, never a role's name.
 */
enum Permission: string
{
    case LeadsClaim = 'leads.claim';
    case LeadsUpdate = 'leads.update';
    case ClientsCreate = 'clients.create';
    case InquiriesViewAll = 'inquiries.view-all';
    case InquiriesCreate = 'inquiries.create';
    case InquiriesAssignStaff = 'inquiries.assign-staff';
    case InquiriesEdit = 'inquiries.edit';
    case InquiriesCancel = 'inquiries.cancel';
    case InquiriesStatusSales = 'inquiries.status.sales';
    case InquiriesAddNotes = 'inquiries.add-notes';
    case QuotationsSubmit = 'quotations.submit';
    case QuotationsDecide = 'quotations.decide';
    case PaymentsManage = 'payments.manage';
    case RefundsRequest = 'refunds.request';
    case RefundsDecide = 'refunds.decide';
    case OrdersVerify = 'orders.verify';
    case ApprovalsRecord = 'approvals.record';
    case JobOrdersCreate = 'job-orders.create';
    case InstallersManage = 'installers.manage';
    case InstallersAssign = 'installers.assign';
    case MaterialsRequest = 'materials.request';
    case InventoryManage = 'inventory.manage';
    case MaterialsRelease = 'materials.release';
    case SchedulesManage = 'schedules.manage';
    case InquiriesStatusProject = 'inquiries.status.project';
    case InstallersRequestChange = 'installers.request-change';
    case ApprovalsNameBackup = 'approvals.name-backup';
    case BookingsCreate = 'bookings.create';
    case BookingsUpdate = 'bookings.update';
    case BookingsAssign = 'bookings.assign';
    case BookingsConfirm = 'bookings.confirm';
    case BookingsAttend = 'bookings.attend';
    case SiteVisitsManage = 'site-visits.manage';
    case CalendarView = 'calendar.view';
    case ChatsSend = 'chats.send';
    case ChatsDirect = 'chats.direct';
    case ChatsReadAll = 'chats.read-all';
    case ReportsView = 'reports.view';
    case AuditView = 'audit.view';
}
