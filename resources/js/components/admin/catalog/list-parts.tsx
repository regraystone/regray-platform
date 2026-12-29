import { ListFoot } from '@/components/admin/data-list';
import { router } from '@inertiajs/react';
import { Archive, ImageIcon, Pencil, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { SearchField } from '@/components/admin/ui';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import {
    dangerItem,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import { Paging } from '@/components/staff/paging';
import { Select } from '@/components/staff/select';
import {
    Badge,
    EmptyRow,
    labelClass,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import type { Option, Paging as PagingData } from '@/types/catalog';
import { restore } from '@/routes/admin/catalog';

/** What every window that archives says last. */
export const CAN_RESTORE =
    'You can restore it: choose Archived in the status filter.';

/** "Archive Marble?", also for a question that ends in its own question mark. */
export const asks = (verb: string, name: string) =>
    name.endsWith('?') ? `${verb} “${name}”` : `${verb} ${name}?`;

/** The search box on the left of a list, and its filters on the right. */
export function ListToolbar({
    id,
    label,
    search,
    onSearch,
    narrow,
    children,
}: {
    id: string;
    label: string;
    search: string;
    onSearch: (value: string) => void;
    /** Beside three filters or more. */
    narrow?: boolean;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <SearchField
                id={id}
                label={label}
                value={search}
                onChange={onSearch}
                narrow={narrow}
            />
            {children && (
                <div className="flex flex-col gap-3 lg:flex-row lg:justify-end lg:gap-6">
                    {children}
                </div>
            )}
        </div>
    );
}

/** One filter of a list, such as its status. The first option shows everything. */
export function FilterSelect({
    id,
    label,
    all,
    value,
    options,
    onChange,
    narrow = false,
}: {
    id: string;
    label: string;
    /** The option that shows everything, unless one of the options is it. */
    all?: string;
    value: string | null;
    options: Option[];
    onChange: (value: string | null) => void;
    /** For a list with three filters or more. */
    narrow?: boolean;
}) {
    return (
        <div className="flex items-center gap-2.5">
            <label
                htmlFor={id}
                className={cn(
                    labelClass, // Beside the menu there is no room for the names below 1280px.
                    'whitespace-nowrap max-lg:w-[88px] lg:max-xl:sr-only',
                )}
            >
                {label}
            </label>
            <div
                className={cn(
                    'min-w-0 max-lg:flex-1',
                    narrow ? 'lg:w-40' : 'lg:w-[190px]',
                )}
            >
                <Select
                    id={id}
                    value={value ?? ''}
                    onChange={(event) => onChange(event.target.value || null)}
                >
                    {all !== undefined && <option value="">{all}</option>}
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </Select>
            </div>
        </div>
    );
}

/** A data table's box: its column names, then its rows, or what an empty list says. */
export function CatalogTable({
    label,
    columns,
    empty,
    children,
    minWidth = 'min-w-[760px]',
}: {
    label: string;
    columns: [string, string][];
    /** What the list says when it has no rows, or null when it has some. */
    empty: string | null;
    children: ReactNode;
    minWidth?: string;
}) {
    return (
        <section
            id="catalog-list"
            aria-label={label}
            className="scroll-mt-20 rounded-md border border-neutral-200"
        >
            {empty !== null ? (
                <EmptyRow>{empty}</EmptyRow>
            ) : (
                <div className="relative overflow-x-auto">
                    <table
                        className={cn(
                            'w-full table-fixed border-collapse',
                            // On a phone the table scrolls sideways, and the actions stay in view.
                            'max-lg:[&_tr>*:last-child]:sticky max-lg:[&_tr>*:last-child]:right-0 max-lg:[&_tr>*:last-child]:bg-white',
                            minWidth,
                        )}
                    >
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
                            {children}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

/** The pages of a list, close under its table and in line with it. */
export function ListPaging({
    paging,
    archived = false,
}: {
    paging: PagingData;
    /** The archived list says how many it holds, also on one page. */
    archived?: boolean;
}) {
    return archived ? (
        <div className="-mt-4">
            <ListFoot paging={paging} list="catalog-list" />
        </div>
    ) : (
        <div className="-mt-4 lg:[&>nav]:px-0">
            <Paging paging={paging} list="catalog-list" />
        </div>
    );
}

/** A row's picture and name, the first cell of a row. */
export function NameCell({
    name,
    image,
    note,
    withImage = true,
}: {
    name: ReactNode;
    image?: string | null;
    note?: ReactNode;
    withImage?: boolean;
}) {
    return (
        <th scope="row" className="py-3 pr-3 pl-5 text-left font-normal">
            <span className="flex min-w-0 items-center gap-3 max-sm:max-w-[calc(100vw-210px)]">
                {withImage && (
                    <span className="grid size-10 shrink-0 place-items-center overflow-hidden rounded-md border border-neutral-200 bg-neutral-50">
                        {image ? (
                            <img
                                src={image}
                                alt=""
                                className="size-full object-cover"
                            />
                        ) : (
                            <ImageIcon
                                aria-hidden={true}
                                className="size-4 text-quiet"
                            />
                        )}
                    </span>
                )}
                <span className="min-w-0">
                    <span className="block font-semibold break-words">
                        {name}
                    </span>
                    {note && (
                        <span className="block text-[13px] text-quiet">
                            {note}
                        </span>
                    )}
                </span>
            </span>
        </th>
    );
}

/** The eye and the menu with Edit and Archive at the end of a row. */
export function RowActions({
    name,
    onView,
    onEdit,
    onArchive,
    children,
}: {
    name: string;
    onView: () => void;
    onEdit: () => void;
    onArchive: () => void;
    /** More items of the menu. */
    children?: ReactNode;
}) {
    return (
        <div className="flex justify-end">
            <ViewButton name={name} onClick={onView} />
            <RowMenu name={name}>
                <DropdownMenuItem onSelect={onEdit}>
                    <Pencil aria-hidden={true} className="size-4" />
                    Edit
                </DropdownMenuItem>
                {children}
                <DropdownMenuItem onSelect={onArchive} className={dangerItem}>
                    <Archive aria-hidden={true} className="size-4" />
                    Archive
                </DropdownMenuItem>
            </RowMenu>
        </div>
    );
}

/** An archived item, as every page lists it. */
type ArchivedItem = {
    id: number;
    name: string;
    archived: string | null;
    archived_by: string | null;
};

/** The archived items of a page, each with only Restore in its menu. */
export function ArchivedTable<Item extends ArchivedItem>({
    label,
    rows,
    empty,
    onView,
    onRestore,
    show = (row) => row.name,
}: {
    label: string;
    rows: Item[];
    /** How an item looks, when it is more than its name. */
    show?: (row: Item) => ReactNode;
    empty: string;
    onView: (row: Item) => void;
    onRestore: (row: Item) => void;
}) {
    return (
        <CatalogTable
            label={label}
            columns={[
                ['Item', ''],
                ['Archived by', 'w-[30%]'],
                ['Status', 'w-[16%]'],
                ['Actions', 'w-[16%]'],
            ]}
            minWidth="min-w-[640px]"
            empty={rows.length > 0 ? null : empty}
        >
            {rows.map((row) => (
                <tr key={row.id}>
                    <NameCell name={show(row)} withImage={false} />
                    <td className="p-3 text-sm">
                        <span className="block font-semibold">
                            {row.archived_by ?? 'Not recorded'}
                        </span>
                        <span className="block text-[13px] text-quiet">
                            {row.archived}
                        </span>
                    </td>
                    <td className="p-3">
                        <Badge label="Archived" tone="slate" />
                    </td>
                    <td className="py-3 pr-5 pl-3">
                        <div className="flex justify-end">
                            <ViewButton
                                name={row.name}
                                onClick={() => onView(row)}
                            />
                            <RowMenu name={row.name}>
                                <DropdownMenuItem
                                    onSelect={() => onRestore(row)}
                                >
                                    <RotateCcw
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Restore
                                </DropdownMenuItem>
                            </RowMenu>
                        </div>
                    </td>
                </tr>
            ))}
        </CatalogTable>
    );
}

/** "Archived by Lea Gomez on Dec 20, 2026". */
export const archivedText = (item: ArchivedItem) =>
    `Archived${item.archived_by ? ` by ${item.archived_by}` : ''} on ${item.archived}`;

/** The window of an archived item, with the way back. */
export function ArchivedWindow({
    item,
    onClose,
    onRestore,
}: {
    item: ArchivedItem | null;
    onClose: () => void;
    onRestore: () => void;
}) {
    return (
        <CatalogDrawer
            open={item !== null}
            mode="view"
            title={item?.name ?? ''}
            description={item ? archivedText(item) : undefined}
            processing={false}
            onClose={onClose}
            onSubmit={onClose}
            viewAction={<StaffButton onClick={onRestore}>Restore</StaffButton>}
        >
            <ViewFacts
                items={[
                    [
                        'Status',
                        <Badge key="status" label="Archived" tone="slate" />,
                    ],
                    ['When restored', 'Back on this page'],
                ]}
            />
        </CatalogDrawer>
    );
}

/** What a window says about an item, a line for each. */
export function ViewFacts({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="divide-y divide-neutral-200 border-y border-neutral-200 text-sm">
            {items.map(([label, value], index) => (
                <div
                    key={`${label}-${index}`}
                    className="flex items-start justify-between gap-6 py-2.5"
                >
                    <dt className="shrink-0 text-[13px] text-quiet">{label}</dt>
                    <dd className="min-w-0 text-right font-semibold break-words">
                        {value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

type Question = {
    title: string;
    description?: string;
    /** What it does, line by line, for a larger change. */
    happens?: string[];
    confirm: string;
    tone?: 'danger' | 'solid';
    onConfirm: () => void;
};

/** One window that asks before a change of a page. A question can lead to another. */
export function useAsk() {
    const [asking, setAsking] = useState<Question | null>(null);
    const confirm = () => {
        setAsking(null);
        asking?.onConfirm();
    };

    return {
        ask: setAsking,
        dialog: asking?.happens ? (
            <FormDialog
                title={asking.title}
                confirm={asking.confirm}
                back="Cancel"
                className="sm:max-w-[432px]"
                processing={false}
                onOpenChange={() => setAsking(null)}
                onSubmit={confirm}
            >
                <WhatHappens items={asking.happens} />
            </FormDialog>
        ) : (
            <ConfirmDialog
                open={asking !== null}
                title={asking?.title ?? ''}
                description={asking?.description}
                confirm={asking?.confirm ?? ''}
                tone={asking?.tone}
                onClose={() => setAsking(null)}
                onConfirm={confirm}
            />
        ),
    };
}

/** The window that asks before an archived item is brought back. */
export function RestoreDialog({
    name,
    description = 'It returns to this page, hidden. Show it when it is ready.',
    url,
    onClose,
}: {
    /** The item asked about, or null while the window is closed. */
    name: string | null;
    description?: string;
    url: string;
    onClose: () => void;
}) {
    return (
        <ConfirmDialog
            open={name !== null}
            title={name === null ? '' : asks('Restore', name)}
            description={description}
            confirm="Restore"
            tone="solid"
            onClose={onClose}
            onConfirm={() => {
                router.post(url, {}, { preserveScroll: true });
                onClose();
            }}
        />
    );
}

/** Asks before an archived item of the catalog is brought back. */
export function useRestore() {
    const [asking, setAsking] = useState<{
        name: string;
        url: string;
        text: string;
    } | null>(null);

    return {
        /** `type` is brand, product, project, service or a list's key. */
        ask: (item: ArchivedItem, type: string, text: string) =>
            setAsking({
                name: item.name,
                url: restore({ type, id: item.id }).url,
                text,
            }),
        dialog: (
            <RestoreDialog
                name={asking?.name ?? null}
                description={asking?.text}
                url={asking?.url ?? ''}
                onClose={() => setAsking(null)}
            />
        ),
    };
}
