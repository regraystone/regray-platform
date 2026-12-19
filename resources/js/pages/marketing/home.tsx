import { Head, Link } from '@inertiajs/react';
import {
    Calendar,
    FilePlus,
    MessageCircleMore,
    UserRoundCheck,
} from 'lucide-react';
import { ClaimButton } from '@/components/staff/claim-button';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    Panel,
    staffButton,
} from '@/components/staff/ui';
import { home, leads } from '@/routes/marketing';
import { create } from '@/routes/marketing/inquiries';
import { inbox } from '@/routes/staff';
import type { UnclaimedLead } from '@/types/marketing';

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
    unclaimed: UnclaimedLead[];
    visits: {
        id: number;
        client: string;
        when: string;
        sales: string | null;
        status: string;
    }[];
    month: { open: number; qualified: number; lost: number };
    unread: { count: number; from: string[] };
};

const icons: Record<string, typeof Calendar> = {
    assign: Calendar,
    create: FilePlus,
};

const list = new Intl.ListFormat('en', { type: 'conjunction' });

export default function Home({
    greeting,
    today,
    waiting,
    unclaimed,
    visits,
    month,
    unread,
    auth,
}: Props & { auth: { user: { name: string } } }) {
    const record = (
        <>
            <FilePlus aria-hidden={true} className="size-4" />
            Record an inquiry
        </>
    );

    return (
        <>
            <Head title="Home" />
            <PageHead
                title={`${greeting}, ${auth.user.name.split(' ')[0]}`}
                action={
                    <Link href={create()} className={staffButton()}>
                        {record}
                    </Link>
                }
            >
                {today}
            </PageHead>

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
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
                                Nothing is waiting. Claim a lead below to start.
                            </EmptyRow>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {waiting.map((item) => {
                                const Icon = icons[item.kind] ?? UserRoundCheck;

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
                                                <p className="text-[13px] text-quiet">
                                                    {item.body}
                                                </p>
                                            </div>
                                        </div>
                                        <Link
                                            href={item.url}
                                            className={staffButton({
                                                variant:
                                                    item.kind === 'assign'
                                                        ? 'solid'
                                                        : 'outline',
                                                size: 'tap',
                                                className:
                                                    'shrink-0 self-start lg:self-center',
                                            })}
                                        >
                                            {item.action}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </Panel>

                    <Panel
                        title="Unclaimed leads"
                        aside={
                            <span className="hidden lg:inline">
                                The first to claim becomes the lead owner
                            </span>
                        }
                    >
                        {unclaimed.length === 0 && (
                            <EmptyRow>Every lead has an owner.</EmptyRow>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {unclaimed.map((lead) => (
                                <li
                                    key={lead.id}
                                    className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2.5 p-4 lg:grid-cols-[minmax(0,1fr)_auto_auto] lg:items-center lg:px-5 lg:py-3.5"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            {lead.name}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {lead.source === 'showroom'
                                                ? lead.detail
                                                : `${lead.label}. ${lead.detail}`}
                                        </p>
                                    </div>
                                    <p className="text-[13px] text-quiet">
                                        {lead.since}
                                    </p>
                                    <ClaimButton
                                        leadId={lead.id}
                                        name={lead.name}
                                        variant="outline"
                                        size="tap"
                                        className="col-span-2 lg:col-span-1"
                                    />
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>

                <div className="flex flex-col gap-6 lg:w-[360px] lg:shrink-0">
                    <Panel
                        title="Next showroom visits"
                        bodyClassName="px-4 lg:px-5 lg:py-2"
                    >
                        {visits.length === 0 && (
                            <p className="py-4 text-sm text-quiet">
                                No visits coming up.
                            </p>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {visits.map((visit) => (
                                <li
                                    key={visit.id}
                                    className="flex items-center justify-between gap-3 py-3"
                                >
                                    <div>
                                        <p className="font-semibold">
                                            {visit.client}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {visit.when}
                                        </p>
                                    </div>
                                    {visit.status === 'pending' ? (
                                        <Badge
                                            label="No sales person"
                                            tone="amber"
                                        />
                                    ) : (
                                        <p className="text-right text-[13px] text-quiet">
                                            {visit.status === 'awaiting_sales'
                                                ? `Waiting for ${visit.sales?.split(' ')[0]}`
                                                : visit.sales}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Panel>

                    <Panel
                        title="Your leads this month"
                        bodyClassName="p-4 lg:p-5"
                    >
                        <dl className="grid grid-cols-3 gap-4">
                            {[
                                ['Still open', month.open],
                                ['Qualified', month.qualified],
                                ['Lost', month.lost],
                            ].map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex flex-col-reverse"
                                >
                                    <dt className="text-[13px] text-quiet">
                                        {label}
                                    </dt>
                                    <dd className="font-display text-[28px] leading-tight font-semibold tracking-[-0.04em]">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <Link
                            href={leads()}
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                                className: 'mt-4 lg:min-h-10',
                            })}
                        >
                            View leads
                        </Link>
                    </Panel>

                    {unread.count > 0 && (
                        <section
                            aria-label="Unread messages"
                            className="rounded-md border border-slate-200 bg-slate-100 p-4 text-slate-700"
                        >
                            <div className="flex items-center gap-3">
                                <MessageCircleMore
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <p>
                                    <strong>
                                        {unread.count} unread{' '}
                                        {unread.count === 1
                                            ? 'message'
                                            : 'messages'}
                                    </strong>
                                    {unread.from.length > 0 &&
                                        ` from ${list.format(unread.from)}.`}
                                </p>
                            </div>
                            <Link
                                href={inbox()}
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'tap',
                                    className: 'mt-3 lg:min-h-10',
                                })}
                            >
                                Open inbox
                            </Link>
                        </section>
                    )}
                </div>
            </div>

            <ActionBar>
                <Link href={create()} className={staffButton({ size: 'bar' })}>
                    {record}
                </Link>
            </ActionBar>
        </>
    );
}

Home.layout = { breadcrumbs: [{ title: 'Home', href: home() }] };
