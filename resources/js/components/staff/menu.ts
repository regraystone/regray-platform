import type { InertiaLinkProps } from '@inertiajs/react';
import {
    ArrowRightLeft,
    Calendar,
    CalendarOff,
    CalendarDays,
    ClipboardCheck,
    ClipboardList,
    ChartColumn,
    FileText,
    FolderKanban,
    Gem,
    HardHat,
    House,
    MapPin,
    MessageCircleMore,
    PackageCheck,
    PackageOpen,
    ScrollText,
    Settings,
    ShieldCheck,
    Signature,
    Stamp,
    Tag,
    Target,
    Undo2,
    UserRound,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { dashboard } from '@/routes';
import * as accounting from '@/routes/accounting';
import * as admin from '@/routes/admin';
import { products as catalogProducts } from '@/routes/admin/catalog';
import * as client from '@/routes/client';
import * as draftsman from '@/routes/draftsman';
import * as installation from '@/routes/installation';
import * as marketing from '@/routes/marketing';
import * as owner from '@/routes/owner';
import * as project from '@/routes/project';
import * as operations from '@/routes/operations';
import * as records from '@/routes/records';
import * as sales from '@/routes/sales';
import * as supply from '@/routes/supply';
import { show as profile } from '@/routes/profile';
import { calendar, inbox } from '@/routes/staff';
import type { StaffShared } from '@/types/marketing';

export type MenuItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    /** The pages that belong to it, besides its own. */
    pages: string[];
    /** Its number in the counts the server shares. */
    count?: string;
};

const inboxItem: MenuItem = {
    title: 'Inbox',
    href: inbox(),
    icon: MessageCircleMore,
    pages: ['staff/inbox'],
    count: 'inbox',
};

const calendarItem: MenuItem = {
    title: 'Calendar',
    href: calendar(),
    icon: CalendarDays,
    pages: ['staff/calendar'],
};

/** Last in every menu, as in Regray. Everything under the Profile hub belongs to it. */
const profileItem: MenuItem = {
    title: 'Profile',
    href: profile(),
    icon: UserRound,
    pages: [
        'settings/index',
        'settings/menu',
        'settings/profile',
        'settings/security',
    ],
};

const marketingMenu: MenuItem[] = [
    {
        title: 'Home',
        href: marketing.home(),
        icon: House,
        pages: ['marketing/home'],
    },
    {
        title: 'Leads',
        href: marketing.leads(),
        icon: Target,
        pages: ['marketing/leads', 'marketing/record-client'],
        count: 'leads',
    },
    {
        title: 'Inquiries',
        href: marketing.inquiries(),
        icon: FileText,
        pages: [
            'marketing/inquiries',
            'marketing/inquiry',
            'marketing/record-inquiry',
            'staff/edit-inquiry',
        ],
    },
    {
        title: 'Showroom visits',
        href: marketing.visits(),
        icon: Calendar,
        pages: ['marketing/visits', 'marketing/book-visit'],
        count: 'visits',
    },
    calendarItem,
    inboxItem,
    profileItem,
];

const salesMenu: MenuItem[] = [
    { title: 'Home', href: sales.home(), icon: House, pages: ['sales/home'] },
    {
        title: 'Inquiries',
        href: sales.inquiries(),
        icon: FileText,
        pages: [
            'sales/inquiries',
            'sales/inquiry',
            'sales/quotation',
            'sales/new-quotation',
            'staff/edit-inquiry',
        ],
        count: 'inquiries',
    },
    {
        title: 'Calendar',
        href: sales.visits(),
        icon: Calendar,
        pages: ['sales/visits', 'staff/calendar'],
        count: 'visits',
    },
    inboxItem,
    profileItem,
];

const reportsItem: MenuItem = {
    title: 'Reports',
    href: owner.reports(),
    icon: ChartColumn,
    pages: ['owner/reports'],
};

const accountingMenu: MenuItem[] = [
    {
        title: 'Payments',
        href: accounting.payments(),
        icon: Wallet,
        pages: ['accounting/payments'],
        count: 'payments',
    },
    {
        title: 'Refunds',
        href: accounting.refunds(),
        icon: Undo2,
        pages: ['accounting/refunds'],
        count: 'refunds',
    },
    {
        title: 'Inquiries',
        href: accounting.inquiries(),
        icon: FileText,
        pages: ['accounting/inquiries', 'accounting/inquiry'],
    },
    reportsItem,
    calendarItem,
    inboxItem,
    profileItem,
];

