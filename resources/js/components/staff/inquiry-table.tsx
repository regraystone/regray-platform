import { Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Select } from '@/components/staff/select';
import {
    Badge,
    EmptyRow,
    inputClass,
    labelClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/marketing';
import type { ListedInquiry } from '@/types/sales';

/** The search, status and order above an inquiry list, the same for every role. */
export function InquiryFilters({
    search,
    onSearch,
    status,
    onStatus,
    statuses,
    sort,
    sorts,
    onSort,
    label = 'Search inquiries',
    allLabel = 'All open',
}: {
    search: string;
    onSearch: (q: string) => void;
    status: string | null;
    onStatus: (status: string | null) => void;
    /** The options after "All open". */
    statuses: ReactNode;
    sort: string;
    sorts: Option[];
    onSort: (sort: string) => void;
    /** What the search box is for. */
    label?: string;
    /** The first status, for none picked. Null when every status is listed. */
    allLabel?: string | null;
}) {
    return (
        <div className="flex flex-col gap-3 lg:-mt-2 lg:mb-4 lg:flex-row lg:items-center lg:justify-between">
            <div className="relative lg:w-[400px]">
                <Search
                    aria-hidden={true}
                    className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                />
                <input
                    type="search"
                    value={search}
                    placeholder={label}
                    aria-label={label}
                    onChange={(event) => onSearch(event.target.value)}
                    className={cn(inputClass, 'pl-10')}
                />
            </div>
            <div className="flex flex-col gap-3 lg:flex-row lg:gap-6">
                <div className="flex items-center gap-2.5 lg:w-[260px]">
                    <label
                        htmlFor="status"
                        className={cn(labelClass, 'max-lg:w-16')}
                    >
                        Status
                    </label>
                    <div className="min-w-0 flex-1">
                        <Select
                            id="status"
                            value={status ?? ''}
                            onChange={(event) =>
                                onStatus(event.target.value || null)
                            }
                        >
                            {allLabel !== null && (
                                <option value="">{allLabel}</option>
                            )}
                            {statuses}
                        </Select>
                    </div>
                </div>
                <div className="flex items-center gap-2.5 lg:w-[260px]">
                    <label
                        htmlFor="sort"
                        className={cn(
                            labelClass,
                            'whitespace-nowrap max-lg:w-16',
                        )}
                    >
                        Sort by
                    </label>
                    <div className="min-w-0 flex-1">
                        <Select
                            id="sort"
                            value={sort}
                            onChange={(event) => onSort(event.target.value)}
                        >
                            <Options options={sorts} />
                        </Select>
                    </div>
                </div>
            </div>
        </div>
    );
}

export function Options({ options }: { options: Option[] }) {
    return options.map((option) => (
        <option key={option.value} value={option.value}>
            {option.label}
        </option>
    ));
}

/** The columns and their widths. Client takes what is left. */
const columns: [string, string][] = [
    ['Date', 'w-[11%]'],
    ['Inquiry no.', 'w-[11%]'],
    ['Client', ''],
    ['Contact', 'w-[13%]'],
    ['Status', 'w-[22%]'],
    ['Due', 'w-[10%]'],
    ['Actions', 'w-[11%]'],
];

/**
 * The inquiry list of Sales, Marketing, the Owner, Operations, Accounting, the
 * Records Coordinator and the Installation Coordinator.
 * Only the actions differ by role.
 */
export function InquiryTable<Row extends ListedInquiry>({
    rows,
    href,
    actions,
    phoneAction,
    empty,
    className,
}: {
    rows: Row[];
    /** The inquiry's own page. */
    href: (row: Row) => string;
    actions: (row: Row) => ReactNode;
    /** Beside the row on a phone. */
    phoneAction: (row: Row) => ReactNode;
    empty: ReactNode;
    className?: string;
}) {
    return (
        <div
            id="inquiries"
            className={cn(
                'scroll-mt-20 rounded-md border border-neutral-200',
                className,
            )}
        >
            {rows.length === 0 ? (
                <EmptyRow>{empty}</EmptyRow>
            ) : (
                <>
                    <div className="hidden overflow-x-auto lg:block">
                        <table className="w-full min-w-[960px] table-fixed border-collapse">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    {columns.map(([name, width]) => (
                                        <th
                                            key={name}
                                            scope="col"
                                            className={cn(
                                                thClass,
                                                'whitespace-nowrap first:pl-5 last:pr-5 last:text-right',
                                                width,
                                            )}
                                        >
                                            {name}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {rows.map((row) => (
                                    <tr key={row.reference}>
                                        <td className="py-3 pr-3 pl-5 whitespace-nowrap">
                                            {row.date}
                                        </td>
                                        <th
                                            scope="row"
                                            className="p-3 text-left font-bold whitespace-nowrap"
                                        >
                                            <Link
                                                href={href(row)}
                                                className="hover:underline"
                                            >
                                                {row.reference}
                                            </Link>
                                        </th>
                                        <td className="p-3">
                                            <p className="truncate font-semibold">
                                                {row.client}
                                            </p>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.title}
                                            </p>
                                        </td>
                                        <td className="p-3 whitespace-nowrap">
                                            {row.contact ?? <None />}
                                        </td>
                                        <td className="p-3">
                                            <Badges row={row} />
                                        </td>
                                        <td className="p-3">
                                            {row.due ? (
                                                <Badge
                                                    label={row.due.label}
                                                    tone={row.due.tone}
                                                />
                                            ) : (
                                                <None />
                                            )}
                                        </td>
                                        <td className="py-3 pr-5 pl-3">
                                            <div className="flex justify-end">
                                                {actions(row)}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <ul className="divide-y divide-neutral-200 lg:hidden">
                        {rows.map((row) => (
                            <li
                                key={row.reference}
                                className="flex items-start"
                            >
                                <Link
                                    href={href(row)}
                                    className="block min-w-0 flex-1 py-3.5 pl-4"
                                >
                                    <span className="block font-semibold">
                                        {row.client}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {row.reference}, {row.title}
                                    </span>
                                    <Badges row={row} due className="mt-2" />
                                </Link>
                                {phoneAction(row)}
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}

function Badges({
    row,
    due = false,
    className,
}: {
    row: ListedInquiry;
    /** With how close the target date is. */
    due?: boolean;
    className?: string;
}) {
    return (
        <span className={cn('flex flex-wrap gap-1.5', className)}>
            {row.badges.map((badge) => (
                <Badge key={badge.label} {...badge} />
            ))}
            {due && row.due && (
                <Badge label={row.due.label} tone={row.due.tone} />
            )}
        </span>
    );
}

function None() {
    return <span className="text-quiet">—</span>;
}
