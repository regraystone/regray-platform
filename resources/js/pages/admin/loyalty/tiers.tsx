import { Head, router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import {
    ArchivedTable,
    CatalogTable,
    FilterSelect,
    ListToolbar,
    RestoreDialog,
    RowActions,
} from '@/components/admin/catalog/list-parts';
import { TextField } from '@/components/admin/catalog/fields';
import {
    amount,
    count,
    loyaltyCrumbs,
    pesos,
    pointsFor,
} from '@/components/admin/loyalty';
import type { PointsRules } from '@/components/admin/loyalty';
import { ListFoot } from '@/components/admin/data-list';
import { useListFilters } from '@/components/admin/ui';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { ViewWindow } from '@/components/admin/view-window';
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import TierCard from '@/components/tier-card';
import { tiers as tiersPage } from '@/routes/admin/loyalty';
import { archive, restore, store, update } from '@/routes/admin/loyalty/tiers';

type Tier = {
    id: number;
    name: string;
    from: number;
    rate: string;
    clients: number;
    /** Every client starts in it, so it stays. */
    is_first: boolean;
    next: { name: string; from: number } | null;
    below: { name: string; rate: string } | null;
    benefits: string[];
    archived: string | null;
    archived_by: string | null;
};

type Props = {
    filters: { q: string; status: string | null };
    rules: PointsRules;
    tiers: Tier[];
};

/** The order the examples use. */
const EXAMPLE = 100_000;

const people = (number: number) =>
    `${count(number)} ${number === 1 ? 'client' : 'clients'}`;

export default function Tiers({ filters, rules, tiers }: Props) {
    const { search, find, apply } = useListFilters(tiersPage().url, filters);
    const [viewed, setViewed] = useState<Tier | null>(null);
    const [edited, setEdited] = useState<Tier | 'new' | null>(null);
    const [archiving, setArchiving] = useState<Tier | null>(null);
    const [restoring, setRestoring] = useState<Tier | null>(null);
    const isArchived = filters.status === 'archived';
    const example = (rate: string) => {
        const points = pointsFor(EXAMPLE, Number(rate), rules.value);

        return `${count(points)} points, worth ${pesos(points * rules.value)}`;
    };

    return (
        <>
            <Head title="Tiers" />
            <PageHead
                title="Tiers"
                keepAction
                action={
                    !isArchived && (
                        <StaffButton onClick={() => setEdited('new')}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add tier
                        </StaffButton>
                    )
                }
            >
                Clients move up by themselves as they buy more, and never move
                down by using points.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    id="tier-search"
                    label="Search by name"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="tier-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'current', label: 'Current' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                {isArchived ? (
                    <ArchivedTable
                        label="Tiers"
                        rows={tiers}
                        show={(tier) => <TierCard tier={tier.name} />}
                        empty={
                            filters.q
                                ? 'No tier matches. Try another search.'
                                : 'No archived tiers.'
                        }
                        onView={setViewed}
                        onRestore={setRestoring}
                    />
                ) : (
                    <CatalogTable
                        label="Tiers"
                        columns={[
                            ['Tier', 'w-[22%]'],
                            ['Lifetime purchases from', 'w-[26%]'],
                            ['Earns back', 'w-[18%]'],
                            ['Clients', ''],
                            ['Actions', 'w-[132px]'],
                        ]}
                        empty={
                            tiers.length > 0
                                ? null
                                : 'No tier matches. Try another search.'
                        }
                    >
                        {tiers.map((tier) => (
                            <tr key={tier.id}>
                                <th
                                    scope="row"
                                    className="py-3 pr-3 pl-5 text-left"
                                >
                                    <TierCard tier={tier.name} />
                                </th>
                                <td className="p-3 text-sm">
                                    {amount(tier.from)}
                                </td>
                                <td className="p-3 text-sm">{tier.rate}%</td>
                                <td className="p-3 text-sm">
                                    {count(tier.clients)}
                                </td>
                                <td className="py-3 pr-5 pl-3">
                                    <RowActions
                                        name={tier.name}
                                        onView={() => setViewed(tier)}
                                        onEdit={() => setEdited(tier)}
                                        onArchive={() => setArchiving(tier)}
                                    />
                                </td>
                            </tr>
                        ))}
                    </CatalogTable>
                )}
                {/* The page holds every tier. */}
                <ListFoot
                    paging={{
                        page: 1,
                        last: 1,
                        from: 1,
                        to: tiers.length,
                        total: tiers.length,
                    }}
                    list="catalog-list"
                />
            </div>

            {viewed && (
                <ViewWindow
                    title={viewed.name}
                    description={
                        viewed.archived
                            ? `Archived by ${viewed.archived_by ?? 'someone'} on ${viewed.archived}`
                            : `Lifetime purchases from ${amount(viewed.from)}`
                    }
                    onClose={() => setViewed(null)}
                    action={
                        viewed.archived && (
                            <StaffButton
                                onClick={() => {
                                    setRestoring(viewed);
                                    setViewed(null);
                                }}
                            >
                                Restore
                            </StaffButton>
                        )
                    }
                    top={
                        <TierCard
                            tier={viewed.name}
                            rate={
                                viewed.archived ? undefined : `${viewed.rate}%`
                            }
                            size="large"
                        />
                    }
                    rows={
                        viewed.archived
                            ? [
                                  [
                                      'Status',
                                      <Badge label="Archived" tone="slate" />,
                                  ],
                                  ['When restored', 'Back on this page'],
                              ]
                            : [
                                  ['Earns back', `${viewed.rate}%`],
                                  [
                                      `On an order of ${amount(EXAMPLE)}`,
                                      example(viewed.rate),
                                  ],
                                  ['Clients', count(viewed.clients)],
                                  [
                                      'Next tier',
                                      viewed.next
                                          ? `${viewed.next.name}, from ${amount(viewed.next.from)}`
                                          : 'None. It is the highest',
                                  ],
                                  [
                                      'Benefits',
                                      [
                                          ...viewed.benefits,
                                          ...(viewed.below
                                              ? [
                                                    `${viewed.benefits.length > 0 ? 'and all' : 'All'} of ${viewed.below.name}’s`,
                                                ]
                                              : []),
                                      ].join(', ') || 'None yet',
                                  ],
                              ]
                    }
                />
            )}
            {edited && (
                <TierForm
                    tier={edited === 'new' ? null : edited}
                    rules={rules}
                    onClose={() => setEdited(null)}
                />
            )}
            <ConfirmDialog
                open={archiving !== null && archiving.is_first}
                title={`${archiving?.name ?? ''} cannot be archived`}
                description="Every client starts in it. You can still edit its name and what it earns back."
                confirm="Edit instead"
                tone="solid"
                onClose={() => setArchiving(null)}
                onConfirm={() => {
                    setEdited(archiving);
                    setArchiving(null);
                }}
            />
            {archiving && !archiving.is_first && (
                <FormDialog
                    className="sm:max-w-[432px]"
                    title={`Archive ${archiving.name}?`}
                    back="Cancel"
                    confirm="Archive tier"
                    danger
                    processing={false}
                    onOpenChange={() => setArchiving(null)}
                    onSubmit={() => {
                        router.delete(archive(archiving.id).url, {
                            preserveScroll: true,
                        });
                        setArchiving(null);
                    }}
                >
                    <WhatHappens
                        items={[
                            ...(archiving.clients > 0 && archiving.below
                                ? [
                                      `Its ${people(archiving.clients)} ${archiving.clients === 1 ? 'moves' : 'move'} to ${archiving.below.name} and earn${archiving.clients === 1 ? 's' : ''} ${archiving.below.rate}% from then on.`,
                                  ]
                                : []),
                            'Points already earned stay.',
                            'You can restore it: choose Archived in the status filter.',
                        ]}
                    />
                </FormDialog>
            )}
            <RestoreDialog
                name={restoring?.name ?? null}
                description="It returns to this page, and clients who have bought enough move up to it."
                url={restoring ? restore(restoring.id).url : ''}
                onClose={() => setRestoring(null)}
            />
        </>
    );
}

