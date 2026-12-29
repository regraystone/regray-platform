import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeftRight, Link2, MessageCircleMore } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { askClass, list, MoveOwner } from '@/components/admin/reassign';
import { SearchField, useListFilters } from '@/components/admin/ui';
import { count } from '@/components/admin/loyalty';
import { ViewWindow } from '@/components/admin/view-window';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Options } from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { NoMenu, RowMenu, ViewButton } from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import {
    Badge,
    EmptyRow,
    labelClass,
    PageHead,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import TierCard from '@/components/tier-card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useWindows } from '@/hooks/use-windows';
import { cn } from '@/lib/utils';
import { clients as clientsPage } from '@/routes/admin';
import { link, separate } from '@/routes/admin/clients';
import { inbox } from '@/routes/staff';
import type { Option, Paging as PagingData } from '@/types/marketing';

/** The new account that looks like the client on file. */
type Match = {
    user_id: number;
    name: string;
    email: string;
    phone: string | null;
    same: ('phone' | 'email')[];
    added: string;
    inquiries: string[];
    has_chat: boolean;
    /** Whether linking opens a group chat. */
    opens_chat: boolean;
};

type ClientRow = {
    id: number;
    name: string;
    since: string;
    about: string;
    phone: string | null;
    email: string | null;
    has_account: boolean;
    owner: { id: number; name: string } | null;
    lead_id: number | null;
    /** The references of the ones still under way, and of them all. */
    open: string[];
    inquiries: string[];
    chat_id: number | null;
    points: number;
    tier: string | null;
    match: Match | null;
};

type Tab = 'all' | 'link' | 'none';

type Props = {
    filters: { q: string; tab: Tab; sort: string };
    sorts: Option[];
    counts: Record<Tab, number>;
    paging: PagingData;
    clients: ClientRow[];
    owners: { id: number; name: string }[];
};

type Opened = { client: ClientRow; window: 'view' | 'match' | 'move' };

const tabs: [Tab, string][] = [
    ['all', 'All clients'],
    ['link', 'Accounts to link'],
    ['none', 'No account yet'],
];

const columns: [string, string][] = [
    ['Client', 'w-[24%]'],
    ['Contact', 'w-[27%]'],
    ['Account', 'w-[21%]'],
    ['Inquiries', ''],
    ['Actions', 'w-[13%]'],
];

const account = (client: ClientRow) =>
    client.match
        ? ({ label: 'Account to link', tone: 'amber' } as const)
        : client.has_account
          ? ({ label: 'Has an account', tone: 'green' } as const)
          : ({ label: 'No account', tone: 'slate' } as const);

const inquiries = ({ open, inquiries }: ClientRow) =>
    open.length > 0
        ? `${open.length} open`
        : inquiries.length > 0
          ? 'None open'
          : 'None yet';

/** Everyone Regray works for, and linking a client on file to the account they made. */
export default function Clients({
    filters,
    sorts,
    counts,
    paging,
    clients,
    owners,
}: Props) {
    const { search, find, apply } = useListFilters(clientsPage().url, filters);
    const windows = useWindows<Opened>();
    const close = () => windows.close(false);
    const opened = windows.opened;

    return (
        <>
            <Head title="Client list" />
            <PageHead title="Client list">
                Every client on file, with or without an account.
            </PageHead>

            <div className="flex flex-col gap-4">
                <div
                    role="tablist"
                    aria-label="Clients"
                    className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:gap-0 lg:overflow-visible lg:border-b lg:border-neutral-200 lg:px-0"
                >
                    {tabs.map(([tab, label]) => (
                        <button
                            key={tab}
                            type="button"
                            role="tab"
                            aria-selected={filters.tab === tab}
                            onClick={() => apply({ tab })}
                            className={cn(
                                tabClass(filters.tab === tab),
                                'cursor-pointer',
                            )}
                        >
                            {label}
                            <TabCount count={counts[tab]} />
                        </button>
                    ))}
                </div>

                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <SearchField
                        id="client-search"
                        label="Search by name, email or phone"
                        value={search}
                        onChange={find}
                    />
                    <div className="flex items-center gap-2.5 lg:w-[260px]">
                        <label
                            htmlFor="sort"
                            className={cn(labelClass, 'whitespace-nowrap')}
                        >
                            Sort by
                        </label>
                        <div className="min-w-0 flex-1">
                            <Select
                                id="sort"
                                value={filters.sort}
                                onChange={(event) =>
                                    apply({ sort: event.target.value })
                                }
                            >
                                <Options options={sorts} />
                            </Select>
                        </div>
                    </div>
                </div>

                <section
                    id="clients"
                    aria-label="Clients"
                    className="scroll-mt-20 rounded-md border border-neutral-200"
                >
                    {clients.length === 0 ? (
                        <EmptyRow>
                            {filters.q
                                ? 'No client matches. Try another name, email or phone.'
                                : filters.tab === 'link'
                                  ? 'No account to link. A new account that matches a client on file shows up here.'
                                  : 'No clients here yet.'}
                        </EmptyRow>
                    ) : (
                        <>
                            <table className="hidden w-full table-fixed border-collapse lg:table">
                                <thead>
                                    <tr className="border-b border-neutral-200">
                                        {columns.map(([name, width]) => (
                                            <th
                                                key={name}
                                                scope="col"
                                                className={cn(
                                                    thClass,
                                                    'first:pl-5 last:pr-5 last:text-right',
                                                    width,
                                                )}
                                            >
                                                {name}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-200">
                                    {clients.map((client) => (
                                        <tr key={client.id}>
                                            <th
                                                scope="row"
                                                className="py-3 pr-3 pl-5 text-left"
                                            >
                                                <Two
                                                    text={client.name}
                                                    sub={client.about}
                                                />
                                            </th>
                                            <td className="p-3">
                                                <Two
                                                    text={
                                                        client.phone ??
                                                        'No phone'
                                                    }
                                                    sub={
                                                        client.email ??
                                                        'No email'
                                                    }
                                                />
                                            </td>
                                            <td className="p-3">
                                                <Badge {...account(client)} />
                                            </td>
                                            <td className="p-3">
                                                {inquiries(client)}
                                            </td>
                                            <td className="py-3 pr-5 pl-3">
                                                <div className="flex justify-end">
                                                    <ViewButton
                                                        name={client.name}
                                                        onClick={() =>
                                                            windows.open({
                                                                client,
                                                                window: 'view',
                                                            })
                                                        }
                                                    />
                                                    <Menu
                                                        client={client}
                                                        open={(window) =>
                                                            windows.open({
                                                                client,
                                                                window,
                                                            })
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <ul className="divide-y divide-neutral-200 lg:hidden">
                                {clients.map((client) => (
                                    <li
                                        key={client.id}
                                        className="flex items-start pr-1"
                                    >
                                        <button
                                            type="button"
                                            onClick={() =>
                                                windows.open({
                                                    client,
                                                    window: 'view',
                                                })
                                            }
                                            className="min-w-0 flex-1 cursor-pointer py-3.5 pl-4 text-left outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset"
                                        >
                                            <Two
                                                text={client.name}
                                                sub={client.about}
                                            />
                                            <span className="block text-[13px] text-quiet">
                                                {client.phone ?? 'No phone'}
                                                {client.open.length > 0 &&
                                                    `, ${client.open.length} open`}
                                            </span>
                                            <span className="mt-2 block">
                                                <Badge {...account(client)} />
                                            </span>
                                        </button>
                                        <Menu
                                            client={client}
                                            open={(window) =>
                                                windows.open({ client, window })
                                            }
                                        />
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </section>
                <div className="-mt-4 lg:[&>nav]:px-0">
                    <Paging paging={paging} list="clients" />
                </div>
            </div>

            {opened?.window === 'view' && (
                <ViewWindow
                    title={opened.client.name}
                    description={`Client since ${opened.client.since}`}
                    onClose={close}
                    rows={[
                        ['Cell phone', opened.client.phone ?? 'None'],
                        ['Email', opened.client.email ?? 'None'],
                        [
                            'Account',
                            opened.client.match
                                ? 'None yet, one matches'
                                : opened.client.has_account
                                  ? 'Has an account'
                                  : 'None yet',
                        ],
                        [
                            'Lead owner',
                            opened.client.owner?.name ?? 'Nobody yet',
                        ],
                        [
                            'Open inquiries',
                            opened.client.open.join(', ') || 'None',
                        ],
                        [
                            'Loyalty',
                            <span
                                key="loyalty"
                                className="inline-flex items-center gap-3"
                            >
                                {opened.client.points === 0
                                    ? 'No points yet'
                                    : `${count(opened.client.points)} points`}
                                {opened.client.tier && (
                                    <TierCard tier={opened.client.tier} />
                                )}
                            </span>,
                        ],
                    ]}
                />
            )}
            {opened?.window === 'match' && opened.client.match && (
                <LinkAccount
                    client={opened.client}
                    match={opened.client.match}
                    onClose={close}
                />
            )}
            {opened?.window === 'move' &&
                opened.client.owner &&
                opened.client.lead_id !== null && (
                    <MoveOwner
                        word="client"
                        leadId={opened.client.lead_id}
                        client={opened.client.name}
                        owner={opened.client.owner}
                        references={opened.client.open}
                        owners={owners}
                        onClose={close}
                    />
                )}
        </>
    );
}

function Two({ text, sub }: { text: string; sub: string }) {
    return (
        <>
            <span className="block truncate font-semibold">{text}</span>
            <span className="block truncate text-[13px] font-normal text-quiet">
                {sub}
            </span>
        </>
    );
}

function Menu({
    client,
    open,
}: {
    client: ClientRow;
    open: (window: Opened['window']) => void;
}) {
    if (!client.match && client.chat_id === null && !client.owner) {
        return <NoMenu />;
    }

    return (
        <RowMenu name={client.name}>
            {client.match && (
                <DropdownMenuItem onSelect={() => open('match')}>
                    <Link2 aria-hidden={true} /> Check the matching account
                </DropdownMenuItem>
            )}
            {client.chat_id !== null && (
                <DropdownMenuItem asChild>
                    <Link href={inbox({ query: { chat: client.chat_id } })}>
                        <MessageCircleMore aria-hidden={true} /> Open chat
                    </Link>
                </DropdownMenuItem>
            )}
            {client.owner && (
                <DropdownMenuItem onSelect={() => open('move')}>
                    <ArrowLeftRight aria-hidden={true} /> Move to another owner
                </DropdownMenuItem>
            )}
        </RowMenu>
    );
}

/** The client on file beside the new account, to link them or keep them apart. */
function LinkAccount({
    client,
    match,
    onClose,
}: {
    client: ClientRow;
    match: Match;
    onClose: () => void;
}) {
    const [asks, setAsks] = useState<'link' | 'separate' | null>(null);
    const [busy, setBusy] = useState(false);
    const to = { client: client.id, user: match.user_id };
    const name = match.name.split(' ')[0];
    const send = (action: { url: string }) =>
        router.post(
            action.url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => {
                    setBusy(false);
                    onClose();
                },
            },
        );

    if (asks === 'link') {
        return (
            <FormDialog
                className={askClass}
                title={`Link this account to ${client.name}?`}
                confirm="Link account"
                back="Cancel"
                processing={busy}
                onOpenChange={onClose}
                onBack={() => setAsks(null)}
                onSubmit={() => send(link(to))}
            >
                <WhatHappens
                    items={[
                        `${name} sees ${list(client.inquiries) || 'what is on file'} when signed in.`,
                        ...(match.opens_chat
                            ? [
                                  `${client.inquiries.length === 1 ? 'Its' : 'The'} group chat opens for ${name}, the sales person and the draftsman.`,
                              ]
                            : []),
                        ...(client.owner
                            ? [`${client.owner.name} is told.`]
                            : []),
                    ]}
                />
            </FormDialog>
        );
    }

    const rows: [string, ReactNode, ReactNode][] = [
        ['Name', client.name, match.name],
        [
            'Email',
            client.email ?? 'None',
            match.same.includes('email') ? (
                <Badge label="Same, verified" tone="green" />
            ) : (
                match.email
            ),
        ],
        [
            'Phone',
            client.phone ?? 'None',
            match.same.includes('phone') ? (
                <Badge label="Same" tone="green" />
            ) : (
                (match.phone ?? 'None')
            ),
        ],
        ['Added', client.since, match.added],
        [
            'Holds',
            client.inquiries.join(', ') || 'Nothing yet',
            [
                ...match.inquiries,
                ...(match.has_chat ? ['a chat with Marketing'] : []),
            ].join(', ') || 'Nothing yet',
        ],
    ];

    return (
        <>
            <FormDialog
                className="sm:max-w-[712px]"
                title={`Is this the same ${client.name}?`}
                description="A new account matches a client on file"
                confirm="Link account"
                back="Cancel"
                another={{
                    label: 'Not the same person',
                    onClick: () => setAsks('separate'),
                }}
                processing={busy}
                onOpenChange={onClose}
                onSubmit={() => setAsks('link')}
            >
                <div className="rounded-md border border-neutral-200">
                    <table className="w-full table-fixed border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                <td className="w-[22%] max-sm:w-[24%]" />
                                <th scope="col" className={thClass}>
                                    Client on file
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'sm:pr-5')}
                                >
                                    New account
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {rows.map(([label, file, made]) => (
                                <tr key={label}>
                                    <th
                                        scope="row"
                                        className="py-3 pr-1 pl-3 font-semibold sm:pl-5"
                                    >
                                        {label}
                                    </th>
                                    <td className="p-3 break-words">{file}</td>
                                    <td className="p-3 break-words sm:pr-5">
                                        {made}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </FormDialog>
            <ConfirmDialog
                open={asks === 'separate'}
                tone="solid"
                title={`Is this another ${client.name}?`}
                description="The two stay separate, and this match is not shown again."
                confirm="Keep separate"
                onClose={() => setAsks(null)}
                onConfirm={() => send(separate(to))}
            />
        </>
    );
}

Clients.layout = {
    breadcrumbs: [{ title: 'Client list', href: clientsPage() }],
};
