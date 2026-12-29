import { Head, router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Ban, Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import {
    ArchivedTable,
    CatalogTable,
    FilterSelect,
    ListToolbar,
    RestoreDialog,
    RowActions,
} from '@/components/admin/catalog/list-parts';
import { SelectField, TextField } from '@/components/admin/catalog/fields';
import { count, loyaltyCrumbs } from '@/components/admin/loyalty';
import { ListFoot } from '@/components/admin/data-list';
import { useListFilters } from '@/components/admin/ui';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { FormDialog } from '@/components/staff/supply-window';
import { ViewWindow } from '@/components/admin/view-window';
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import TierCard from '@/components/tier-card';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { benefits as benefitsPage } from '@/routes/admin/loyalty';
import {
    archive,
    restore,
    show,
    store,
    update,
} from '@/routes/admin/loyalty/benefits';
import type { Option, Paging as PagingData } from '@/types/catalog';

type Benefit = {
    id: number;
    name: string;
    tier_id: string;
    tier: string;
    active: boolean;
    /** The tiers that get it. */
    members: string[];
    clients: number;
    archived: string | null;
    archived_by: string | null;
};

type Props = {
    filters: { q: string; tier: string | null; status: string | null };
    tiers: Option[];
    paging: PagingData;
    benefits: Benefit[];
};

function Status({ benefit }: { benefit: Benefit }) {
    return benefit.archived ? (
        <Badge label="Archived" tone="slate" />
    ) : benefit.active ? (
        <Badge label="On website" tone="green" />
    ) : (
        <Badge label="Hidden" tone="slate" />
    );
}

export default function Benefits({ filters, tiers, paging, benefits }: Props) {
    const { search, find, apply } = useListFilters(benefitsPage().url, filters);
    const [viewed, setViewed] = useState<Benefit | null>(null);
    const [edited, setEdited] = useState<Benefit | 'new' | null>(null);
    const [asked, setAsked] = useState<{
        benefit: Benefit;
        to: 'archive' | 'switch';
    } | null>(null);
    const [restoring, setRestoring] = useState<Benefit | null>(null);
    const isArchived = filters.status === 'archived';
    const name = asked?.benefit.name ?? '';
    const question =
        asked?.to === 'archive'
            ? {
                  title: `Archive ${name}?`,
                  description:
                      'It leaves this page and the Rewards page. You can restore it: choose Archived in the status filter.',
                  confirm: 'Archive benefit',
              }
            : asked?.benefit.active
              ? {
                    title: `Hide ${name}?`,
                    description:
                        'The Rewards page no longer lists it. You can show it again at any time.',
                    confirm: 'Hide benefit',
                }
              : {
                    title: `Show ${name}?`,
                    description:
                        'The Rewards page on the website lists it from now on.',
                    confirm: 'Show benefit',
                };

    return (
        <>
            <Head title="Benefits" />
            <PageHead
                title="Benefits"
                keepAction
                action={
                    !isArchived && (
                        <StaffButton onClick={() => setEdited('new')}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add benefit
                        </StaffButton>
                    )
                }
            >
                What members get, as the Rewards page on the website lists it.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    id="benefit-search"
                    label="Search by name"
                    search={search}
                    onSearch={find}
                >
                    {!isArchived && (
                        <FilterSelect
                            id="benefit-tier"
                            label="Tier"
                            all="All tiers"
                            value={filters.tier}
                            options={tiers}
                            onChange={(tier) => apply({ tier })}
                        />
                    )}
                    <FilterSelect
                        id="benefit-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'active', label: 'On website' },
                            { value: 'hidden', label: 'Hidden' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        onChange={(status) =>
                            // The archived ones have no tier filter.
                            apply(
                                status === 'archived'
                                    ? { status, tier: null }
                                    : { status },
                            )
                        }
                    />
                </ListToolbar>

                {isArchived ? (
                    <ArchivedTable
                        label="Benefits"
                        rows={benefits}
                        empty={
                            filters.q || filters.tier
                                ? 'No benefit matches. Try another search.'
                                : 'No archived benefits.'
                        }
                        onView={setViewed}
                        onRestore={setRestoring}
                    />
                ) : (
                    <CatalogTable
                        label="Benefits"
                        columns={[
                            ['Benefit', ''],
                            ['From tier', 'w-[20%]'],
                            ['Status', 'w-[22%]'],
                            ['Actions', 'w-[18%]'],
                        ]}
                        empty={
                            benefits.length > 0
                                ? null
                                : filters.q || filters.tier || filters.status
                                  ? 'No benefit matches. Try another search.'
                                  : 'No benefits yet. Add the first one.'
                        }
                    >
                        {benefits.map((benefit) => (
                            <tr key={benefit.id}>
                                <th
                                    scope="row"
                                    className="py-3 pr-3 pl-5 text-left text-sm font-semibold break-words"
                                >
                                    {benefit.name}
                                </th>
                                <td className="p-3 text-sm">
                                    <TierCard tier={benefit.tier} />
                                </td>
                                <td className="p-3">
                                    <Status benefit={benefit} />
                                </td>
                                <td className="py-3 pr-5 pl-3">
                                    <RowActions
                                        name={benefit.name}
                                        onView={() => setViewed(benefit)}
                                        onEdit={() => setEdited(benefit)}
                                        onArchive={() =>
                                            setAsked({ benefit, to: 'archive' })
                                        }
                                    >
                                        <DropdownMenuItem
                                            onSelect={() =>
                                                setAsked({
                                                    benefit,
                                                    to: 'switch',
                                                })
                                            }
                                        >
                                            {benefit.active ? (
                                                <Ban
                                                    aria-hidden={true}
                                                    className="size-4"
                                                />
                                            ) : (
                                                <Eye
                                                    aria-hidden={true}
                                                    className="size-4"
                                                />
                                            )}
                                            {benefit.active
                                                ? 'Hide from the website'
                                                : 'Show on the website'}
                                        </DropdownMenuItem>
                                    </RowActions>
                                </td>
                            </tr>
                        ))}
                    </CatalogTable>
                )}
                <ListFoot
                    paging={paging}
                    list="catalog-list"
                    note={
                        isArchived
                            ? undefined
                            : 'Points earned back are set on the Tiers page.'
                    }
                />
            </div>

            {viewed && (
                <ViewWindow
                    title={viewed.name}
                    description={
                        viewed.archived
                            ? `Archived by ${viewed.archived_by ?? 'someone'} on ${viewed.archived}`
                            : viewed.members.length > 1
                              ? `From ${viewed.tier} and above`
                              : `For ${viewed.tier} members`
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
                    rows={
                        viewed.archived
                            ? [
                                  ['Status', <Status benefit={viewed} />],
                                  ['When restored', 'Back on this page'],
                              ]
                            : [
                                  ['Status', <Status benefit={viewed} />],
                                  [
                                      'Who gets it',
                                      <span className="flex flex-wrap justify-end gap-2">
                                          {viewed.members.map((tier) => (
                                              <TierCard
                                                  key={tier}
                                                  tier={tier}
                                              />
                                          ))}
                                      </span>,
                                  ],
                                  ['Clients', count(viewed.clients)],
                              ]
                    }
                />
            )}
            {edited && (
                <BenefitForm
                    benefit={edited === 'new' ? null : edited}
                    tiers={tiers}
                    onClose={() => setEdited(null)}
                />
            )}
            <ConfirmDialog
                open={asked !== null}
                {...question}
                tone={asked?.to === 'switch' ? 'solid' : 'danger'}
                onClose={() => setAsked(null)}
                onConfirm={() => {
                    if (asked?.to === 'archive') {
                        router.delete(archive(asked.benefit.id).url, {
                            preserveScroll: true,
                        });
                    } else if (asked) {
                        router.patch(
                            show(asked.benefit.id).url,
                            { on: !asked.benefit.active },
                            { preserveScroll: true },
                        );
                    }

                    setAsked(null);
                }}
            />
            <RestoreDialog
                name={restoring?.name ?? null}
                description="It returns to this page, hidden. Show it when members can have it again."
                url={restoring ? restore(restoring.id).url : ''}
                onClose={() => setRestoring(null)}
            />
        </>
    );
}

Benefits.layout = loyaltyCrumbs('Benefits', benefitsPage().url);

function BenefitForm({
    benefit,
    tiers,
    onClose,
}: {
    benefit: Benefit | null;
    tiers: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        name: benefit?.name ?? '',
        tier: benefit?.tier_id ?? '',
    });

    return (
        <FormDialog
            title={benefit ? `Edit ${benefit.name}` : 'Add a benefit'}
            back="Cancel"
            confirm={benefit ? 'Save benefit' : 'Add benefit'}
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() =>
                form.submit(benefit ? update(benefit.id) : store(), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <TextField
                id="benefit-name"
                label="Name"
                required
                max={120}
                value={form.data.name}
                onChange={(name) => form.setData('name', name)}
                error={form.errors.name}
            />
            <SelectField
                id="benefit-from"
                label="From tier"
                required
                placeholder="Choose a tier"
                value={form.data.tier}
                options={tiers}
                onChange={(tier) => form.setData('tier', tier)}
                error={form.errors.tier}
                hint="The tiers above it get it too."
            />
        </FormDialog>
    );
}
