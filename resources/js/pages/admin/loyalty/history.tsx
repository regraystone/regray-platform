import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    CatalogTable,
    FilterSelect,
    ListToolbar,
} from '@/components/admin/catalog/list-parts';
import { count, loyaltyCrumbs, signed } from '@/components/admin/loyalty';
import type { PointsEntry } from '@/components/admin/loyalty';
import { ListFoot } from '@/components/admin/data-list';
import { useListFilters } from '@/components/admin/ui';
import { NoMenu, ViewButton } from '@/components/staff/row-actions';
import { ViewWindow } from '@/components/admin/view-window';
import {
    Badge,
    Field,
    inputClass,
    PageHead,
    staffButton,
} from '@/components/staff/ui';
import { history } from '@/routes/admin/loyalty';
import { show } from '@/routes/owner/inquiries';
import type { Option, Paging as PagingData } from '@/types/catalog';

type Entry = PointsEntry & { client: string; after: number };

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

    return (
        <>
            <Head title="Points history" />
            <PageHead title="Points history">
                Every change to a client’s points. The system writes it, and
                nobody can edit it.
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
                            { value: 'dates', label: 'Choose dates' },
                        ]}
                        onChange={(when) =>
                            apply({ when, from: null, to: null })
                        }
                    />
                </ListToolbar>
                {filters.when === 'dates' && (
                    <div className="grid grid-cols-2 gap-3 sm:ml-auto sm:w-96">
                        <Field id="history-from" label="From">
                            <input
                                id="history-from"
                                type="date"
                                max={filters.to ?? undefined}
                                value={filters.from ?? ''}
                                onChange={(event) =>
                                    apply({ from: event.target.value || null })
                                }
                                className={inputClass}
                            />
                        </Field>
                        <Field id="history-to" label="To">
                            <input
                                id="history-to"
                                type="date"
                                min={filters.from ?? undefined}
                                value={filters.to ?? ''}
                                onChange={(event) =>
                                    apply({ to: event.target.value || null })
                                }
                                className={inputClass}
                            />
                        </Field>
                    </div>
                )}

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
                                    <NoMenu />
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
        </>
    );
}

PointsHistory.layout = loyaltyCrumbs('Points history', history().url);
