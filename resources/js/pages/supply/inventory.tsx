import { Head, router } from '@inertiajs/react';
import {
    Archive,
    ClipboardList,
    Pencil,
    Plus,
    Search,
    SlidersHorizontal,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Options } from '@/components/staff/inquiry-table';
import { StockAction } from '@/components/staff/inventory-actions';
import type { StockActionName } from '@/components/staff/inventory-actions';
import {
    AddItem,
    AddMaterial,
    AddStone,
    EditDetails,
    EditStone,
    FurnitureForm,
} from '@/components/staff/inventory-forms';
import {
    Badges,
    badgesOf,
    ItemPhoto,
    PieceView,
    RowView,
} from '@/components/staff/inventory-view';
import { Paging } from '@/components/staff/paging';
import {
    dangerItem,
    NoMenu,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    EmptyRow,
    inputClass,
    labelClass,
    PageHead,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { inventory as inventoryPage } from '@/routes/supply';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type {
    InventoryChoices,
    InventoryRow,
    StockPiece,
} from '@/types/supply';

type Filters = {
    show: string;
    search: string;
    type: string;
    state: string;
};

type Props = {
    filters: Filters;
    shows: Option[];
    types: Option[];
    states: Option[];
    paging: PagingData;
    rows: InventoryRow[];
    choices: InventoryChoices;
};

/** The window that is open. */
type Opened =
    | { window: 'add' | 'furniture' | 'material' }
    /** From the view of a stone, it starts with that stone and goes back to it. */
    | { window: 'stone'; from?: InventoryRow }
    | { window: 'view' | 'edit'; row: InventoryRow }
    | {
          window: 'piece' | 'details' | StockActionName;
          row: InventoryRow;
          piece: StockPiece;
      };

const link = (filters: Filters) =>
    inventoryPage({
        query: Object.fromEntries(
            Object.entries(filters).filter(
                ([key, value]) =>
                    value !== '' && !(key === 'show' && value === 'all'),
            ),
        ),
    });

/** What had the focus. For an item of a row's menu, the dots that opened it. */
const focused = () => {
    const menu = document.activeElement?.closest('[role=menu]');

    return menu
        ? document.getElementById(menu.getAttribute('aria-labelledby') ?? '')
        : (document.activeElement as HTMLElement | null);
};

/** The inventory: stones, returned furniture and materials in one list. */
export default function Inventory({
    filters,
    shows,
    types,
    states,
    paging,
    rows,
    choices,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [opened, setOpened] = useState<Opened | null>(null);
    const opener = useRef<HTMLElement | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const open = (next: Opened) => {
        if (opened === null) {
            opener.current = focused();
        }

        setOpened(next);
    };
    const close = (stays: boolean) => {
        if (!stays) {
            setOpened(null);
            // One window can open another, so the last one does not know what opened the first.
            setTimeout(() => opener.current?.focus());
        }
    };
    const go = (next: Partial<Filters>) => {
        clearTimeout(timer.current);
        router.get(
            link({ ...filters, ...next }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const addButton = (size: 'base' | 'bar') => (
        <StaffButton size={size} onClick={() => open({ window: 'add' })}>
            <Plus aria-hidden={true} className="size-4" />
            Add item
        </StaffButton>
    );

    /** The dots of one piece, or of a row that is one piece. */
    const pieceMenu = (row: InventoryRow, piece: StockPiece) => {
        const editsFurniture = row.kind === 'furniture' && row.edit !== null;
        const editsDetails = row.kind === 'stone' && piece.can_edit;
        const hasLevel = row.kind === 'material';

        return (
            (piece.can_count ||
                piece.can_damage ||
                editsFurniture ||
                editsDetails ||
                hasLevel) && (
                <RowMenu name={piece.code ?? row.name}>
                    {editsFurniture && (
                        <DropdownMenuItem
                            onSelect={() => open({ window: 'edit', row })}
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                            Edit furniture
                        </DropdownMenuItem>
                    )}
                    {piece.can_count && (
                        <DropdownMenuItem
                            onSelect={() =>
                                open({ window: 'count', row, piece })
                            }
                        >
                            <ClipboardList
                                aria-hidden={true}
                                className="size-4"
                            />
                            Record a count
                        </DropdownMenuItem>
                    )}
                    {editsDetails && (
                        <DropdownMenuItem
                            onSelect={() =>
                                open({ window: 'details', row, piece })
                            }
                        >
                            <Pencil aria-hidden={true} className="size-4" />
                            Edit details
                        </DropdownMenuItem>
                    )}
                    {hasLevel && (
                        <DropdownMenuItem
                            onSelect={() =>
                                open({ window: 'level', row, piece })
                            }
                        >
                            <SlidersHorizontal
                                aria-hidden={true}
                                className="size-4"
                            />
                            Low-stock level
                        </DropdownMenuItem>
                    )}
                    {piece.can_damage && (
                        <DropdownMenuItem
                            onSelect={() =>
                                open({ window: 'damaged', row, piece })
                            }
                            className={dangerItem}
                        >
                            <TriangleAlert
                                aria-hidden={true}
                                className="size-4"
                            />
                            Mark damaged
                        </DropdownMenuItem>
                    )}
                    {editsFurniture && (
                        <DropdownMenuItem
                            onSelect={() =>
                                open({ window: 'archive', row, piece })
                            }
                            className={dangerItem}
                        >
                            <Archive aria-hidden={true} className="size-4" />
                            Archive
                        </DropdownMenuItem>
                    )}
                </RowMenu>
            )
        );
    };
    /** Stones have their dots in the view, beside each piece. */
    const rowMenu = (row: InventoryRow) =>
        row.kind !== 'stone' &&
        row.pieces.length > 0 &&
        pieceMenu(row, row.pieces[0]);

    const rowActions = (
        row: InventoryRow,
    ): (false | [string, () => void])[] => {
        const [piece] = row.pieces;

        if (row.kind === 'stone') {
            return [
                row.edit !== null && [
                    'Edit stone',
                    () => open({ window: 'edit', row }),
                ],
                choices.stones.some(
                    (stone) => stone.value === String(row.product_id),
                ) && ['Add more', () => open({ window: 'stone', from: row })],
            ];
        }

        if (row.kind === 'furniture') {
            return row.edit === null || !piece
                ? []
                : [
                      [
                          'Archive',
                          () => open({ window: 'archive', row, piece }),
                      ],
                      ['Edit furniture', () => open({ window: 'edit', row })],
                  ];
        }

        return piece
            ? [
                  piece.can_count && [
                      'Record a count',
                      () => open({ window: 'count', row, piece }),
                  ],
                  [
                      'Low-stock level',
                      () => open({ window: 'level', row, piece }),
                  ],
                  piece.can_damage && [
                      'Mark damaged',
                      () => open({ window: 'damaged', row, piece }),
                  ],
              ]
            : [];
    };

    const back = () => open({ window: 'add' });

    return (
        <>
            <Head title="Inventory" />
            <PageHead title="Inventory" action={addButton('base')}>
                Stones, returned furniture and materials, all in one list.
                Stones of the same size and finish are counted together.
            </PageHead>

            <div className="mb-6 flex flex-col gap-3 max-lg:mt-5 lg:mb-4 lg:flex-row lg:items-center lg:justify-between lg:gap-4">
                <div className="relative lg:max-w-[400px] lg:min-w-40 lg:flex-1">
                    <Search
                        aria-hidden={true}
                        className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                    />
                    <input
                        type="search"
                        value={search}
                        placeholder="Product name or number"
                        aria-label="Search inventory"
                        onChange={(event) => {
                            const value = event.target.value;
                            setSearch(value);
                            clearTimeout(timer.current);
                            timer.current = setTimeout(
                                () => go({ search: value }),
                                300,
                            );
                        }}
                        className={cn(inputClass, 'pl-10')}
                    />
                </div>
                <div className="flex flex-col gap-3 lg:flex-row xl:gap-4">
                    <Filter
                        id="show"
                        label="Show"
                        value={filters.show}
                        options={shows}
                        onChange={(show) =>
                            go({ show, search, type: '', state: '' })
                        }
                    />
                    {types.length > 0 && (
                        <Filter
                            id="type"
                            label={
                                filters.show === 'stones'
                                    ? 'Stone type'
                                    : 'Type'
                            }
                            value={filters.type}
                            all="All types"
                            options={types}
                            onChange={(type) => go({ search, type })}
                        />
                    )}
                    <Filter
                        id="state"
                        label="State"
                        value={filters.state}
                        all="All"
                        options={states}
                        onChange={(state) => go({ search, state })}
                    />
                </div>
            </div>

            <div
                id="stock"
                className="mb-28 scroll-mt-20 rounded-md border border-neutral-200 lg:mb-0"
            >
                {rows.length === 0 ? (
                    <EmptyRow>
                        {filters.search || filters.type || filters.state
                            ? 'Nothing matches. Try another search or filter.'
                            : 'Nothing here yet. Add an item to start.'}
                    </EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[29%] pl-5')}
                                    >
                                        Product
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[11%]')}
                                    >
                                        Kind
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Details
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[11%]')}
                                    >
                                        In stock
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[17%]')}
                                    >
                                        State
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-28')}
                                    >
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {rows.map((row) => (
                                    <tr key={row.key}>
                                        <td className="py-3 pr-3 pl-5">
                                            <span className="flex items-center gap-3">
                                                <ItemPhoto
                                                    src={row.photo}
                                                    kind={row.kind}
                                                />
                                                <span className="min-w-0">
                                                    <span className="block font-semibold break-words">
                                                        {row.name}
                                                    </span>
                                                    {row.code && (
                                                        <span className="block text-[13px] text-quiet">
                                                            {row.code}
                                                        </span>
                                                    )}
                                                </span>
                                            </span>
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.kind_label}
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.details}
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.in_stock}
                                        </td>
                                        <td className="p-3">
                                            <span className="flex flex-wrap gap-1.5">
                                                <Badges
                                                    badges={badgesOf(row)}
                                                />
                                            </span>
                                        </td>
                                        <td className="py-1 pr-3">
                                            <span className="flex justify-end">
                                                <ViewButton
                                                    name={row.code ?? row.name}
                                                    onClick={() =>
                                                        open({
                                                            window: 'view',
                                                            row,
                                                        })
                                                    }
                                                />
                                                {rowMenu(row) || <NoMenu />}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {rows.map((row) => (
                                <li
                                    key={row.key}
                                    className="flex items-start gap-2 py-3 pr-2 pl-4"
                                >
                                    <button
                                        type="button"
                                        onClick={() =>
                                            open({ window: 'view', row })
                                        }
                                        className="flex min-w-0 flex-1 cursor-pointer items-start gap-3 rounded-xs text-left outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
                                    >
                                        <ItemPhoto
                                            src={row.photo}
                                            kind={row.kind}
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold break-words">
                                                {row.name}
                                            </span>
                                            <span className="block text-[13px] break-words text-quiet">
                                                {[
                                                    row.kind_label,
                                                    row.code,
                                                    row.details,
                                                    `${row.in_stock} in stock`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </span>
                                            <span className="mt-1.5 flex flex-wrap gap-1.5">
                                                <Badges
                                                    badges={badgesOf(row)}
                                                />
                                            </span>
                                        </span>
                                    </button>
                                    {rowMenu(row)}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="stock" />
            </div>

            <ActionBar>{addButton('bar')}</ActionBar>

            {opened?.window === 'add' && (
                <AddItem
                    onChoose={(kind) => open({ window: kind })}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'stone' && (
                <AddStone
                    choices={choices}
                    product={opened.from && String(opened.from.product_id)}
                    onBack={
                        opened.from
                            ? () => open({ window: 'view', row: opened.from! })
                            : back
                    }
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'furniture' && (
                <FurnitureForm
                    choices={choices}
                    onBack={back}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'material' && (
                <AddMaterial
                    materials={choices.materials}
                    onBack={back}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'view' && (
                <RowView
                    row={opened.row}
                    actions={rowActions(opened.row)}
                    menu={(piece) => pieceMenu(opened.row, piece)}
                    onView={(piece) =>
                        open({ window: 'piece', row: opened.row, piece })
                    }
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'piece' && (
                <PieceView
                    row={opened.row}
                    piece={opened.piece}
                    actions={[
                        opened.row.edit !== null && [
                            'Edit stone',
                            () => open({ window: 'edit', row: opened.row }),
                        ],
                        opened.piece.can_edit && [
                            'Edit details',
                            () => open({ ...opened, window: 'details' }),
                        ],
                        opened.piece.can_count && [
                            'Record a count',
                            () => open({ ...opened, window: 'count' }),
                        ],
                    ]}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'edit' &&
                opened.row.kind === 'stone' &&
                opened.row.edit && (
                    <EditStone
                        product={opened.row.product_id}
                        stone={opened.row.edit}
                        choices={choices}
                        onOpenChange={close}
                    />
                )}
            {opened?.window === 'edit' &&
                opened.row.kind === 'furniture' &&
                opened.row.edit && (
                    <FurnitureForm
                        piece={opened.row.pieces[0]}
                        furniture={opened.row.edit}
                        choices={choices}
                        onOpenChange={close}
                    />
                )}
            {opened?.window === 'details' && (
                <EditDetails
                    piece={opened.piece}
                    name={opened.row.name}
                    finishes={
                        choices.stones.find(
                            (stone) =>
                                stone.value === String(opened.row.product_id),
                        )?.finishes ?? []
                    }
                    onOpenChange={close}
                />
            )}
            {(opened?.window === 'count' ||
                opened?.window === 'damaged' ||
                opened?.window === 'level' ||
                opened?.window === 'archive') && (
                <StockAction
                    row={opened.row}
                    piece={opened.piece}
                    action={opened.window}
                    onOpenChange={close}
                />
            )}
        </>
    );
}

Inventory.layout = {
    breadcrumbs: [{ title: 'Inventory', href: inventoryPage() }],
};

/** A dropdown beside the search, with its name in front. */
function Filter({
    id,
    label,
    value,
    all,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    /** The first option, for none picked. */
    all?: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <div className="relative flex items-center gap-2.5 lg:gap-2">
            <label
                htmlFor={id}
                className={cn(
                    labelClass, // Beside the menu there is no room for the names below 1280px.
                    'whitespace-nowrap max-lg:w-[88px] lg:max-xl:sr-only',
                )}
            >
                {label}
            </label>
            <div className="max-lg:min-w-0 max-lg:flex-1">
                <Select
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    // As wide as its longest option.
                    className="lg:w-auto"
                >
                    {all && <option value="">{all}</option>}
                    <Options options={options} />
                </Select>
            </div>
        </div>
    );
}
