import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useState } from 'react';
import { QuoteButton } from '@/components/staff/quote-button';
import {
    Badge,
    EmptyRow,
    inputClass,
    PageHead,
    staffButton,
} from '@/components/staff/ui';
import { inquiries as inquiriesPage } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import { create } from '@/routes/sales/quotations';
import type { QuoteAction, SalesInquiryRow } from '@/types/sales';

/** Picks the inquiry to quote. */
export default function NewQuotation({
    inquiries,
}: {
    inquiries: (SalesInquiryRow & { quote: QuoteAction })[];
}) {
    const [search, setSearch] = useState('');
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    const shown = inquiries.filter((row) => {
        const text =
            `${row.reference} ${row.title} ${row.client}`.toLowerCase();

        return words.every((word) => text.includes(word));
    });

    return (
        <>
            <Head title="New quotation" />
            <Link
                href={inquiriesPage()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Inquiries
            </Link>
            <PageHead
                title="New quotation"
                action={
                    <Link
                        href={inquiriesPage()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to inquiries
                    </Link>
                }
            >
                Pick the inquiry it is for.
            </PageHead>

            <div className="flex max-w-[800px] flex-col gap-4">
                <input
                    type="search"
                    aria-label="Search your inquiries"
                    placeholder="Search by client, project or number"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    className={inputClass}
                />
                <ul className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
                    {shown.length === 0 && (
                        <li>
                            <EmptyRow>
                                {inquiries.length === 0
                                    ? 'No open inquiries. Marketing assigns them to you.'
                                    : 'No inquiry matches.'}
                            </EmptyRow>
                        </li>
                    )}
                    {shown.map((row) => (
                        <li
                            key={row.reference}
                            className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between lg:px-5"
                        >
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={show(row.reference)}
                                        className="font-semibold hover:underline"
                                    >
                                        {row.title}
                                    </Link>
                                    <Badge {...row.status} />
                                </div>
                                <p className="text-[13px] text-quiet">
                                    {row.reference}, {row.client}
                                </p>
                            </div>
                            <div className="shrink-0 lg:max-w-[260px] lg:text-right">
                                <QuoteButton
                                    reference={row.reference}
                                    quote={row.quote}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

NewQuotation.layout = {
    breadcrumbs: [
        { title: 'Inquiries', href: inquiriesPage() },
        { title: 'New quotation', href: create() },
    ],
};
