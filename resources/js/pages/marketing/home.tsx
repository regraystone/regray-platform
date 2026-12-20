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
    labelClass,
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
    leadsToday: {
        claimed: number;
        qualified: number;
        lost: number;
        open: number;
    };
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
    leadsToday,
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

            <section
                aria-labelledby="leads-today"
                className="mb-6 flex flex-col gap-3 lg:gap-3.5"
            >
                <div className="flex items-center justify-between gap-3">
                    <h2
                        id="leads-today"
                        className="text-lg font-semibold tracking-[-0.02em]"
                    >
                        Your leads today
                    </h2>
                    <Link
                        href={leads()}
                        className="inline-flex min-h-11 items-center rounded-md px-1 text-xs font-bold tracking-[0.08em] uppercase hover:bg-neutral-100 lg:px-3"
                    >
                        View leads
                    </Link>
                </div>
                <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                    {(
                        [
                            [
                                'Claimed today',
                                leadsToday.claimed,
                                'New leads you claimed',
                            ],
                            [
                                'Qualified today',
                                leadsToday.qualified,
                                'Given a sales person and draftsman',
                            ],
                            [
                                'Lost today',
                                leadsToday.lost,
                                'Marked as lost, with a reason',
                            ],
                            [
                                'Still open',
                                leadsToday.open,
                                'Your leads waiting for a decision',
                            ],
                        ] as const
                    ).map(([label, value, note]) => (
                        <div
                            key={label}
                            className="flex flex-col gap-1 rounded-md border border-neutral-200 px-4 py-3.5 lg:gap-1.5 lg:px-5 lg:py-[18px]"
                        >
                            <dt className={labelClass}>{label}</dt>
                            <dd className="font-display text-[30px] leading-[1.1] font-semibold tracking-[-0.04em] lg:text-[34px]">
                                {value}
                            </dd>
                            <dd className="text-[13px]/[18px] text-quiet">
                                {note}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>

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
