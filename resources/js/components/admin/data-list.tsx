import type { ReactNode } from 'react';
import { Options } from '@/components/staff/inquiry-table';
import { Paging } from '@/components/staff/paging';
import { NoMenu, ViewButton } from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import { EmptyRow, labelClass, thClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { Option, Paging as PagingData } from '@/types/marketing';

export type DataRow = {
    key: string | number;
    /** What the row is called, for its eye. */
    name: string;
    /** One for each column. An empty one is left out on a phone. */
    cells: ReactNode[];
    onView?: () => void;
    /** Its three dots, when something can be done with it. */
    menu?: ReactNode;
};

/** A table, which becomes a list on a phone. Its rows open in a window with the eye. */
export function DataList({
    id,
    label,
    columns,
    rows,
    empty,
}: {
    id?: string;
    label: string;
    /** Each column's name and width. */
    columns: [string, string?][];
    rows: DataRow[];
    /** What it says without rows. */
    empty: string;
}) {
    const hasActions = rows.some((row) => row.onView);
    const hasMenus = rows.some((row) => row.menu);

    return (
        <section
            id={id}
            aria-label={label}
            className="scroll-mt-20 rounded-md border border-neutral-200 text-sm"
        >
            {rows.length === 0 ? (
                <EmptyRow>{empty}</EmptyRow>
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
                                            'first:pl-5',
                                            width,
                                        )}
                                    >
                                        {name}
                                    </th>
                                ))}
                                {hasActions && (
                                    <th
                                        scope="col"
                                        className={cn(
                                            thClass,
                                            'w-32 pr-5 text-right',
                                        )}
                                    >
                                        Actions
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {rows.map((row) => (
                                <tr key={row.key}>
                                    {row.cells.map((cell, index) =>
                                        index === 0 ? (
                                            <th
                                                key={index}
                                                scope="row"
                                                className="py-3 pr-3 pl-5 text-left font-semibold break-words"
                                            >
                                                {cell}
                                            </th>
                                        ) : (
                                            <td
                                                key={index}
                                                className="p-3 break-words"
                                            >
                                                {cell}
                                            </td>
                                        ),
                                    )}
                                    {hasActions && (
                                        <td className="py-3 pr-5 pl-3">
                                            <div className="flex justify-end">
                                                <ViewButton
                                                    name={row.name}
                                                    onClick={row.onView}
                                                />
                                                {row.menu ||
                                                    (hasMenus && <NoMenu />)}
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <ul className="divide-y divide-neutral-200 lg:hidden">
                        {rows.map((row) => (
                            <li
                                key={row.key}
                                className="flex items-start gap-1 py-3 pr-1 pl-4"
                            >
                                <div className="flex min-w-0 flex-1 flex-col gap-1 py-1 break-words">
                                    <div className="font-semibold">
                                        {row.cells[0]}
                                    </div>
                                    {row.cells.slice(1).map(
                                        (cell, index) =>
                                            cell && (
                                                <div
                                                    key={index}
                                                    className="flex gap-2 text-[13px]"
                                                >
                                                    <span className="w-24 shrink-0 text-quiet">
                                                        {columns[index + 1][0]}
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        {cell}
                                                    </span>
                                                </div>
                                            ),
                                    )}
                                </div>
                                {row.onView && (
                                    <ViewButton
                                        name={row.name}
                                        onClick={row.onView}
                                    />
                                )}
                                {row.menu}
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </section>
    );
}

/** A name with a smaller line under it. */
export function Two({ text, sub }: { text: ReactNode; sub?: string | null }) {
    return (
        <>
            <span className="block break-words">{text}</span>
            {sub && (
                <span className="block text-[13px] font-normal break-words text-quiet">
                    {sub}
                </span>
            )}
        </>
    );
}

/** What a list shows of all its rows, and the way to the others. */
export function ListFoot({
    paging,
    list,
    note,
}: {
    paging: PagingData;
    list: string;
    note?: string;
}) {
    return (
        <div className="flex flex-col gap-1 text-[13px] text-quiet lg:[&>nav]:px-0">
            {paging.last === 1 && paging.total > 0 && (
                <p className="pt-2">
                    Showing {paging.from} to {paging.to} of {paging.total}
                    {note && `. ${note}`}
                </p>
            )}
            <Paging paging={paging} list={list} />
            {(paging.last > 1 || paging.total === 0) && note && <p>{note}</p>}
        </div>
    );
}

/** The search on the left and the filters on the right. */
export function ListBar({
    search,
    children,
}: {
    search: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            {search}
            <div className="flex flex-col gap-3 lg:flex-row lg:gap-6">
                {children}
            </div>
        </div>
    );
}

/** A filter with its name beside it. */
export function LabelledFilter({
    id,
    label,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <div className="flex items-center gap-2.5">
            <label
                htmlFor={id}
                className={cn(labelClass, 'whitespace-nowrap max-lg:w-16')}
            >
                {label}
            </label>
            <div className="min-w-0 flex-1 lg:w-[190px]">
                <Select
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                >
                    <Options options={options} />
                </Select>
            </div>
        </div>
    );
}

/** A heading over a table of a page with more than one. */
export function ListHead({
    title,
    aside,
    children,
}: {
    title: string;
    aside?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex items-end justify-between gap-4">
            <div className="min-w-0">
                <h2 className="text-lg leading-snug font-semibold tracking-[-0.02em]">
                    {title}
                </h2>
                {children && (
                    <p className="text-[13px] text-quiet">{children}</p>
                )}
            </div>
            {aside}
        </div>
    );
}

/** A tick box and its words. */
export function Tick({
    checked,
    onChange,
    children,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    children: ReactNode;
}) {
    return (
        <label className="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm">
            <input
                type="checkbox"
                checked={checked}
                onChange={(event) => onChange(event.target.checked)}
                className="size-5 shrink-0 accent-neutral-900 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
            />
            <span>{children}</span>
        </label>
    );
}
