import { Head, Link, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { ArrowDownUp, Coins, Gift, List, Pencil, Users } from 'lucide-react';
import { useState } from 'react';
import {
    CatalogTable,
    FilterSelect,
    ListToolbar,
} from '@/components/admin/catalog/list-parts';
import { TextAreaField, TextField } from '@/components/admin/catalog/fields';
import {
    count,
    loyaltyCrumbs,
    pesos,
    signed,
} from '@/components/admin/loyalty';
import type { PointsEntry, PointsRules } from '@/components/admin/loyalty';
import { ListFoot } from '@/components/admin/data-list';
import { firstName, useListFilters } from '@/components/admin/ui';
import { Figure } from '@/components/staff/figure';
import { RowMenu, ViewButton } from '@/components/staff/row-actions';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { ViewWindow } from '@/components/admin/view-window';
import { Badge, PageHead, staffButton } from '@/components/staff/ui';
import TierCard from '@/components/tier-card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { history, points as pointsPage } from '@/routes/admin/loyalty';
import { open } from '@/routes/admin/loyalty/points';
import type { Option, Paging as PagingData } from '@/types/catalog';

type ClientPoints = {
    id: number;
    name: string;
    contact: string | null;
    tier: string | null;
    lifetime: string;
    next: { name: string; more: string } | null;
    points: number;
    worth: string;
    status: 'ready' | 'adding' | 'none';
    /** Opening points are entered once. */
    can_open: boolean;
    latest: PointsEntry[];
};

type Props = {
    filters: { q: string; tier: string | null; sort: string | null };
    tiers: Option[];
    figures: {
        points: number;
        worth: string;
        ready: number;
        earned: number;
        earned_orders: number;
        used: number;
        used_orders: number;
    };
    rules: PointsRules;
    paging: PagingData;
    clients: ClientPoints[];
};

const orders = (number: number, verb: string) =>
    number === 0
        ? `No order ${verb} points`
        : `From ${number} finished ${number === 1 ? 'order' : 'orders'}`;

export default function ClientPointsPage({
    filters,
    tiers,
    figures,
    rules,
    paging,
    clients,
}: Props) {
    const { search, find, apply } = useListFilters(pointsPage().url, filters);
    const [viewed, setViewed] = useState<ClientPoints | null>(null);
    const [opening, setOpening] = useState<ClientPoints | null>(null);
    const statuses = {
        ready: { label: 'Ready to use', tone: 'green' },
        adding: { label: `Below ${count(rules.minimum)}`, tone: 'amber' },
        none: { label: 'No points', tone: 'slate' },
    } as const;

    return (
        <>
            <Head title="Client points" />
            <PageHead title="Client points">
                What each client has earned and not used yet. Points are used by
                themselves on the next order.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5">
                <div className="grid grid-cols-2 gap-3 lg:mb-2 lg:grid-cols-4 lg:gap-4">
                    <Figure
                        title="Points not used yet"
                        icon={Coins}
                        value={count(figures.points)}
                    >
                        Worth {figures.worth}
                    </Figure>
                    <Figure
                        title="Ready to use"
                        icon={Users}
                        value={count(figures.ready)}
                    >
                        Clients with {count(rules.minimum)} points or more
                    </Figure>
                    <Figure
                        title="Earned this month"
                        icon={Gift}
                        value={count(figures.earned)}
                    >
                        {orders(figures.earned_orders, 'earned')}
                    </Figure>
                    <Figure
                        title="Used this month"
                        icon={ArrowDownUp}
                        value={count(figures.used)}
                    >
                        {orders(figures.used_orders, 'used')}
                    </Figure>
                </div>

                <ListToolbar
                    id="points-search"
                    label="Search by name, email or phone"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="points-tier"
                        label="Tier"
                        all="All tiers"
                        value={filters.tier}
                        options={tiers}
                        onChange={(tier) => apply({ tier })}
                    />
                    <FilterSelect
                        id="points-sort"
                        label="Sort by"
                        all="Most points"
                        value={filters.sort}
                        options={[
                            { value: 'newest', label: 'Newest first' },
                            { value: 'name', label: 'Name' },
                        ]}
                        onChange={(sort) => apply({ sort })}
                    />
                </ListToolbar>

                <CatalogTable
                    label="Client points"
                    minWidth="min-w-[900px]"
                    columns={[
                        ['Client', ''],
                        ['Tier', 'w-[13%]'],
                        ['Lifetime purchases', 'w-[19%]'],
                        ['Points', 'w-[16%]'],
                        ['Status', 'w-[15%]'],
                        ['Actions', 'w-[132px]'],
                    ]}
                    empty={
                        clients.length > 0
                            ? null
                            : filters.q || filters.tier
                              ? 'No client matches. Try another search.'
                              : 'No client has purchases or points yet. Search for a client to enter the points they had in Regray.'
                    }
                >
                    {clients.map((client) => (
                        <tr key={client.id}>
                            <th
                                scope="row"
                                className="py-3 pr-3 pl-5 text-left text-sm font-normal"
                            >
                                <span className="block font-semibold break-words">
                                    {client.name}
                                </span>
                                <span className="block text-[13px] break-words text-quiet">
                                    {client.contact}
                                </span>
                            </th>
                            <td className="p-3">
                                {client.tier && <TierCard tier={client.tier} />}
                            </td>
                            <td className="p-3 text-sm">{client.lifetime}</td>
                            <td className="p-3 text-sm">
                                <span className="block font-semibold">
                                    {count(client.points)}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {client.worth}
                                </span>
                            </td>
                            <td className="p-3">
                                <Badge {...statuses[client.status]} />
                            </td>
                            <td className="py-3 pr-5 pl-3">
                                <div className="flex justify-end">
                                    <ViewButton
                                        name={client.name}
                                        onClick={() => setViewed(client)}
                                    />
                                    <RowMenu name={client.name}>
                                        <DropdownMenuItem asChild>
                                            <Link
                                                href={history({
                                                    query: { q: client.name },
                                                })}
                                            >
                                                <List
                                                    aria-hidden={true}
                                                    className="size-4"
                                                />
                                                See the points history
                                            </Link>
                                        </DropdownMenuItem>
                                        {client.can_open && (
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    setOpening(client)
                                                }
                                            >
                                                <Pencil
                                                    aria-hidden={true}
                                                    className="size-4"
                                                />
                                                Opening points
                                            </DropdownMenuItem>
                                        )}
                                    </RowMenu>
                                </div>
                            </td>
                        </tr>
                    ))}
                </CatalogTable>
                <ListFoot paging={paging} list="catalog-list" />
            </div>

            {viewed && (
                <ViewWindow
                    title={viewed.name}
                    description={viewed.contact ?? undefined}
                    onClose={() => setViewed(null)}
                    action={
                        <Link
                            href={history({ query: { q: viewed.name } })}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Points history
                        </Link>
                    }
                    rows={[
                        [
                            'Tier',
                            viewed.tier && <TierCard tier={viewed.tier} />,
                        ],
                        ['Lifetime purchases', viewed.lifetime],
                        [
                            viewed.next ? `To reach ${viewed.next.name}` : '',
                            viewed.next && `${viewed.next.more} more`,
                        ],
                        [
                            'Points',
                            `${count(viewed.points)}, worth ${viewed.worth}`,
                        ],
                        [
                            'On the next order',
                            viewed.status === 'ready'
                                ? 'All are used'
                                : `None are used below ${count(rules.minimum)}`,
                        ],
                    ]}
                >
                    {' '}
                    <section>
                        <h3 className="text-lg leading-snug font-semibold tracking-[-0.02em]">
                            Latest changes
                        </h3>
                        {viewed.latest.length === 0 ? (
                            <p className="mt-2 text-sm text-quiet">
                                Nothing yet.
                            </p>
                        ) : (
                            <ul className="mt-2 divide-y divide-neutral-200 text-sm">
                                {viewed.latest.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="flex items-center justify-between gap-4 py-3"
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-semibold">
                                                {entry.inquiry
                                                    ? `${entry.type.label} on ${entry.inquiry}`
                                                    : 'Opening points'}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {entry.date}, worth{' '}
                                                {entry.worth}
                                            </span>
                                        </span>
                                        <span className="shrink-0 font-semibold">
                                            {signed(entry.points)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </ViewWindow>
            )}
            {opening && (
                <OpeningPoints
                    client={opening}
                    rules={rules}
                    onClose={() => setOpening(null)}
                />
            )}
        </>
    );
}

ClientPointsPage.layout = loyaltyCrumbs('Client points', pointsPage().url);

function OpeningPoints({
    client,
    rules,
    onClose,
}: {
    client: ClientPoints;
    rules: PointsRules;
    onClose: () => void;
}) {
    const form = useForm({ points: '', reason: '' });
    const [asks, setAsks] = useState(false);
    const worth = Number(form.data.points) * rules.value;

    if (asks) {
        return (
            <FormDialog
                className="sm:max-w-[432px]"
                title="Save these opening points?"
                back="Cancel"
                onBack={() => setAsks(false)}
                confirm="Save points"
                processing={form.processing}
                onOpenChange={() => setAsks(false)}
                onSubmit={() =>
                    form.submit(open(client.id), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                        onError: () => setAsks(false),
                    })
                }
            >
                <WhatHappens
                    items={[
                        `They are added to the points ${firstName(client.name)} can use.`,
                        'They do not change the tier or the lifetime purchases.',
                        'They are entered once. A wrong entry can be removed only until their points change.',
                        'The change shows in the points history.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            title={`Opening points of ${client.name}`}
            description="The points they had left in Regray, entered once"
            back="Cancel"
            confirm="Save points"
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() => setAsks(true)}
        >
            <TextField
                id="opening-points"
                label="Points left in Regray"
                type="number"
                step="1"
                required
                value={form.data.points}
                onChange={(points) => form.setData('points', points)}
                error={form.errors.points}
                hint={`Worth ${pesos(worth)} at ${pesos(rules.value)} each.`}
            />
            <TextAreaField
                id="opening-reason"
                label="Reason (required)"
                required
                max={500}
                value={form.data.reason}
                onChange={(reason) => form.setData('reason', reason)}
                error={form.errors.reason}
                hint="Kept in the audit log."
            />
        </FormDialog>
    );
}