const recordsMenu: MenuItem[] = [
    {
        title: 'Order checks',
        href: records.checks(),
        icon: ClipboardCheck,
        pages: ['records/check'],
        count: 'checks',
    },
    {
        title: 'Record approval',
        href: records.approvals(),
        icon: Signature,
        pages: ['records/approvals'],
        count: 'answers',
    },
    {
        title: 'Inquiries',
        href: records.inquiries(),
        icon: FileText,
        pages: ['records/inquiries', 'records/inquiry'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

const operationsMenu: MenuItem[] = [
    {
        title: 'Job orders',
        href: operations.jobOrders(),
        icon: ClipboardList,
        pages: ['operations/job-order'],
        count: 'job_orders',
    },
    {
        title: 'Inquiries',
        href: operations.inquiries(),
        icon: FileText,
        pages: ['operations/inquiries', 'operations/inquiry'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

const installationMenu: MenuItem[] = [
    {
        title: 'Assignments',
        href: installation.assignments(),
        icon: HardHat,
        pages: ['installation/assignments'],
        count: 'assignments',
    },
    {
        title: 'Installers',
        href: installation.installers(),
        icon: Users,
        pages: ['installation/installers', 'installation/installer'],
    },
    {
        title: 'Inquiries',
        href: installation.inquiries(),
        icon: FileText,
        pages: ['installation/inquiries', 'installation/inquiry'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

const supplyMenu: MenuItem[] = [
    {
        title: 'Material release',
        href: supply.releases(),
        icon: PackageCheck,
        pages: ['supply/release'],
        count: 'release',
    },
    {
        title: 'Inventory',
        href: supply.inventory(),
        icon: PackageOpen,
        pages: ['supply/inventory'],
    },
    {
        title: 'Inquiries',
        href: supply.inquiries(),
        icon: FileText,
        pages: ['supply/inquiries', 'supply/inquiry'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

const projectMenu: MenuItem[] = [
    {
        title: 'Projects',
        href: project.projects(),
        icon: FolderKanban,
        pages: ['project/projects'],
        count: 'projects',
    },
    {
        title: 'Inquiries',
        href: project.inquiries(),
        icon: FileText,
        pages: ['project/inquiries', 'project/inquiry'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

/** The only page clients have here so far. */
const clientMenu: MenuItem[] = [
    {
        ...calendarItem,
        href: client.calendar(),
        pages: ['client/calendar'],
    },
];

const draftsmanMenu: MenuItem[] = [
    {
        title: 'Inquiries',
        href: draftsman.inquiries(),
        icon: FileText,
        pages: ['draftsman/inquiries', 'draftsman/inquiry'],
        count: 'inquiries',
    },
    {
        title: 'Visits',
        href: draftsman.visits(),
        icon: MapPin,
        pages: ['draftsman/visits'],
        count: 'visits',
    },
    calendarItem,
    inboxItem,
    profileItem,
];

const approvalsItem: MenuItem = {
    title: 'Approvals',
    href: owner.approvals(),
    icon: Stamp,
    pages: ['owner/approvals'],
    count: 'approvals',
};

const ownerMenu: MenuItem[] = [
    approvalsItem,
    {
        title: 'Inquiries',
        href: owner.inquiries(),
        icon: FileText,
        pages: ['owner/inquiries', 'owner/inquiry'],
    },
    reportsItem,
    {
        title: 'Audit log',
        href: owner.auditLog(),
        icon: ScrollText,
        pages: ['owner/audit-log'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

/** The Administrator's own pages, then those they share with the owner. */
const adminMenu: MenuItem[] = [
    {
        title: 'Approvals',
        href: admin.approvals(),
        icon: Stamp,
        pages: [
            'admin/approvals',
            'owner/approvals',
            'records/check',
            'records/approvals',
        ],
        count: 'approvals',
    },
    {
        title: 'Accounts',
        href: admin.accounts(),
        icon: Users,
        pages: ['admin/accounts', 'admin/account'],
    },
    {
        title: 'Roles',
        href: admin.roles(),
        icon: ShieldCheck,
        pages: ['admin/roles'],
    },
    {
        title: 'Leads and staff',
        href: admin.people(),
        icon: ArrowRightLeft,
        pages: ['admin/people'],
        count: 'links',
    },
    {
        title: 'Catalog',
        href: catalogProducts(),
        icon: Gem,
        pages: [
            'admin/catalog/brands',
            'admin/catalog/products',
            'admin/catalog/list',
            'admin/catalog/services',
            'admin/catalog/projects',
            'admin/catalog/checks',
        ],
        count: 'checks',
    },
    {
        title: 'Price list',
        href: admin.prices(),
        icon: Tag,
        pages: ['admin/prices'],
    },
    {
        title: 'Holidays',
        href: admin.holidays(),
        icon: CalendarOff,
        pages: ['admin/holidays'],
    },
    {
        title: 'Settings',
        href: admin.settings(),
        icon: Settings,
        pages: ['admin/settings', 'admin/legal'],
    },
    {
        title: 'Inquiries',
        href: owner.inquiries(),
        icon: FileText,
        pages: ['owner/inquiries', 'owner/inquiry'],
    },
    {
        title: 'Audit log',
        href: owner.auditLog(),
        icon: ScrollText,
        pages: ['owner/audit-log'],
    },
    calendarItem,
    inboxItem,
    profileItem,
];

/** The menu of a person. The owner's backup also gets the approvals, while they are one. */
export function menuFor(staff: StaffShared | null): MenuItem[] {
    const menu = menuOf(staff?.role);

    return staff?.approves &&
        menu !== adminMenu &&
        !menu.includes(approvalsItem)
        ? [approvalsItem, ...menu]
        : menu;
}

/** One whose own pages are not built yet gets what all staff share. */
function menuOf(role: string | null | undefined): MenuItem[] {
    switch (role) {
        case 'Marketing':
            return marketingMenu;
        case 'Sales':
            return salesMenu;
        case 'Owner':
            return ownerMenu;
        case 'Administrator':
            return adminMenu;
        case 'Accounting':
            return accountingMenu;
        case 'Records Coordinator':
            return recordsMenu;
        case 'Operations Coordinator':
            return operationsMenu;
        case 'Installation Coordinator':
            return installationMenu;
        case 'Supply Operations':
            return supplyMenu;
        case 'Project Coordinator':
            return projectMenu;
        case 'Draftsman':
            return draftsmanMenu;
        case 'Client':
            return clientMenu;
        default:
            return [
                {
                    title: 'Home',
                    href: dashboard(),
                    icon: House,
                    pages: ['dashboard'],
                },
                calendarItem,
                inboxItem,
                profileItem,
            ];
    }
}
