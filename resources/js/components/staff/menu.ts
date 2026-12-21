import type { InertiaLinkProps } from '@inertiajs/react';
import {
    Calendar,
    CalendarDays,
    ChartColumn,
    FileText,
    House,
    MessageCircleMore,
    ScrollText,
    Stamp,
    Target,
    UserRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { dashboard } from '@/routes';
import * as marketing from '@/routes/marketing';
import * as owner from '@/routes/owner';
import * as sales from '@/routes/sales';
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
        pages: ['sales/visits', 'sales/book-site-visit', 'staff/calendar'],
        count: 'visits',
    },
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
    {
        title: 'Reports',
        href: owner.reports(),
        icon: ChartColumn,
        pages: ['owner/reports'],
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
