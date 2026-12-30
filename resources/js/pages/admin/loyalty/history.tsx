import { Head, Link, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { TextAreaField } from '@/components/admin/catalog/fields';
import {
    CatalogTable,
    FilterSelect,
    ListToolbar,
} from '@/components/admin/catalog/list-parts';
import { count, loyaltyCrumbs, signed } from '@/components/admin/loyalty';
import type { PointsEntry } from '@/components/admin/loyalty';
import { ListFoot } from '@/components/admin/data-list';
import { firstName, useListFilters } from '@/components/admin/ui';
import {
    DatesDialog,
    daysAgo,
    rangeText,
} from '@/components/staff/dates-dialog';
import {
    dangerItem,
    NoMenu,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { ViewWindow } from '@/components/admin/view-window';
import { Badge, PageHead, staffButton } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { history } from '@/routes/admin/loyalty';
import { remove } from '@/routes/admin/loyalty/points';
import { show } from '@/routes/owner/inquiries';
import type { Option, Paging as PagingData } from '@/types/catalog';

type Entry = PointsEntry & {
    client: string;
    client_id: number;
    after: number;
    /** Opening points that nothing followed yet. */
    can_remove: boolean;
};

/** "Points earned by Miguel Tan". */
const words: Record<string, string> = {
    earned: 'by',
    used: 'by',
    returned: 'to',
    removed: 'from',
};

type Props = {
    filters: {
        q: string;
        change: string | null;
        when: string | null;
        from: string | null;
        to: string | null;
    };
    changes: Option[];
    paging: PagingData;
    entries: Entry[];
};

export default function PointsHistory({
    filters,
    changes,
    paging,
    entries,
}: Props) {
    const { search, find, apply } = useListFilters(history().url, filters);
    const [viewed, setViewed] = useState<Entry | null>(null);
    const [removing, setRemoving] = useState<Entry | null>(null);
    const [picksDates, setPicksDates] = useState(false);

    return (
        <>
            <Head title="Points history" />
            <PageHead title="Points history">
                Every change to a client’s points. Nobody can edit it. Only
                wrong opening points can be removed, before the client’s points
                change.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    id="history-search"
                    label="Search a client or inquiry"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="history-change"
                        label="Change"
                        all="All changes"
                        value={filters.change}
                        options={changes}
                        onChange={(change) => apply({ change })}
                    />
                    <FilterSelect
                        id="history-when"
                        label="When"
                        all="Any day"
                        value={filters.when}
                        options={[
                            { value: 'today', label: 'Today' },
                            { value: 'week', label: 'Last 7 days' },
                            { value: 'month', label: 'Last 30 days' },
                            ...(filters.when === 'dates'
                                ? [
                                      {
                                          value: 'dates',
                                          label: rangeText(filters),
                                      },
                                  ]
                                : []),
                            { value: 'pick', label: 'Choose dates' },
                        ]}
                        onChange={(when) =>
                            when === 'pick'
                                ? setPicksDates(true)
                                : apply({ when, from: null, to: null })
                        }
                    />
                </ListToolbar>

                <CatalogTable
                    label="Points history"
                    minWidth="min-w-[820px]"
                    columns={[
                        ['Client', 'w-[26%]'],
                        ['Change', 'w-[14%]'],
                        ['Points', 'w-[18%]'],
                        ['Inquiry', 'w-[16%]'],
                        ['Date', ''],
                        ['Actions', 'w-[132px]'],
                    ]}
                    empty={
                        entries.length > 0
                            ? null
                            : filters.q || filters.change || filters.when
                              ? 'No change matches. Try another search.'
                              : 'No points have changed yet.'
                    }
                >
                    {entries.map((entry) => (
                        <tr key={entry.id}>
                            <th
                                scope="row"
                                className="py-3 pr-3 pl-5 text-left text-sm font-semibold break-words"
                            >
                                {entry.client}
                            </th>
                            <td className="p-3">
                                <Badge
                                    label={entry.type.label}
                                    tone={entry.type.tone}
                                />
                            </td>
                            <td className="p-3 text-sm">
                                <span className="block font-semibold">
                                    {signed(entry.points)}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {entry.worth}
                                </span>
                            </td>
                            <td className="p-3 text-sm">
                                {entry.inquiry ?? 'None'}
                            </td>
                            <td className="p-3 text-sm">{entry.date}</td>
                            <td className="py-3 pr-5 pl-3">
                                <div className="flex justify-end">
                                    <ViewButton
                                        name={`${entry.type.label} points of ${entry.client}`}
                                        onClick={() => setViewed(entry)}
                                    />
                                    {entry.can_remove ? (
                                        <RowMenu
                                            name={`the opening points of ${entry.client}`}
                                        >
                                            <DropdownMenuItem
                                                className={dangerItem}
                                                onSelect={() =>
                                                    setRemoving(entry)
                                                }
                                            >
                                                <Trash2 aria-hidden={true} />
                                                Remove opening points
                                            </DropdownMenuItem>
                                        </RowMenu>
                                    ) : (
                                        <NoMenu />
                                    )}
                                </div>
                            </td>
                        </tr>
                    ))}
                </CatalogTable>
                <ListFoot paging={paging} list="catalog-list" />
            </div>

            {viewed && (
                <ViewWindow
                    title={
                        viewed.type.value === 'opening'
                            ? `Opening points of ${viewed.client}`
                            : `Points ${viewed.type.label.toLowerCase()} ${words[viewed.type.value] ?? 'of'} ${viewed.client}`
                    }
                    description={viewed.at}
                    onClose={() => setViewed(null)}
                    action={
                        viewed.inquiry && (
                            <Link
                                href={show(viewed.inquiry)}
                                className={staffButton({ variant: 'outline' })}
                            >
                                Open inquiry
                            </Link>
                        )
                    }
                    rows={[
                        [
                            'Change',
                            <Badge
                                label={viewed.type.label}
                                tone={viewed.type.tone}
                            />,
                        ],
                        ['Points', signed(viewed.points)],
                        ['Each worth', `${viewed.point_value} that day`],
                        ['Inquiry', viewed.inquiry ?? 'None'],
                        ['Points after', count(viewed.after)],
                    ]}
                />
            )}
            {picksDates && (
                <DatesDialog
                    from={filters.from ?? daysAgo(29)}
                    to={filters.to ?? daysAgo(0)}
                    today={daysAgo(0)}
                    confirm="Show changes"
                    onClose={() => setPicksDates(false)}
                    onConfirm={(from, to) => {
                        setPicksDates(false);
                        apply({ when: 'dates', from, to });
                    }}
                />
            )}
            {removing && (
                <RemoveOpening
                    entry={removing}
                    onClose={() => setRemoving(null)}
                />
            )}
        </>
    );
}

PointsHistory.layout = loyaltyCrumbs('Points history', history().url);

/** Takes back opening points that were entered wrong. */
function RemoveOpening({
    entry,
    onClose,
}: {
    entry: Entry;
    onClose: () => void;
}) {
    const form = useForm({ reason: '' });

    return (
        <FormDialog
            className="sm:max-w-[432px]"
            title={`Remove the opening points of ${entry.client}?`}
            back="Cancel"
            confirm="Remove points"
            danger
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() =>
                form.submit(remove(entry.client_id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <WhatHappens
                items={[
                    `${firstName(entry.client)} loses these ${count(entry.points)} points.`,
                    'The entry leaves the points history. The audit log keeps it.',
                    'You can enter the right number on the Client points page.',
                ]}
            />
            <TextAreaField
                id="remove-reason"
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
