import { Head, Link, router } from '@inertiajs/react';
import { FilePenLine, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    ActionBar,
    Badge,
    EmptyRow,
    inputClass,
    PageHead,
    staffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { quotations as quotationsPage } from '@/routes/sales';
import { create, edit } from '@/routes/sales/quotations';
import type { QuotationSummary } from '@/types/sales';

type Props = {
    tab: string;
    search: string;
    counts: Record<string, number>;
    quotations: QuotationSummary[];
};

const tabs: [string, string][] = [
    ['all', 'All'],
    ['drafts', 'To finish'],
    ['owner', 'With the owner'],
    ['client', 'With the client'],
    ['closed', 'Decided'],
];

export default function Quotations({ tab, search, counts, quotations }: Props) {
    const [text, setText] = useState(search);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const find = (q: string) => {
        setText(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => {
            router.get(
                quotationsPage({
                    query: {
                        ...(tab === 'all' ? {} : { tab }),
                        ...(q.trim() ? { q: q.trim() } : {}),
                    },
                }).url,
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 300);
    };

    const url = (row: QuotationSummary) =>
        edit({ inquiry: row.reference, quotation: row.revision });
    const start = (
        <>
            <FilePenLine aria-hidden={true} className="size-4" />
            New quotation
        </>
    );

    return (
        <>
            <Head title="Quotations" />
            <PageHead
                title="Quotations"
                action={
                    <Link href={create()} className={staffButton()}>
                        {start}
                    </Link>
                }
            >
                The latest revision of each inquiry. One quotation covers every
                project in it.
            </PageHead>

            <nav
                aria-label="Quotations by stage"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map(([key, label]) => (
                    <Link
                        key={key}
                        href={quotationsPage({
                            query: {
                                ...(key === 'all' ? {} : { tab: key }),
                                ...(search ? { q: search } : {}),
                            },
                        })}
                        preserveScroll
                        preserveState
                        aria-current={tab === key ? 'page' : undefined}
                        className={tabClass(tab === key)}
                    >
                        {label}
                        <TabCount count={counts[key] ?? 0} />
                    </Link>
                ))}
            </nav>

            <div className="relative lg:my-6 lg:max-w-md">
                <Search
                    aria-hidden={true}
                    className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                />
                <input
                    type="search"
                    aria-label="Search quotations"
                    placeholder="Search by client, project or number"
                    value={text}
                    onChange={(event) => find(event.target.value)}
                    className={cn(inputClass, 'pl-10')}
                />
            </div>

            <div className="rounded-md border border-neutral-200">
                {quotations.length === 0 ? (
                    <EmptyRow>
                        {search
                            ? 'No quotation matches.'
                            : tab === 'all'
                              ? 'No quotations yet. Start one from an inquiry.'
                              : 'Nothing here now.'}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[36%] pl-5')}
                                    >
                                        Quotation
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Status
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'text-right')}
                                    >
                                        Total
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[15%]')}
                                    >
                                        Valid until
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[16%]')}
                                    >
                                        Updated
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {quotations.map((row) => (
                                    <tr key={row.id}>
                                        <td className="py-3 pr-3 pl-5">
                                            <Link
                                                href={url(row)}
                                                className="block truncate font-semibold hover:underline"
                                            >
                                                {row.name}, {row.title}
                                            </Link>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.reference}, {row.client}
                                            </p>
                                        </td>
                                        <td className="p-3">
                                            <Badge {...row.status} />
                                        </td>
                                        <td className="p-3 text-right font-semibold">
                                            {row.total}
                                        </td>
                                        <td className="p-3">
                                            {row.valid_until ?? (
                                                <span className="text-[13px] text-quiet">
                                                    Not sent yet
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-3 pr-5 pl-3 text-[13px]">
                                            {row.when}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {quotations.map((row) => (
                                <li key={row.id}>
                                    <Link href={url(row)} className="block p-4">
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0">
                                                <span className="block font-semibold">
                                                    {row.name}, {row.title}
                                                </span>
                                                <span className="block text-[13px] text-quiet">
                                                    {row.reference},{' '}
                                                    {row.client}
                                                </span>
                                            </span>
                                            <Badge {...row.status} />
                                        </span>
                                        <span className="mt-2 flex justify-between gap-3">
                                            <strong>{row.total}</strong>
                                            <span className="text-[13px] text-quiet">
                                                {row.when}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {start}
                </Link>
            </ActionBar>
        </>
    );
}

Quotations.layout = {
    breadcrumbs: [{ title: 'Quotations', href: quotationsPage() }],
};
