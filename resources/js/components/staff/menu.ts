import type { InertiaLinkProps } from '@inertiajs/react';
import {
    Calendar,
    FileText,
    House,
    MessageCircleMore,
    Target,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { home, inbox, inquiries, leads, visits } from '@/routes/marketing';
import type { StaffShared } from '@/types/marketing';

export type MenuItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    /** The pages that belong to it, besides its own. */
    pages: string[];
    count?: keyof NonNullable<StaffShared['counts']>;
};

export const marketingMenu: MenuItem[] = [
    { title: 'Home', href: home(), icon: House, pages: ['marketing/home'] },
    {
        title: 'Leads',
        href: leads(),
        icon: Target,
        pages: ['marketing/leads', 'marketing/record-client'],
        count: 'leads',
    },
    {
        title: 'Inquiries',
        href: inquiries(),
        icon: FileText,
        pages: [
            'marketing/inquiries',
            'marketing/inquiry',
            'marketing/record-inquiry',
        ],
    },
    {
        title: 'Showroom visits',
        href: visits(),
        icon: Calendar,
        pages: ['marketing/visits', 'marketing/book-visit'],
        count: 'visits',
    },
    {
        title: 'Inbox',
        href: inbox(),
        icon: MessageCircleMore,
        pages: ['marketing/inbox'],
        count: 'inbox',
    },
];
