import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Download, Search, SlidersHorizontal } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Details } from '@/components/staff/details';
import {
    ViewButton,
    ViewDialog,
    ViewSection,
} from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import {
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
    staffButton,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { auditLog } from '@/routes/owner';
import { exportMethod } from '@/routes/owner/audit-log';
import { show } from '@/routes/owner/inquiries';
import type { Option } from '@/types/marketing';
import type { AuditEntry } from '@/types/owner';

type Filters = {
    q: string;
    history: string | null;
    person: string | null;
    from: string | null;
    to: string | null;
};

type Props = {
    filters: Filters;
    histories: Record<string, string>;
    people: Option[];
    total: number;
    page: number;
    /** The number of the first entry shown. */
    first: number;
    pages: number;
    entries: AuditEntry[];
};

const none: Filters = {
    q: '',
    history: null,
    person: null,
    from: null,
    to: null,
};

/** Only the filters in use go in the address. */
const queryOf = (filters: Filters) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value),
    ) as Record<string, string>;

export default function AuditLog({
    filters,
    histories,
    people,
    total,
    page,
    first,
    pages,
    entries,
}: Props) {
    const [search, setSearch] = useState(filters.q);
    const [showsFilters, setShowsFilters] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const visit = (next: Filters) => {
        clearTimeout(timer.current);
        router.get(
            auditLog({ query: queryOf(next) }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const filter = (changes: Partial<Filters>) =>
        visit({ ...filters, q: search, ...changes });
    const find = (q: string) => {
        setSearch(q);
        clearTimeout(timer.current);
        timer.current = setTimeout(() => filter({ q }), 300);
    };
    const clear = () => {
        setSearch('');
        visit(none);
    };

    const exportUrl = exportMethod({ query: queryOf(filters) }).url;
    const goTo = (to: number) =>
        auditLog({ query: { ...queryOf(filters), page: to } });

    return (
        <>
            <Head title="Audit log" />
            <PageHead
                title="Audit log"
                action={
                    <a
                        href={exportUrl}
                        download
                        className={staffButton({ variant: 'outline' })}
                    >
                        <Download aria-hidden={true} className="size-4" />
                        Export to Excel
                    </a>
                }
            >
                Every change in the system. Nobody can edit or delete an entry,
                including the Administrator.
            </PageHead>

            <div className="flex gap-2 lg:hidden">
                <div className="relative flex-1">
                    <Search
                        aria-hidden={true}
                        className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                    />
                    <input
                        type="search"
                        value={search}
                        placeholder="Inquiry or client"
                        aria-label="Inquiry or client"
                        onChange={(event) => find(event.target.value)}
                        className={cn(inputClass, 'pl-10')}
                    />
                </div>
                <StaffButton
                    variant="outline"
                    size="tap"
                    aria-label="Filters"
                    aria-expanded={showsFilters}
                    onClick={() => setShowsFilters(!showsFilters)}
                >
                    <SlidersHorizontal aria-hidden={true} className="size-4" />
                </StaffButton>
                <a
                    href={exportUrl}
                    download
                    aria-label="Export to Excel"
                    className={staffButton({ variant: 'outline', size: 'tap' })}
                >
                    <Download aria-hidden={true} className="size-4" />
                </a>
            </div>

            <div
                role="group"
                aria-label="Which history"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 max-lg:order-1 lg:mx-0 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {[['', 'All'], ...Object.entries(histories)].map(
                    ([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={(filters.history ?? '') === value}
                            onClick={() => filter({ history: value || null })}
                            className={cn(
                                'cursor-pointer',
                                tabClass((filters.history ?? '') === value),
                            )}
                        >
                            {label}
                        </button>
                    ),
                )}
            </div>

            <div
                className={cn(
                    'grid-cols-2 gap-3 lg:my-6 lg:grid lg:grid-cols-[1.5fr_1fr_1fr_1fr_auto] lg:items-end',
                    showsFilters ? 'grid' : 'hidden',
                )}
            >
                <Field
                    id="audit-search"
                    label="Inquiry or client"
                    className="hidden lg:flex"
                >
                    <input
                        id="audit-search"
                        type="search"
                        value={search}
                        onChange={(event) => find(event.target.value)}
                        className={inputClass}
                    />
                </Field>
                <Field
                    id="audit-person"
                    label="Person"
                    className="max-lg:col-span-2"
                >
                    <Select
                        id="audit-person"
                        value={filters.person ?? ''}
                        onChange={(event) =>
                            filter({ person: event.target.value || null })
                        }
                    >
                        <option value="">Everyone</option>
                        {people.map((person) => (
                            <option key={person.value} value={person.value}>
                                {person.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field id="audit-from" label="From">
                    <input
                        id="audit-from"
                        type="date"
                        max={filters.to ?? undefined}
                        value={filters.from ?? ''}
                        onChange={(event) =>
                            filter({ from: event.target.value || null })
                        }
                        className={inputClass}
                    />
                </Field>
                <Field id="audit-to" label="To">
                    <input
                        id="audit-to"
                        type="date"
                        min={filters.from ?? undefined}
                        value={filters.to ?? ''}
                        onChange={(event) =>
                            filter({ to: event.target.value || null })
                        }
                        className={inputClass}
                    />
                </Field>
                <StaffButton
                    variant="outline"
                    className="max-lg:col-span-2"
                    onClick={clear}
                >
                    Clear
                </StaffButton>
            </div>

            {entries.length === 0 ? (
                <div className="order-2 rounded-md border border-neutral-200">
                    <EmptyRow>
                        No entry matches. Try other dates or another filter.
                    </EmptyRow>
                </div>
            ) : (
                <EntryTable entries={entries} />
            )}
            <DayLists entries={entries} />

            {total > 0 && (
                <nav
                    aria-label="Pages"
                    className="order-3 flex flex-wrap items-center justify-between gap-3 lg:mt-6"
                >
                    <p className="text-[13px] text-quiet">
                        {first} to {first + entries.length - 1} of {total}{' '}
                        {total === 1 ? 'entry' : 'entries'}
                    </p>
                    <div className="flex gap-2">
                        <PageLink to={goTo(page - 1)} isOn={page > 1}>
                            Newer
                        </PageLink>
                        <PageLink to={goTo(page + 1)} isOn={page < pages}>
                            Older
                        </PageLink>
                    </div>
                </nav>
            )}
        </>
    );
}

function PageLink({
    to,
    isOn,
    children,
}: {
    to: ReturnType<typeof auditLog>;
    isOn: boolean;
    children: string;
}) {
    const className = staffButton({ variant: 'outline', size: 'tap' });

    return isOn ? (
        <Link href={to} className={className}>
            {children}
        </Link>
    ) : (
        <button type="button" disabled className={className}>
            {children}
        </button>
    );
}

/** What it was and what it is, or the detail of what happened. */
function Change({ entry }: { entry: AuditEntry }) {
    if (!entry.to) {
        return entry.detail ? (
            <p className="text-[13px] break-words text-quiet">{entry.detail}</p>
        ) : null;
    }

    return (
        <p className="flex flex-wrap items-center gap-x-2 text-[13px]">
            <OldToNew old={entry.from} now={entry.to} />
        </p>
    );
}

function OldToNew({ old, now }: { old: string | null; now: string | null }) {
    return (
        <>
            {old && (
                <span className="min-w-0 break-words text-quiet">{old}</span>
            )}
            {old && (
                <ArrowRight
                    role="img"
                    aria-label="changed to"
                    className="size-3.5 shrink-0"
                />
            )}
            <strong className="min-w-0 break-words">{now ?? 'None'}</strong>
        </>
    );
}

function EntryTable({ entries }: { entries: AuditEntry[] }) {
    return (
        <div className="hidden overflow-hidden rounded-md border border-neutral-200 lg:block">
            <table className="w-full table-fixed border-collapse">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[11%]')}>
                            When
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[17%]')}>
                            Who
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[14%]')}>
                            History
                        </th>
                        <th scope="col" className={thClass}>
                            What changed
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[14%]')}>
                            Inquiry
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'w-[9%] text-right')}
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {entries.map((entry) => (
                        <tr key={entry.id}>
                            <td className="p-3">
                                <p className="text-sm font-semibold">
                                    {entry.time}
                                </p>
                                <p className="text-[13px] text-quiet">
                                    {entry.day}
                                </p>
                            </td>
                            <td className="p-3">
                                <p className="text-sm font-semibold break-words">
                                    {entry.who}
                                </p>
                                <p className="text-[13px] text-quiet">
                                    {entry.role}
                                </p>
                            </td>
                            <td className="p-3">
                                <Badge {...entry.kind} />
                            </td>
                            <td className="p-3">
                                <p className="text-sm break-words">
                                    {entry.title}
                                </p>
                                <Change entry={entry} />
                            </td>
                            <td className="p-3 text-sm break-words">
                                {entry.about}
                            </td>
                            <td className="p-3">
                                <div className="flex justify-end">
                                    <ViewEntry entry={entry} />
                                </div>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function ViewEntry({ entry }: { entry: AuditEntry }) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <>
            <ViewButton
                name={`${entry.title}, ${entry.day} at ${entry.time}`}
                onClick={() => setIsOpen(true)}
            />
            <ViewDialog
                open={isOpen}
                onOpenChange={setIsOpen}
                title={entry.title}
                badge={<Badge {...entry.kind} />}
                description={`${entry.date} at ${entry.time}`}
                footer={
                    <>
                        <StaffButton
                            variant="outline"
                            onClick={() => setIsOpen(false)}
                        >
                            Close
                        </StaffButton>
                        {entry.reference && (
                            <Link
                                href={show(entry.reference)}
                                className={staffButton()}
                            >
                                Open inquiry
                            </Link>
                        )}
                    </>
                }
            >
                <Details
                    rows={[
                        [entry.reference ? 'Inquiry' : 'Client', entry.about],
                        ['By', entry.who],
                        ['Role', entry.role],
                        ['Date', entry.date],
                        ['Time', entry.exact],
                        ['IP address', entry.ip],
                    ]}
                />
                {entry.detail && (
                    <ViewSection title="Details">
                        <p className="break-words whitespace-pre-line">
                            {entry.detail}
                        </p>
                    </ViewSection>
                )}
                <Values entry={entry} />
            </ViewDialog>
        </>
    );
}

/** Each value that changed, and the reason that was given. */
function Values({ entry }: { entry: AuditEntry }) {
    // Some entries only name what changed, as the values are private.
    const values = entry.values.filter(
        (value) => value.old !== null || value.new !== null,
    );

    return (
        <>
            {values.length > 0 && (
                <dl className="flex flex-col gap-3 border-t border-neutral-200 pt-4">
                    {values.map((value) => (
                        <div key={value.label}>
                            <dt className="text-sm font-semibold">
                                {value.label}
                            </dt>
                            <dd className="flex flex-wrap items-center gap-x-2 text-[13px] whitespace-pre-line">
                                <OldToNew old={value.old} now={value.new} />
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
            {entry.reason && (
                <div className="rounded-md bg-neutral-100 p-4">
                    <p className="text-sm font-semibold">Reason</p>
                    <p className="mt-1 text-[13px] break-words whitespace-pre-line text-quiet">
                        {entry.reason}
                    </p>
                </div>
            )}
        </>
    );
}

/** On a phone: the entries of each day, opened with a tap. */
function DayLists({ entries }: { entries: AuditEntry[] }) {
    const days = entries.reduce<AuditEntry[][]>((groups, entry) => {
        const last = groups.at(-1);

        return last?.[0].date === entry.date
            ? [...groups.slice(0, -1), [...last, entry]]
            : [...groups, [entry]];
    }, []);

    return days.map((day) => (
        <section key={day[0].date} className="order-2 lg:hidden">
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-lg font-semibold tracking-[-0.02em]">
                    {day[0].heading}
                </h2>
                <span className="text-[13px] text-quiet">{day[0].day}</span>
            </div>
            <div className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
                {day.map((entry) => (
                    <details key={entry.id} className="group">
                        <summary className="cursor-pointer list-none p-4 [&::-webkit-details-marker]:hidden">
                            <div className="mb-2 flex items-center justify-between">
                                <Badge {...entry.kind} />
                                <span className="text-[13px] text-quiet">
                                    {entry.time}
                                </span>
                            </div>
                            <p className="font-semibold break-words">
                                {entry.title}
                            </p>
                            <Change entry={entry} />
                            <p className="mt-0.5 text-[13px] text-quiet">
                                {[`${entry.who}, ${entry.role}`, entry.about]
                                    .filter(Boolean)
                                    .join('. ')}
                            </p>
                        </summary>
                        <div className="flex flex-col gap-4 px-4 pb-4">
                            <Details
                                rows={[
                                    ['Time', entry.exact],
                                    ['IP address', entry.ip],
                                ]}
                            />
                            <Values entry={entry} />
                            {entry.reference && (
                                <Link
                                    href={show(entry.reference)}
                                    className={staffButton({
                                        variant: 'outline',
                                        size: 'tap',
                                    })}
                                >
                                    Open inquiry
                                </Link>
                            )}
                        </div>
                    </details>
                ))}
            </div>
        </section>
    ));
}

AuditLog.layout = {
    breadcrumbs: [{ title: 'Audit log', href: auditLog() }],
};
