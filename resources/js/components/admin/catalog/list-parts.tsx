import { router } from '@inertiajs/react';
import { Archive, Eye, ImageIcon, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { SearchField } from '@/components/admin/ui';
import { SwitchButton } from '@/components/admin/catalog/fields';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import {
    dangerItem,
    iconButton,
    RowMenu,
} from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import { EmptyRow, thClass } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/catalog';
import type { RouteDefinition } from '@/wayfinder';

/** The search box on the left of a list, and its filters on the right. */
export function ListToolbar({
    id,
    label,
    search,
    onSearch,
    children,
}: {
    id: string;
    label: string;
    search: string;
    onSearch: (value: string) => void;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
            <SearchField
                id={id}
                label={label}
                value={search}
                onChange={onSearch}
            />
            {children && (
                <div className="flex flex-col gap-3 sm:flex-row sm:justify-end">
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
}: {
    id: string;
    label: string;
    all: string;
    value: string | null;
    options: Option[];
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="sm:w-48">
            <label htmlFor={id} className="sr-only">
                {label}
            </label>
            <Select
                id={id}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value || null)}
            >
                <option value="">{all}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </Select>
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
                <div className="overflow-x-auto">
                    <table
                        className={cn(
                            'w-full table-fixed border-collapse',
                            minWidth,
                        )}
                    >
                        <thead>
                            <tr className="border-b border-neutral-200">
                                {columns.map(([name, width], index) => (
                                    <th
                                        key={name || `column-${index}`}
                                        scope="col"
                                        className={cn(
                                            thClass,
                                            'first:pl-5 last:pr-5',
                                            width,
                                        )}
                                    >
                                        {name || (
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        )}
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

/** A row's picture and name, the first cell of a row. */
export function NameCell({
    name,
    image,
    note,
    withImage = true,
}: {
    name: string;
    image?: string | null;
    note?: ReactNode;
    withImage?: boolean;
}) {
    return (
        <th scope="row" className="py-3 pr-3 pl-5 text-left font-normal">
            <span className="flex min-w-0 items-center gap-3">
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

/** Turns a row's item on or off. */
export function RowSwitch({
    name,
    on,
    route,
    disabled = false,
}: {
    name: string;
    on: boolean;
    route: RouteDefinition<'patch'>;
    disabled?: boolean;
}) {
    const [isSaving, setIsSaving] = useState(false);

    return (
        <SwitchButton
            on={on}
            label={`${name} is ${on ? 'on' : 'off'}`}
            disabled={disabled || isSaving}
            onClick={() =>
                router.patch(
                    route.url,
                    { on: !on },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setIsSaving(true),
                        onFinish: () => setIsSaving(false),
                    },
                )
            }
        />
    );
}

/** The eye, the pencil and the menu with Archive at the end of a row. */
export function RowActions({
    name,
    onView,
    onEdit,
    onArchive,
    archiveLabel = 'Archive',
    children,
}: {
    name: string;
    onView: () => void;
    onEdit: () => void;
    onArchive?: () => void;
    archiveLabel?: string;
    /** More items of the menu. */
    children?: ReactNode;
}) {
    return (
        <div className="flex justify-end">
            <button
                type="button"
                aria-label={`View ${name}`}
                onClick={onView}
                className={iconButton}
            >
                <Eye aria-hidden={true} className="size-4" />
            </button>
            <button
                type="button"
                aria-label={`Edit ${name}`}
                onClick={onEdit}
                className={iconButton}
            >
                <Pencil aria-hidden={true} className="size-4" />
            </button>
            {(onArchive || children) && (
                <RowMenu name={name}>
                    {children}
                    {onArchive && (
                        <DropdownMenuItem
                            onSelect={onArchive}
                            className={dangerItem}
                        >
                            <Archive aria-hidden={true} className="size-4" />
                            {archiveLabel}
                        </DropdownMenuItem>
                    )}
                </RowMenu>
            )}
        </div>
    );
}

/**
 * Asks before an item is archived. The server refuses one still in use, and
 * says to switch it off instead.
 */
export function useArchive() {
    const [asking, setAsking] = useState<{
        name: string;
        route: RouteDefinition<'delete'>;
        removes: boolean;
    } | null>(null);

    const dialog = (
        <ConfirmDialog
            open={asking !== null}
            title={
                asking
                    ? `${asking.removes ? 'Remove' : 'Archive'} ${asking.name}?`
                    : ''
            }
            description={
                asking?.removes
                    ? 'It leaves this list. It can be removed only while nothing uses it.'
                    : 'It leaves this page and the website. It can be archived only while nothing uses it; otherwise switch it off instead.'
            }
            confirm={asking?.removes ? 'Remove' : 'Archive'}
            onClose={() => setAsking(null)}
            onConfirm={() => {
                if (asking) {
                    router.delete(asking.route.url, { preserveScroll: true });
                }

                setAsking(null);
            }}
        />
    );

    return {
        ask: (
            name: string,
            route: RouteDefinition<'delete'>,
            removes = false,
        ) => setAsking({ name, route, removes }),
        dialog,
    };
}
