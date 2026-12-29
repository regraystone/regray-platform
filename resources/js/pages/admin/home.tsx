import { Head, Link } from '@inertiajs/react';
import { Link2, Stamp, Tag, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { firstName } from '@/components/admin/ui';
import {
    Badge,
    EmptyRow,
    labelClass,
    PageHead,
    Panel,
    staffButton,
} from '@/components/staff/ui';
import { health as healthPage, home } from '@/routes/admin';
import { reports } from '@/routes/owner';
import type { StatusBadge } from '@/types/marketing';

type Props = {
    greeting: string;
    today: string;
    figures: {
        approvals: number;
        /** "2 weeks" */
        oldest: string | null;
        inquiries: number;
        accounts: number;
        signed_in: number | null;
    };
    waiting: {
        key: string;
        title: string;
        body: string;
        action: string;
        url: string;
    }[];
    longest: { key: string; title: string; body: string; url: string }[];
    health: {
        parts: {
            key: string;
            name: string;
            badge: StatusBadge;
            checked: string | null;
        }[];
        backup: {
            last: string | null;
            problem: string | null;
            running: boolean;
        };
    };
    closed: { id: number; name: string; date: string }[];
};

const icons: Record<string, LucideIcon> = {
    approvals: Stamp,
    clients: Link2,
    failed: TriangleAlert,
    prices: Tag,
};

function backupBadge({ last, problem, running }: Props['health']['backup']) {
    if (running) {
        return <Badge label="Running" tone="slate" />;
    }

    if (problem) {
        return <Badge label="Not working" tone="rose" />;
    }

    return last ? (
        <Badge label="Done" tone="green" />
    ) : (
        <Badge label="None yet" tone="slate" />
    );
}

/** The Administrator's first page: what needs them now. */
export default function Home({
    greeting,
    today,
    figures,
    waiting,
    longest,
    health,
    closed,
    auth,
}: Props & { auth: { user: { name: string } } }) {
    return (
        <>
            <Head title="Home" />
            <PageHead title={`${greeting}, ${firstName(auth.user.name)}`}>
                {today}
            </PageHead>

            <section
                aria-labelledby="today"
                className="mb-6 flex flex-col gap-3 lg:gap-3.5"
            >
                <div className="flex items-center justify-between gap-3">
                    <h2
                        id="today"
                        className="text-lg font-semibold tracking-[-0.02em]"
                    >
                        Regray today
                    </h2>
                    <Link
                        href={reports()}
                        className="inline-flex min-h-11 items-center rounded-md px-1 text-xs font-bold tracking-[0.08em] uppercase hover:bg-neutral-100 lg:px-3"
                    >
                        View reports
                    </Link>
                </div>
                <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                    {(
                        [
                            [
                                'Waiting for a yes',
                                figures.approvals,
                                figures.oldest
                                    ? `The oldest has waited ${figures.oldest}`
                                    : 'Nothing is waiting',
                            ],
                            [
                                'Open inquiries',
                                figures.inquiries,
                                'Across every team',
                            ],
                            [
                                'Staff accounts',
                                figures.accounts,
                                'People who can sign in',
                            ],
                            [
                                'Signed in now',
                                figures.signed_in ?? 'Not kept',
                                'Staff and clients',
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
                            waiting.length > 0 &&
                            `${waiting.length} ${waiting.length === 1 ? 'thing' : 'things'} to do`
                        }
                    >
                        {waiting.length === 0 && (
                            <EmptyRow>Nothing is waiting for you.</EmptyRow>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {waiting.map((item) => {
                                const Icon = icons[item.key];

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
                                                    item.key === 'approvals'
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

                    {longest.length > 0 && (
                        <Panel
                            title="Waiting the longest"
                            aside={
                                <span className="hidden lg:inline">
                                    Anyone who may give the yes can answer
                                </span>
                            }
                        >
                            <ul className="divide-y divide-neutral-200">
                                {longest.map((item) => (
                                    <li
                                        key={item.key}
                                        className="flex items-center justify-between gap-4 p-4 lg:px-5"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-semibold">
                                                {item.title}
                                            </p>
                                            <p className="text-[13px] text-quiet">
                                                {item.body}
                                            </p>
                                        </div>
                                        <Link
                                            href={item.url}
                                            aria-label={`Open ${item.title}`}
                                            className={staffButton({
                                                variant: 'outline',
                                                size: 'tap',
                                                className: 'shrink-0',
                                            })}
                                        >
                                            Open
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </div>

                <div className="flex flex-col gap-6 lg:w-[360px] lg:shrink-0">
                    <Panel
                        title="System health"
                        bodyClassName="px-4 lg:px-5 lg:pt-2 pb-4"
                    >
                        <ul className="divide-y divide-neutral-200">
                            {health.parts.map((part) => (
                                <SideRow
                                    key={part.key}
                                    title={part.name}
                                    note={
                                        part.checked
                                            ? `Checked ${part.checked}`
                                            : 'Not checked yet'
                                    }
                                >
                                    <Badge {...part.badge} />
                                </SideRow>
                            ))}
                            <SideRow
                                title="Last backup"
                                note={
                                    health.backup.last ?? 'No backup was made'
                                }
                            >
                                {backupBadge(health.backup)}
                            </SideRow>
                        </ul>
                        <Link
                            href={healthPage()}
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                                className: 'mt-1',
                            })}
                        >
                            Open system health
                        </Link>
                    </Panel>

                    <Panel
                        title="Closed days"
                        bodyClassName="px-4 lg:px-5 lg:py-2"
                    >
                        {closed.length === 0 && (
                            <p className="py-4 text-sm text-quiet">
                                No closed days coming up.
                            </p>
                        )}
                        <ul className="divide-y divide-neutral-200">
                            {closed.map((day) => (
                                <SideRow
                                    key={day.id}
                                    title={day.name}
                                    note={day.date}
                                />
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>
        </>
    );
}

function SideRow({
    title,
    note,
    children,
}: {
    title: string;
    note: string;
    children?: React.ReactNode;
}) {
    return (
        <li className="flex items-center justify-between gap-3 py-3">
            <div>
                <p className="font-semibold">{title}</p>
                <p className="text-[13px] text-quiet">{note}</p>
            </div>
            {children}
        </li>
    );
}

Home.layout = { breadcrumbs: [{ title: 'Home', href: home() }] };
