import type { InertiaLinkProps } from '@inertiajs/react';
import {
    Calendar,
    CalendarDays,
    FilePenLine,
    FileText,
    House,
    MessageCircleMore,
    Target,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { dashboard } from '@/routes';
import * as marketing from '@/routes/marketing';
import * as sales from '@/routes/sales';
import { calendar, inbox } from '@/routes/staff';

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
];

const salesMenu: MenuItem[] = [
    { title: 'Home', href: sales.home(), icon: House, pages: ['sales/home'] },
    {
        title: 'Inquiries',
        href: sales.inquiries(),
        icon: FileText,
        pages: ['sales/inquiries', 'sales/inquiry', 'staff/edit-inquiry'],
        count: 'inquiries',
    },
    {
        title: 'Quotations',
        href: sales.quotations(),
        icon: FilePenLine,
        pages: ['sales/quotations', 'sales/quotation', 'sales/new-quotation'],
    },
    {
        title: 'Visits',
        href: sales.visits(),
        icon: Calendar,
        pages: ['sales/visits', 'sales/book-site-visit', 'staff/calendar'],
        count: 'visits',
    },
    inboxItem,
];

/** The menu of a role. One whose own pages are not built yet gets what all staff share. */
export function menuFor(role: string | null | undefined): MenuItem[] {
    switch (role) {
        case 'Marketing':
            return marketingMenu;
        case 'Sales':
            return salesMenu;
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
            ];
    }
}