Tiers.layout = loyaltyCrumbs('Tiers', tiersPage().url);

function TierForm({
    tier,
    rules,
    onClose,
}: {
    tier: Tier | null;
    rules: PointsRules;
    onClose: () => void;
}) {
    const form = useForm({
        name: tier?.name ?? '',
        lifetime_from: tier ? String(tier.from) : '',
        rate: tier?.rate ?? '',
    });
    const [asks, setAsks] = useState(false);
    const points = pointsFor(EXAMPLE, Number(form.data.rate), rules.value);

    if (asks) {
        return (
            <FormDialog
                className="sm:max-w-[432px]"
                title={
                    tier
                        ? `Save the changes to ${tier.name}?`
                        : `Add ${form.data.name}?`
                }
                back="Cancel"
                onBack={() => setAsks(false)}
                confirm={tier ? 'Save tier' : 'Add tier'}
                processing={form.processing}
                onOpenChange={() => setAsks(false)}
                onSubmit={() =>
                    form.submit(tier ? update(tier.id) : store(), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                        onError: () => setAsks(false),
                    })
                }
            >
                <WhatHappens
                    items={[
                        'Orders finished from now on earn at the new rate.',
                        'Points already earned stay the same.',
                        'Clients move to the tier their purchases now reach.',
                        'The Rewards page on the website shows the new figures.',
                        'The Terms state the old figures. Publish new Terms on the Legal pages, and every client agrees again.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            title={tier ? `Edit ${tier.name}` : 'Add a tier'}
            back="Cancel"
            confirm={tier ? 'Save tier' : 'Add tier'}
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() => setAsks(true)}
        >
            <TierCard
                tier={form.data.name || 'New tier'}
                rate={form.data.rate ? `${form.data.rate}%` : undefined}
                size="large"
            />
            <TextField
                id="tier-name"
                label="Name"
                required
                max={40}
                value={form.data.name}
                onChange={(name) => form.setData('name', name)}
                error={form.errors.name}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                {tier?.is_first ? (
                    <div className="text-sm">
                        <p className="font-semibold">Lifetime purchases from</p>
                        <p className="mt-2">
                            ₱0. Every client starts in this tier.
                        </p>
                    </div>
                ) : (
                    <TextField
                        id="tier-from"
                        label="Lifetime purchases from (₱)"
                        type="number"
                        step="0.01"
                        required
                        value={form.data.lifetime_from}
                        onChange={(from) => form.setData('lifetime_from', from)}
                        error={form.errors.lifetime_from}
                        hint="Each tier needs its own amount."
                    />
                )}
                <TextField
                    id="tier-rate"
                    label="Earns back (%)"
                    type="number"
                    step="0.01"
                    required
                    value={form.data.rate}
                    onChange={(rate) => form.setData('rate', rate)}
                    error={form.errors.rate}
                />
            </div>
            <p className="rounded-md bg-neutral-100 px-3.5 py-3 text-sm">
                On an order of {amount(EXAMPLE)}, a client in this tier earns{' '}
                <strong>{count(points)} points</strong>, worth{' '}
                {pesos(points * rules.value)}.
            </p>
        </FormDialog>
    );
}
