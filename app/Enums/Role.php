<?php

namespace App\Enums;

/**
 * The staff roles, as docs/system-documentation.md names them. The
 * Administrator has every permission and passes every permission check.
 */
enum Role: string
{
    case Marketing = 'marketing';
    case Sales = 'sales';
    case Draftsman = 'draftsman';
    case Owner = 'owner';
    case Accounting = 'accounting';
    case RecordsCoordinator = 'records_coordinator';
    case OperationsCoordinator = 'operations_coordinator';
    case InstallationCoordinator = 'installation_coordinator';
    case SupplyOperations = 'supply_operations';
    case ProjectCoordinator = 'project_coordinator';
    case Administrator = 'administrator';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Sales => 'Sales',
            self::Draftsman => 'Draftsman',
            self::Owner => 'Owner',
            self::Accounting => 'Accounting',
            self::RecordsCoordinator => 'Records Coordinator',
            self::OperationsCoordinator => 'Operations Coordinator',
            self::InstallationCoordinator => 'Installation Coordinator',
            self::SupplyOperations => 'Supply Operations',
            self::ProjectCoordinator => 'Project Coordinator',
            self::Administrator => 'Administrator',
        };
    }

    /** Whether the account can be used only with two-factor authentication. */
    public function requiresTwoFactor(): bool
    {
        return in_array($this, [self::Owner, self::Accounting, self::Administrator], true);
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
                Permission::RefundsRequest,
                Permission::BookingsConfirm,
                Permission::BookingsAttend,
                Permission::SiteVisitsManage,
                ...$everyone,
            ],
            self::Draftsman => $everyone,
            self::Owner => [
                Permission::InquiriesViewAll,
                Permission::QuotationsDecide,
                Permission::RefundsDecide,
                Permission::ChatsReadAll,
                Permission::ReportsView,
                Permission::AuditView,
                ...$everyone,
            ],
            self::Accounting => [
                Permission::PaymentsManage,
                Permission::ReportsView,
                ...$everyone,
            ],
            self::RecordsCoordinator => [
                Permission::OrdersVerify,
                Permission::ApprovalsRecord,
                ...$everyone,
            ],
            self::OperationsCoordinator => [
                Permission::JobOrdersCreate,
                ...$everyone,
            ],
            self::InstallationCoordinator => [
                Permission::InstallersManage,
                Permission::InstallersAssign,
                Permission::MaterialsRequest,
                ...$everyone,
            ],
            self::SupplyOperations => [
                Permission::InventoryManage,
                Permission::MaterialsRelease,
                ...$everyone,
            ],
            self::ProjectCoordinator => [
                Permission::SchedulesManage,
                Permission::InquiriesStatusProject,
                Permission::InstallersRequestChange,
                ...$everyone,
            ],
            self::Administrator => Permission::cases(),
        };
    }
}
