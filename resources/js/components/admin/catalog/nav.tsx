import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHead, TabCount, tabClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import {
    brands,
    checks,
    list,
    products,
    projects,
    services,
} from '@/routes/admin/catalog';
import type { StaffShared } from '@/types/marketing';

type Section = 'brands' | 'products' | 'services' | 'projects' | 'checks';

/** The lists under Products and under Services, by their address. */
const lists: Record<'products' | 'services', [string, string][]> = {
    products: [
        ['stone-types', 'Stone types'],
        ['sizes', 'Sizes'],
        ['thicknesses', 'Thicknesses'],
        ['finishes', 'Finishes'],
        ['edge-profiles', 'Edge profiles'],
        ['furniture-types', 'Furniture types'],
        ['applications', 'Applications'],
        ['care-tips', 'Care tips'],
    ],
    services: [
        ['service-types', 'Service types'],
        ['questions', 'Questions'],
        ['choices', 'Choices'],
    ],
};

/**
 * The top of every catalog page: its title, and the menu of the catalog's
 * pages. Products and Services show their lists under them.
 */
export function CatalogHead({
    title,
    section,
    current,
    action,
    children,
}: {
    title: string;
    section: Section;
    /** The open list under Products or Services, or "all" for All products or All services. */
    current?: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    const staff = usePage().props.staff as StaffShared | null;
    const toCheck = staff?.counts.checks ?? 0;
    const top: [Section, string, string][] = [
        ['brands', 'Brands', brands().url],
        ['products', 'Products', products().url],
        ['services', 'Services', services().url],
        ['projects', 'Finished projects', projects().url],
        ['checks', 'New stones to check', checks().url],
    ];
    const under =
        section === 'products' || section === 'services' ? section : null;

    return (
        <>
            <PageHead title={title} action={action} keepAction>
                {children}
            </PageHead>
            <nav aria-label="Catalog" className="mb-6 flex flex-col gap-2">
                <ul className="flex gap-2 overflow-x-auto lg:gap-4 lg:border-b lg:border-neutral-200">
                    {top.map(([key, label, href]) => (
                        <li key={key}>
                            <Link
                                href={href}
                                aria-current={
                                    section === key ? 'page' : undefined
                                }
                                className={tabClass(section === key)}
                            >
                                {label}
                                {key === 'checks' && toCheck > 0 && (
                                    <TabCount count={toCheck} />
                                )}
                            </Link>
                        </li>
                    ))}
                </ul>
                {under && (
                    <ul className="flex flex-wrap gap-x-1 gap-y-1">
                        {[
                            [
                                'all',
                                under === 'products'
                                    ? 'All products'
                                    : 'All services',
                                under === 'products'
                                    ? products().url
                                    : services().url,
                            ],
                            ...lists[under].map(([key, label]) => [
                                key,
                                label,
                                list(key).url,
                            ]),
                        ].map(([key, label, href]) => (
                            <li key={key}>
                                <Link
                                    href={href}
                                    aria-current={
                                        current === key ? 'page' : undefined
                                    }
                                    className={cn(
                                        'inline-flex min-h-9 items-center rounded-md px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-neutral-950',
                                        current === key
                                            ? 'bg-neutral-100 font-semibold'
                                            : 'text-quiet hover:bg-neutral-50 hover:text-neutral-950',
                                    )}
                                >
                                    {label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </nav>
        </>
    );
}

/** The breadcrumbs of a catalog page. */
export function catalogCrumbs(title: string, href: string) {
    return [
        { title: 'Catalog', href: products().url },
        { title, href },
    ];
}
