<?php

namespace App\Enums;

/**
 * What the staff roles may do, from the permissions table in
 * docs/system-documentation.md. Code checks these, never a role's name.
 */
enum Permission: string
{
    case LeadsClaim = 'leads.claim';
    case LeadsUpdate = 'leads.update';
    case LeadsReassign = 'leads.reassign';
    case ClientsLink = 'clients.link';
    case ClientsCreate = 'clients.create';
    case InquiriesViewAll = 'inquiries.view-all';
    case InquiriesCreate = 'inquiries.create';
    case InquiriesAssignStaff = 'inquiries.assign-staff';
    case InquiriesReplaceStaff = 'inquiries.replace-staff';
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
    case CatalogManage = 'catalog.manage';
    case AccountsManage = 'accounts.manage';
    case LoyaltyManage = 'loyalty.manage';
    case SystemMonitor = 'system.monitor';

    /** The groups of the Roles page, in order. */
    public const array GROUPS = [
        'Leads and inquiries',
        'Quotations, payments and refunds',
        'Visits and calendar',
        'Operations',
        'Messages',
        'Reports and records',
        'Administration',
    ];

    /** What it lets a role do, as the permissions table says it. */
    public function label(): string
    {
        return match ($this) {
            self::LeadsClaim => 'Claim a lead',
            self::LeadsUpdate => 'Add notes to a lead, and mark it qualified or lost',
            self::LeadsReassign => 'Move a claimed lead to another Marketing user',
            self::ClientsLink => 'Link a client record to a new account',
            self::ClientsCreate => 'Record a client who has no account',
            self::InquiriesViewAll => 'Open every inquiry',
            self::InquiriesCreate => 'Create an inquiry',
            self::InquiriesAssignStaff => 'Assign sales and draftsman, and create the group chat',
            self::InquiriesReplaceStaff => 'Replace the assigned sales person or draftsman',
            self::InquiriesEdit => 'Edit inquiry details until the client approves the quotation',
            self::InquiriesCancel => 'Cancel an unpaid inquiry',
            self::InquiriesStatusSales => 'Update the status during negotiation, including On hold',
            self::InquiriesAddNotes => 'Log the negotiation as notes for a client with no account',
            self::QuotationsSubmit => 'Create, submit, revise or withdraw a quotation',
            self::QuotationsDecide => 'Approve or return a quotation',
            self::ApprovalsNameBackup => 'Name a backup approver',
            self::PaymentsManage => 'Send billing statements, record payments, pay approved refunds',
            self::RefundsRequest => 'Request a refund for a client and propose the amount',
            self::RefundsDecide => 'Approve or decline a refund',
            self::OrdersVerify => 'Verify an order and add a note',
            self::ApprovalsRecord => 'Record an approval a client gave outside the app',
            self::JobOrdersCreate => 'Create a job order, and update it after a revision',
            self::InstallersManage => 'Manage the installer list and see installer schedules',
            self::InstallersAssign => 'Assign or replace the installer of an inquiry',
            self::MaterialsRequest => 'List the materials the installer needs, and change them later',
            self::InventoryManage => 'Manage the inventory and record preorders that arrive',
            self::MaterialsRelease => 'Release materials',
            self::SchedulesManage => 'Set the delivery date, and the dates of each project and the installer',
            self::InquiriesStatusProject => 'Update project progress, and mark an inquiry Completed',
            self::InstallersRequestChange => 'Ask for an installer to be reassigned',
            self::BookingsCreate => 'Book a showroom visit',
            self::BookingsUpdate => 'Change or cancel a booking',
            self::BookingsAssign => 'Assign a booking to Sales',
            self::BookingsConfirm => 'Approve or decline a booking',
            self::BookingsAttend => 'Mark a booking attended or not attended',
            self::SiteVisitsManage => 'Book or change a site visit',
            self::CalendarView => 'See the calendar',
            self::ChatsSend => 'Send messages in chats they belong to',
            self::ChatsDirect => 'Start a direct chat with another staff member',
            self::ChatsReadAll => 'Read every group chat',
            self::ReportsView => 'View reports',
            self::AuditView => 'View and export the audit log for the whole system',
            self::CatalogManage => 'Manage the catalog with its prices, and holidays',
            self::AccountsManage => 'Manage accounts, roles, settings and the legal pages',
            self::LoyaltyManage => 'Manage points, tiers and benefits',
            self::SystemMonitor => 'See sign-ins, failed tasks and system health, and back up the database',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::LeadsClaim, self::LeadsUpdate, self::ClientsCreate,
            self::InquiriesViewAll, self::InquiriesCreate, self::InquiriesAssignStaff,
            self::InquiriesEdit, self::InquiriesCancel, self::InquiriesStatusSales, self::InquiriesAddNotes => self::GROUPS[0],
            self::QuotationsSubmit, self::QuotationsDecide, self::ApprovalsNameBackup, self::PaymentsManage,
            self::RefundsRequest, self::RefundsDecide, self::OrdersVerify, self::ApprovalsRecord => self::GROUPS[1],
            self::BookingsCreate, self::BookingsUpdate, self::BookingsAssign, self::BookingsConfirm,
            self::BookingsAttend, self::SiteVisitsManage, self::CalendarView => self::GROUPS[2],
            self::JobOrdersCreate, self::InstallersManage, self::InstallersAssign, self::MaterialsRequest, self::InventoryManage,
            self::MaterialsRelease, self::SchedulesManage, self::InquiriesStatusProject, self::InstallersRequestChange => self::GROUPS[3],
            self::ChatsSend, self::ChatsDirect, self::ChatsReadAll => self::GROUPS[4],
            self::ReportsView, self::AuditView => self::GROUPS[5],
            self::AccountsManage, self::LoyaltyManage, self::SystemMonitor, self::CatalogManage, self::LeadsReassign, self::ClientsLink, self::InquiriesReplaceStaff => self::GROUPS[6],
        };
    }

    /**
     * Why the Roles page cannot move it, or null when it can. A role's own
     * pages and work lists follow these, and the approvals and the
     * Administrator's work stay where docs/system-documentation.md puts them.
     * What is done inside a role's own pages would do nothing for another role.
     */
    public function fixedBecause(Role $role): ?string
    {
        return match ($this) {
            self::QuotationsDecide, self::RefundsDecide => 'Owner and Administrator only',
            self::LeadsReassign, self::ClientsLink, self::InquiriesReplaceStaff, self::ApprovalsNameBackup,
            self::CatalogManage, self::AccountsManage, self::LoyaltyManage, self::SystemMonitor => 'Administrator only',
            self::LeadsClaim, self::InquiriesViewAll, self::QuotationsSubmit, self::PaymentsManage, self::OrdersVerify,
            self::JobOrdersCreate, self::InstallersAssign, self::MaterialsRelease, self::SchedulesManage => 'Opens this role’s own pages',
            self::LeadsUpdate, self::ClientsCreate, self::InquiriesCreate, self::InquiriesAssignStaff, self::InquiriesEdit,
            self::InquiriesCancel, self::InquiriesStatusSales, self::InquiriesAddNotes, self::RefundsRequest,
            self::BookingsCreate, self::BookingsUpdate, self::BookingsAssign, self::BookingsConfirm, self::BookingsAttend, self::SiteVisitsManage,
            self::MaterialsRequest, self::InquiriesStatusProject, self::InstallersRequestChange => in_array($this, $role->permissions(), true) ? null : 'Works only on another role’s pages',
            default => null,
        };
    }
}
