import { Head, Link } from '@inertiajs/react';
import {
    Calendar,
    FilePenLine,
    MessageCircleMore,
    UserRoundCheck,
} from 'lucide-react';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    Panel,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { home, inquiries as inquiriesPage } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import { create as newQuotation } from '@/routes/sales/quotations';
import { create as bookSiteVisit } from '@/routes/sales/site-visits';
import type { SalesInquiryRow } from '@/types/sales';

type Props = {
    greeting: string;
    today: string;
    waiting: {
        key: string;
        kind: string;
        title: string;
        body: string;
        action: string;
        url: string;
    }[];
    others: { key: string; title: string; body: string; url: string }[];
    visits: {
        key: string;
        client: string;
        when: string;
        kind: string;
        url: string;
    }[];
    total: number;
    inquiries: SalesInquiryRow[];
};

const icons: Record<string, typeof Calendar> = {
    visit: Calendar,
    mark: UserRoundCheck,
    chat: MessageCircleMore,
    quotation: FilePenLine,
};

export default function Home({
    greeting,
    today,
    waiting,
    others,
    visits,
    total,
    inquiries,
    auth,
}: Props & { auth: { user: { name: string } } }) {
    const inquiryCount = `${total} ${total === 1 ? 'inquiry' : 'inquiries'}`;

    return (
        <>
            <Head title="Home" />
            <PageHead
                title={`${greeting}, ${auth.user.name.split(' ')[0]}`}
                action={
                    <div className="flex gap-2">
                        <Link
                            href={bookSiteVisit()}
                            className={staffButton({ variant: 'outline' })}
                        >
                            <Calendar aria-hidden={true} className="size-4" />
                            Book a site visit
                        </Link>
                        <Link href={newQuotation()} className={staffButton()}>
                            <FilePenLine
                                aria-hidden={true}
                                className="size-4"
                            />
                            New quotation
                        </Link>
                    </div>
                }
            >
                {today}
            </PageHead>

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="contents lg:flex lg:min-w-0 lg:flex-1 lg:flex-col lg:gap-6">
                    <Panel
                        title="Waiting for you"
                        aside={
                            waiting.length > 0 && (
                                <>
                                    {waiting.length}{' '}
                                    {waiting.length === 1 ? 'thing' : 'things'}
                                    <span className="hidden lg:inline">
                                        {' '}
                                        to do
                                    </span>
                                </>
                            )
                        }
                    >
                        {waiting.length === 0 && (
                            <EmptyRow>
                                Nothing is waiting for you right now.
                            </EmptyRow>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {waiting.map((item, index) => {
                                const Icon = icons[item.kind] ?? Calendar;

                                return (
                                    <li
                                        key={item.key}
                                        className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between lg:gap-4 lg:px-5"
                                    >
                                        <div className="flex min-w-0 items-start gap-3.5">
                                            <Icon
                                                aria-hidden={true}
                                                className="size-5 shrink-0"
                                                strokeWidth={1.75}
                                            />
                                            <div className="min-w-0">
                                                <p className="font-semibold">
                                                    {item.title}
                                                </p>
                                                <p className="text-[13px] break-words text-quiet">
                                                    {item.body}
                                                </p>
                                            </div>
                                        </div>
                                        <Link
                                            href={item.url}
                                            className={staffButton({
                                                variant:
                                                    index === 0
                                                        ? 'solid'
                                                        : 'outline',
                                                size: 'tap',
                                                className:
                                                    'shrink-0 self-start lg:self-auto',
                                            })}
                                        >
                                            {item.action}
                                            <span className="sr-only">
                                                , {item.title}
                                            </span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </Panel>

                    <Panel
                        title="Your open inquiries"
                        aside={
                            total > inquiries.length ? (
                                <Link
                                    href={inquiriesPage()}
                                    className="font-semibold text-neutral-950 underline underline-offset-4"
                                >
                                    See all {total}
                                </Link>
                            ) : (
                                inquiryCount
                            )
                        }
                        className="max-lg:order-2"
                    >
                        {inquiries.length === 0 && (
                            <EmptyRow>
                                No open inquiries. Marketing assigns them to
                                you.
                            </EmptyRow>
                        )}
                        {inquiries.length > 0 && (
                            <table className="hidden w-full table-fixed border-collapse lg:table">
                                <thead>
                                    <tr className="border-b border-neutral-200">
                                        <th
                                            scope="col"
                                            className={cn(
                                                thClass,
                                                'w-[41%] pl-5',
                                            )}
                                        >
                                            Inquiry
                                        </th>
                                        <th
                                            scope="col"
                                            className={cn(thClass, 'w-[24%]')}
                                        >
                                            Status
                                        </th>
                                        <th scope="col" className={thClass}>
                                            What happens next
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-200">
                                    {inquiries.map((row) => (
                                        <tr key={row.reference}>
                                            <td className="py-3 pr-3 pl-5">
                                                <Link
                                                    href={show(row.reference)}
                                                    className="block truncate font-semibold hover:underline"
                                                >
                                                    {row.title}
                                                </Link>
                                                <p className="truncate text-[13px] text-quiet">
                                                    {row.reference},{' '}
                                                    {row.client}
                                                </p>
                                            </td>
                                            <td className="p-3">
                                                <Badge {...row.status} />
                                            </td>
                                            <td className="py-3 pr-5 pl-3">
                                                {row.next}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {inquiries.map((row) => (
                                <li key={row.reference}>
                                    <Link
                                        href={show(row.reference)}
                                        className="block p-4"
                                    >
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0">
                                                <span className="block font-semibold">
                                                    {row.title}
                                                </span>
                                                <span className="block text-[13px] text-quiet">
                                                    {row.reference},{' '}
                                                    {row.client}
                                                </span>
                                            </span>
                                            <Badge {...row.status} />
                                        </span>
                                        <span className="mt-2 block text-sm text-quiet">
                                            {row.next}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>

                <div className="contents lg:flex lg:w-[360px] lg:shrink-0 lg:flex-col lg:gap-6">
                    <Panel
                        title="Waiting for others"
                        className="max-lg:order-3"
                        bodyClassName="px-4 lg:px-5"
                    >
                        {others.length === 0 && (
                            <p className="py-5 text-sm text-quiet">
                                Nothing is waiting for someone else.
                            </p>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {others.map((item) => (
                                <li key={item.key} className="py-3.5">
                                    <Link
                                        href={item.url}
                                        className="font-semibold hover:underline"
                                    >
                                        {item.title}
                                    </Link>
                                    <p className="text-[13px] text-quiet">
                                        {item.body}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Panel>

                    <Panel
                        title="Your next visits"
                        className="max-lg:order-1"
                        bodyClassName="px-4 lg:px-5"
                    >
                        {visits.length === 0 && (
                            <p className="py-5 text-sm text-quiet">
                                No visits are coming up.
                            </p>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {visits.map((visit) => (
                                <li
                                    key={visit.key}
                                    className="flex items-center justify-between gap-4 py-3.5"
                                >
                                    <div className="min-w-0">
                                        <Link
                                            href={visit.url}
                                            className="font-semibold hover:underline"
                                        >
                                            {visit.client}
                                        </Link>
                                        <p className="text-[13px] text-quiet">
                                            {visit.when}
                                        </p>
                                    </div>
                                    <p className="shrink-0 text-[13px] text-quiet">
                                        {visit.kind}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>

            <ActionBar>
                <div className="flex gap-2">
                    <Link
                        href={bookSiteVisit()}
                        className={staffButton({
                            variant: 'outline',
                            size: 'bar',
                            className: 'px-2',
                        })}
                    >
                        <Calendar aria-hidden={true} className="size-4" />
                        Site visit
                    </Link>
                    <Link
                        href={newQuotation()}
                        className={staffButton({
                            size: 'bar',
                            className: 'px-2',
                        })}
                    >
                        <FilePenLine aria-hidden={true} className="size-4" />
                        Quotation
                    </Link>
                </div>
            </ActionBar>
        </>
    );
}

Home.layout = { breadcrumbs: [{ title: 'Home', href: home() }] };
