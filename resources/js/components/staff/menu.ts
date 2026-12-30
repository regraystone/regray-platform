import type { InertiaLinkProps } from '@inertiajs/react';
import {
    Activity,
    Calendar,
    CalendarDays,
    ClipboardCheck,
    ClipboardList,
    ChartColumn,
    FileText,
    FolderKanban,
    Gem,
    Gift,
    List,
    Scale,
    HardHat,
    House,
    MapPin,
    MessageCircleMore,
    PackageCheck,
    PackageOpen,
    ScrollText,
    ShieldCheck,
    Signature,
    Stamp,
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
import * as loyalty from '@/routes/admin/loyalty';
import {
    brands,
    list,
    products,
    projects,
    services,
} from '@/routes/admin/catalog';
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
    /** The pages that belong to it, besides its own. A catalog list also has its key, as all lists share one page. */
    pages: string[];
    /** Its number in the counts the server shares. */
    count?: string;
    /** The permission its page needs, when the role alone does not open it. */
    can?: string;
    /** The pages of a group. */
    items?: Omit<MenuItem, 'icon'>[];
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
    can: 'calendar.view',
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
    can: 'reports.view',
};

const auditItem: MenuItem = {
    title: 'Audit log',
    href: owner.auditLog(),
    icon: ScrollText,
    pages: ['owner/audit-log'],
    can: 'audit.view',
};

const recordApprovalItem: MenuItem = {
    title: 'Record approval',
    href: records.approvals(),
    icon: Signature,
    pages: ['records/approvals'],
    count: 'answers',
    can: 'approvals.record',
};

const installersItem: MenuItem = {
    title: 'Installers',
    href: installation.installers(),
    icon: Users,
    pages: ['installation/installers', 'installation/installer'],
    can: 'installers.manage',
};

const inventoryItem: MenuItem = {
    title: 'Inventory',
    href: supply.inventory(),
    icon: PackageOpen,
    pages: ['supply/inventory'],
    can: 'inventory.manage',
};

/** Pages that open with one permission, for any role the Administrator gives it to. */
const grantedItems = [
    recordApprovalItem,
    installersItem,
    inventoryItem,
    reportsItem,
    auditItem,
];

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
    recordApprovalItem,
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
    installersItem,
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
    inventoryItem,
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
        can: undefined,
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
    auditItem,
    calendarItem,
    inboxItem,
    profileItem,
];

/** A group of pages: it opens and closes, and has the numbers of its pages together. */
const group = (
    title: string,
    icon: LucideIcon,
    items: Omit<MenuItem, 'icon'>[],
): MenuItem => ({
    title,
    icon,
    href: items[0].href,
    pages: items.flatMap((item) => item.pages),
    items,
});

/** Each group is one flow, and each page does one job. */
const adminMenu: MenuItem[] = [
    { title: 'Home', href: admin.home(), icon: House, pages: ['admin/home'] },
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
    calendarItem,
    inboxItem,
    group('Clients', Users, [
        {
            title: 'Client list',
            href: admin.clients(),
            pages: ['admin/clients'],
            count: 'links',
        },
        {
            title: 'Leads',
            href: marketing.leads(),
            pages: [
                'marketing/leads',
                'marketing/record-client',
                'marketing/record-inquiry',
            ],
        },
        {
            title: 'Inquiries',
            href: owner.inquiries(),
            pages: ['owner/inquiries', 'owner/inquiry'],
        },
    ]),
    group('Team', ShieldCheck, [
        {
            title: 'Accounts',
            href: admin.accounts(),
            pages: ['admin/accounts'],
        },
        { title: 'Roles', href: admin.roles(), pages: ['admin/roles'] },
    ]),
    group('Catalog', Gem, [
        { title: 'Brands', href: brands(), pages: ['admin/catalog/brands'] },
        {
            title: 'Projects',
            href: projects(),
            pages: ['admin/catalog/projects'],
        },
    ]),
    group('Specifications', List, [
        {
            title: 'Stone types',
            href: list('stone-types'),
            pages: ['admin/catalog/list/stone-types'],
        },
        {
            title: 'Sizes',
            href: list('sizes'),
            pages: ['admin/catalog/list/sizes'],
        },
        {
            title: 'Thicknesses',
            href: list('thicknesses'),
            pages: ['admin/catalog/list/thicknesses'],
        },
        {
            title: 'Finishes',
            href: list('finishes'),
            pages: ['admin/catalog/list/finishes'],
        },
        {
            title: 'Edge profiles',
            href: list('edge-profiles'),
            pages: ['admin/catalog/list/edge-profiles'],
        },
        {
            title: 'Furniture types',
            href: list('furniture-types'),
            pages: ['admin/catalog/list/furniture-types'],
        },
        {
            title: 'Applications',
            href: list('applications'),
            pages: ['admin/catalog/list/applications'],
        },
        {
            title: 'Care tips',
            href: list('care-tips'),
            pages: ['admin/catalog/list/care-tips'],
        },
    ]),
    group('Inquiry form', FileText, [
        {
            title: 'Services',
            href: services(),
            pages: ['admin/catalog/services'],
        },
        {
            title: 'Service types',
            href: list('service-types'),
            pages: ['admin/catalog/list/service-types'],
        },
        {
            title: 'Questions',
            href: list('questions'),
            pages: ['admin/catalog/list/questions'],
        },
        {
            title: 'Choices',
            href: list('choices'),
            pages: ['admin/catalog/list/choices'],
        },
    ]),
    group('Loyalty', Gift, [
        {
            title: 'Client points',
            href: loyalty.points(),
            pages: ['admin/loyalty/points'],
        },
        {
            title: 'Points history',
            href: loyalty.history(),
            pages: ['admin/loyalty/history'],
        },
        {
            title: 'Tiers',
            href: loyalty.tiers(),
            pages: ['admin/loyalty/tiers'],
        },
        {
            title: 'Benefits',
            href: loyalty.benefits(),
            pages: ['admin/loyalty/benefits'],
        },
        {
            title: 'Points rules',
            href: loyalty.rules(),
            pages: ['admin/loyalty/rules'],
        },
    ]),
    group('Rules', Scale, [
        {
            title: 'Holidays',
            href: admin.holidays(),
            pages: ['admin/holidays'],
        },
        {
            title: 'Quotation terms',
            href: admin.terms(),
            pages: ['admin/terms'],
        },
        { title: 'Legal pages', href: admin.legal(), pages: ['admin/legal'] },
        { title: 'File limits', href: admin.limits(), pages: ['admin/limits'] },
    ]),
    group('Monitoring', Activity, [
        { title: 'Reports', href: owner.reports(), pages: ['owner/reports'] },
        {
            title: 'Audit log',
            href: owner.auditLog(),
            pages: ['owner/audit-log'],
        },
        { title: 'Sign-ins', href: admin.signIns(), pages: ['admin/sign-ins'] },
        {
            title: 'Failed tasks',
            href: admin.failed(),
            pages: ['admin/failed'],
            count: 'failed',
        },
        {
            title: 'System health',
            href: admin.health(),
            pages: ['admin/health'],
        },
    ]),
    group('Team pages', FolderKanban, [
        {
            title: 'Showroom visits',
            href: marketing.visits(),
            pages: ['marketing/visits', 'marketing/book-visit'],
        },
        {
            title: 'Payments',
            href: accounting.payments(),
            pages: ['accounting/payments'],
        },
        {
            title: 'Refunds',
            href: accounting.refunds(),
            pages: ['accounting/refunds'],
        },
        {
            title: 'Job orders',
            href: operations.jobOrders(),
            pages: ['operations/job-order'],
        },
        {
            title: 'Assignments',
            href: installation.assignments(),
            pages: ['installation/assignments'],
        },
        {
            title: 'Installers',
            href: installation.installers(),
            pages: ['installation/installers', 'installation/installer'],
        },
        {
            title: 'Material release',
            href: supply.releases(),
            pages: ['supply/release'],
        },
        {
            title: 'Inventory',
            href: products(),
            pages: ['admin/catalog/products'],
        },
        {
            title: 'Project progress',
            href: project.projects(),
            pages: ['project/projects'],
        },
    ]),
    profileItem,
];

/** The menu of a person: what their permissions open. The owner's backup also gets the approvals, while they are one. */
export function menuFor(staff: StaffShared | null): MenuItem[] {
    const own = menuOf(staff?.role);

    // The Administrator has every permission, and these pages in groups.
    if (own === adminMenu) {
        return own;
    }

    const opens = (item: MenuItem) =>
        !item.can || !!staff?.can?.includes(item.can);
    const menu = own.filter(opens);
    // Above Profile, which is last.
    menu.splice(
        -1,
        0,
        ...grantedItems.filter((item) => opens(item) && !own.includes(item)),
    );

    return staff?.approves && !menu.includes(approvalsItem)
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
