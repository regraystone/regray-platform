import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ClipboardList,
    MapPin,
    Plus,
    Search,
    SlidersHorizontal,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Paging } from '@/components/staff/paging';
import {
    RowMenu,
    ViewButton,
    ViewDialog,
    ViewItem,
    ViewSection,
} from '@/components/staff/row-actions';
import { Select } from '@/components/staff/select';
import { FormDialog, LocationField } from '@/components/staff/supply-dialogs';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { inventory as inventoryPage, preorders } from '@/routes/supply';
import { count, damaged, move, store } from '@/routes/supply/inventory';
import { update as updateSupply } from '@/routes/supply/supplies';
import type { Option, Paging as PagingData } from '@/types/marketing';
import type { StockChoices, StockMovementRow, StockRow } from '@/types/supply';

type Filters = {
    tab: string;
    search: string;
    type: string;
    state: string;
    location: string;
};

type Props = {
    filters: Filters;
    tabs: { value: string; label: string; count: number | null }[];
    stats: {
        available: number;
        stones: number;
        reserved: number;
        orders: number;
        low: number;
        preorders: number;
        late: number;
    };
    paging: PagingData;
    rows: (StockRow | StockMovementRow)[];
    types: Option[];
    states: Option[];
    locations: string[];
    choices: StockChoices;
};

const link = (filters: Filters) =>
    inventoryPage({
        query: Object.fromEntries(
            Object.entries(filters).filter(
                ([key, value]) =>
                    value !== '' && !(key === 'tab' && value === 'slabs'),
            ),
        ),
    });

const plural = (n: number, one: string, many = `${one}s`) =>
    `${n} ${n === 1 ? one : many}`;

/**
 * The inventory: every natural stone slab with its own number, other stone
 * and supplies by quantity, and every movement.
 */
export default function Inventory({
    filters,
    tabs,
    stats,
    paging,
    rows,
    types,
    states,
    locations,
    choices,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [adding, setAdding] = useState(false);
    const [viewing, setViewing] = useState<StockRow | null>(null);
    const [acting, setActing] = useState<{
        row: StockRow;
        action: 'count' | 'move' | 'damaged' | 'level';
    } | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const go = (next: Partial<Filters>) =>
        router.get(
            link({ ...filters, ...next }).url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const movements = filters.tab === 'movements';
    const stock = movements ? [] : (rows as StockRow[]);

    const addButton = (size: 'base' | 'bar') => (
        <StaffButton size={size} onClick={() => setAdding(true)}>
            <Plus aria-hidden={true} className="size-4" />
            Add stock
        </StaffButton>
    );

    const menu = (row: StockRow) => (
        <RowMenu name={row.code ?? row.name}>
            <DropdownMenuItem
                onSelect={() => setActing({ row, action: 'count' })}
            >
                <ClipboardList aria-hidden={true} className="size-4" />
                Record a count
            </DropdownMenuItem>
            <DropdownMenuItem
                onSelect={() => setActing({ row, action: 'move' })}
            >
                <MapPin aria-hidden={true} className="size-4" />
                Move
            </DropdownMenuItem>
            {row.unit === null && !row.is_slab && (
                <DropdownMenuItem
                    onSelect={() => setActing({ row, action: 'level' })}
                >
                    <SlidersHorizontal aria-hidden={true} className="size-4" />
                    Low-stock level
                </DropdownMenuItem>
            )}
            <DropdownMenuItem
                onSelect={() => setActing({ row, action: 'damaged' })}
                className="text-red-700 focus:text-red-700"
            >
                <TriangleAlert aria-hidden={true} className="size-4" />
                Mark damaged
            </DropdownMenuItem>
        </RowMenu>
    );

    const amount = (row: StockRow, value: number) =>
        row.unit ? `${value} ${row.unit}` : `${value}`;

    return (
        <>
            <Head title="Inventory" />
            <PageHead title="Inventory" action={addButton('base')}>
                Every slab has its own number, size, location and photo. Other
                stones and supplies are counted by quantity. Furniture is never
                kept here.
            </PageHead>

            <div className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat
                    label="Available slabs"
                    value={stats.available}
                    note={plural(stats.stones, 'stone')}
                />
                <Stat
                    label="Reserved"
                    value={stats.reserved}
                    note={`For ${plural(stats.orders, 'paid order')}`}
                />
                <Stat
                    label="Low stock"
                    value={stats.low}
                    note="At or below its level"
                    warn={stats.low > 0}
                />
                <Link
                    href={preorders()}
                    className="rounded-md focus-visible:ring-2 focus-visible:ring-neutral-900"
                >
                    <Stat
                        label="Preorders"
                        value={stats.preorders}
                        note={
                            stats.late > 0 ? `${stats.late} late` : 'None late'
                        }
                        warn={stats.late > 0}
                    />
                </Link>
            </div>

            <nav
                aria-label="Inventory"
                className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.value}
                        href={link({
                            tab: tab.value,
                            search,
                            type: '',
                            state: '',
                            location: '',
                        })}
                        preserveState
                        preserveScroll
                        aria-current={
                            tab.value === filters.tab ? 'page' : undefined
                        }
                        className={tabClass(tab.value === filters.tab)}
                    >
                        {tab.label}
                        {tab.count !== null && <TabCount count={tab.count} />}
                    </Link>
                ))}
            </nav>

            <div className="my-4 grid gap-3 lg:my-6 lg:grid-cols-4">
                <Field id="search" label="Search">
                    <span className="relative block">
                        <Search
                            aria-hidden={true}
                            className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2"
                        />
                        <input
                            id="search"
                            type="search"
                            value={search}
                            placeholder={
                                filters.tab === 'slabs'
                                    ? 'Name or slab number'
                                    : 'Name'
                            }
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
                    </span>
                </Field>
                {(filters.tab === 'slabs' || filters.tab === 'other') && (
                    <Field id="type" label="Stone type">
                        <Select
                            id="type"
                            value={filters.type}
                            onChange={(event) =>
                                go({ type: event.target.value })
                            }
                        >
                            <option value="">All types</option>
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                )}
                {filters.tab === 'slabs' && (
                    <Field id="state" label="State">
                        <Select
                            id="state"
                            value={filters.state}
                            onChange={(event) =>
                                go({ state: event.target.value })
                            }
                        >
                            <option value="">All states</option>
                            {states.map((state) => (
                                <option key={state.value} value={state.value}>
                                    {state.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                )}
                {!movements && (
                    <Field id="location" label="Location">
                        <Select
                            id="location"
                            value={filters.location}
                            onChange={(event) =>
                                go({ location: event.target.value })
                            }
                        >
                            <option value="">All locations</option>
                            {locations.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                )}
            </div>

            <div
                id="stock"
                className="mb-28 scroll-mt-20 rounded-md border border-neutral-200 lg:mb-0"
            >
                {rows.length === 0 ? (
                    <EmptyRow>
                        {filters.search
                            ? 'Nothing matches. Try another search.'
                            : movements
                              ? 'No movements yet.'
                              : 'Nothing here yet. Add stock to start.'}
                    </EmptyRow>
                ) : movements ? (
                    <Movements rows={rows as StockMovementRow[]} />
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[28%] pl-5')}
                                    >
                                        {filters.tab === 'slabs'
                                            ? 'Slab'
                                            : filters.tab === 'other'
                                              ? 'Stone'
                                              : 'Supply'}
                                    </th>
                                    <th scope="col" className={thClass}>
                                        {filters.tab === 'slabs'
                                            ? 'Size'
                                            : 'In stock'}
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[14%]')}
                                    >
                                        {filters.tab === 'supplies'
                                            ? 'Out'
                                            : filters.tab === 'slabs'
                                              ? 'Finish'
                                              : 'Held'}
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[14%]')}
                                    >
                                        Location
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[14%]')}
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
                                {stock.map((row) => (
                                    <tr key={row.id}>
                                        <td className="py-3 pr-3 pl-5">
                                            <p className="truncate font-semibold">
                                                {row.name}
                                            </p>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.code ??
                                                    [row.type, row.finish]
                                                        .filter(Boolean)
                                                        .join(', ')}
                                                {row.held_for &&
                                                    row.reserved > 0 &&
                                                    `, for ${row.held_for}`}
                                            </p>
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.is_slab
                                                ? (row.size ?? '—')
                                                : amount(row, row.available)}
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.is_slab
                                                ? (row.finish ?? '—')
                                                : amount(
                                                      row,
                                                      filters.tab === 'supplies'
                                                          ? row.released
                                                          : row.reserved,
                                                  )}
                                        </td>
                                        <td className="p-3 text-sm">
                                            {row.location ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            <Badge {...row.state} />
                                        </td>
                                        <td className="py-1 pr-3">
                                            <span className="flex justify-end">
                                                <ViewButton
                                                    name={row.code ?? row.name}
                                                    onClick={() =>
                                                        setViewing(row)
                                                    }
                                                />
                                                {menu(row)}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {stock.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex items-start gap-2 py-3 pr-2 pl-4"
                                >
                                    <button
                                        type="button"
                                        onClick={() => setViewing(row)}
                                        className="min-w-0 flex-1 cursor-pointer text-left"
                                    >
                                        <span className="block font-semibold">
                                            {row.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {row.is_slab
                                                ? [
                                                      row.code,
                                                      row.size,
                                                      row.location,
                                                  ]
                                                      .filter(Boolean)
                                                      .join(', ')
                                                : `${amount(row, row.available)} in stock${row.location ? `, ${row.location}` : ''}`}
                                        </span>
                                        <span className="mt-1.5 block">
                                            <Badge {...row.state} />
                                        </span>
                                    </button>
                                    {menu(row)}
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

            {adding && (
                <AddStock
                    choices={choices}
                    tab={filters.tab}
                    onOpenChange={setAdding}
                />
            )}
            {acting && (
                <StockAction
                    key={`${acting.row.id}-${acting.action}`}
                    row={acting.row}
                    action={acting.action}
                    locations={choices.locations}
                    onOpenChange={(open) => !open && setActing(null)}
                />
            )}
            {viewing && (
                <ViewDialog
                    open
                    onOpenChange={(open) => !open && setViewing(null)}
                    title={viewing.code ?? viewing.name}
                    badge={<Badge {...viewing.state} />}
                    description={
                        viewing.code
                            ? `${viewing.name}${viewing.type ? `, ${viewing.type.toLowerCase()}` : ''}`
                            : (viewing.type ?? 'Counted by quantity')
                    }
                    footer={
                        <>
                            <StaffButton
                                variant="outline"
                                onClick={() => {
                                    setActing({ row: viewing, action: 'move' });
                                    setViewing(null);
                                }}
                            >
                                Move
                            </StaffButton>
                            <StaffButton
                                variant="outline"
                                onClick={() => {
                                    setActing({
                                        row: viewing,
                                        action: 'count',
                                    });
                                    setViewing(null);
                                }}
                            >
                                Record a count
                            </StaffButton>
                        </>
                    }
                >
                    {viewing.photo && (
                        <img
                            src={viewing.photo}
                            alt={`${viewing.code ?? viewing.name}`}
                            className="aspect-[4/3] w-full rounded-md object-cover"
                        />
                    )}
                    <ViewSection title="Details">
                        <Details
                            items={[
                                ['Size', viewing.size],
                                ['Finish', viewing.finish],
                                ['Location', viewing.location],
                                [
                                    'Available',
                                    viewing.is_slab
                                        ? null
                                        : amount(viewing, viewing.available),
                                ],
                                [
                                    'Held for orders',
                                    viewing.reserved > 0
                                        ? amount(viewing, viewing.reserved)
                                        : null,
                                ],
                                [
                                    'With projects',
                                    viewing.released > 0
                                        ? amount(viewing, viewing.released)
                                        : null,
                                ],
                                [
                                    'Damaged',
                                    viewing.damaged > 0
                                        ? amount(viewing, viewing.damaged)
                                        : null,
                                ],
                                [
                                    'Low-stock level',
                                    viewing.low_level === null
                                        ? null
                                        : String(viewing.low_level),
                                ],
                            ]}
                        />
                    </ViewSection>
                    <ViewSection title="Movements">
                        {viewing.movements.length === 0 ? (
                            <p className="text-quiet">No movements yet.</p>
                        ) : (
                            viewing.movements.map((movement) => (
                                <ViewItem
                                    key={movement.id}
                                    title={`${movement.type}, ${movement.quantity}${movement.reference ? `, ${movement.reference}` : ''}`}
                                    text={[
                                        movement.reason,
                                        [movement.by, movement.when]
                                            .filter(Boolean)
                                            .join(', '),
                                    ]
                                        .filter(Boolean)
                                        .join('. ')}
                                />
                            ))
                        )}
                    </ViewSection>
                </ViewDialog>
            )}
        </>
    );
}

Inventory.layout = {
    breadcrumbs: [{ title: 'Inventory', href: inventoryPage() }],
};

function Stat({
    label,
    value,
    note,
    warn = false,
}: {
    label: string;
    value: number;
    note: string;
    warn?: boolean;
}) {
    return (
        <div className="flex h-full flex-col gap-1 rounded-md border border-neutral-200 p-4">
            <span className="text-[13px] font-semibold text-quiet">
                {label}
            </span>
            <span className="text-2xl font-bold tracking-[-0.03em]">
                {value}
            </span>
            <span
                className={cn(
                    'text-[13px]',
                    warn ? 'text-amber-800' : 'text-quiet',
                )}
            >
                {note}
            </span>
        </div>
    );
}

function Details({ items }: { items: [string, string | null][] }) {
    const shown = items.filter(([, value]) => value !== null);

    return (
        <dl className="grid grid-cols-2 gap-x-4 gap-y-2">
            {shown.map(([label, value]) => (
                <div key={label}>
                    <dt className="text-[13px] text-quiet">{label}</dt>
                    <dd className="font-semibold">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

function Movements({ rows }: { rows: StockMovementRow[] }) {
    return (
        <>
            <table className="hidden w-full table-fixed border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[16%] pl-5')}>
                            When
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[24%]')}>
                            Stock
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[16%]')}>
                            Change
                        </th>
                        <th scope="col" className={thClass}>
                            Reason
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[14%]')}>
                            By
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200 text-sm">
                    {rows.map((row) => (
                        <tr key={row.id}>
                            <td className="py-3 pr-3 pl-5">{row.when}</td>
                            <td className="truncate p-3 font-semibold">
                                {row.stock}
                            </td>
                            <td className="p-3">
                                {row.type}, {row.quantity}
                            </td>
                            <td className="p-3">
                                {row.reason}
                                {row.reference && (
                                    <span className="text-quiet">
                                        {' '}
                                        ({row.reference})
                                    </span>
                                )}
                            </td>
                            <td className="truncate p-3">
                                {row.by ?? 'System'}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-neutral-200 lg:hidden">
                {rows.map((row) => (
                    <li key={row.id} className="p-4 text-sm">
                        <span className="block font-semibold">{row.stock}</span>
                        <span className="block">
                            {row.type}, {row.quantity}
                            {row.reference && `, ${row.reference}`}
                        </span>
                        <span className="block text-[13px] text-quiet">
                            {[row.reason, row.by, row.when]
                                .filter(Boolean)
                                .join('. ')}
                        </span>
                    </li>
                ))}
            </ul>
        </>
    );
}

/** Adds slabs, other stone or supplies. */
function AddStock({
    choices,
    tab,
    onOpenChange,
}: {
    choices: StockChoices;
    tab: string;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm<{
        kind: string;
        product_id: string;
        name: string;
        low_stock_level: string;
        variant_id: string;
        finish_id: string;
        width: string;
        length: string;
        thickness: string;
        count: string;
        unit: string;
        quantity: string;
        location: string;
        reason: string;
        photo: File | null;
    }>({
        kind:
            tab === 'other' ? 'other' : tab === 'supplies' ? 'supply' : 'slab',
        product_id: '',
        name: '',
        low_stock_level: '',
        variant_id: '',
        finish_id: '',
        width: '',
        length: '',
        thickness: '',
        count: '1',
        unit: 'sqm',
        quantity: '',
        location: '',
        reason: '',
        photo: null,
    });
    const { data, setData, errors } = form;
    const products =
        data.kind === 'slab'
            ? choices.slab
            : data.kind === 'other'
              ? choices.other
              : choices.supply;
    const variants =
        choices.slab.find((product) => product.value === data.product_id)
            ?.variants ?? [];
    const field = (id: keyof typeof data, label: string, input: ReactNode) => (
        <Field id={`add-${id}`} label={label} error={errors[id]}>
            {input}
        </Field>
    );
    const text = (
        id:
            | 'width'
            | 'length'
            | 'thickness'
            | 'count'
            | 'quantity'
            | 'low_stock_level',
    ) => (
        <input
            id={`add-${id}`}
            inputMode="decimal"
            value={data[id]}
            onChange={(event) => setData(id, event.target.value)}
            aria-invalid={!!errors[id]}
            className={inputClass}
        />
    );

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title="Add stock"
            description="What came in. Every slab gets its own number."
            confirm="Add to inventory"
            processing={form.processing}
            onSubmit={() =>
                form.submit(store(), {
                    preserveScroll: true,
                    forceFormData: data.photo !== null,
                    onSuccess: () => onOpenChange(false),
                })
            }
        >
            {field(
                'kind',
                'What came in',
                <Select
                    id="add-kind"
                    value={data.kind}
                    onChange={(event) =>
                        form.setData({
                            ...data,
                            kind: event.target.value,
                            product_id: '',
                            variant_id: '',
                        })
                    }
                >
                    <option value="slab">Natural stone slabs</option>
                    <option value="other">Other stone, by quantity</option>
                    <option value="supply">Installation supplies</option>
                </Select>,
            )}
            {field(
                'product_id',
                data.kind === 'supply' ? 'Supply' : 'Stone',
                <Select
                    id="add-product_id"
                    value={data.product_id}
                    onChange={(event) =>
                        form.setData({
                            ...data,
                            product_id: event.target.value,
                            variant_id: '',
                        })
                    }
                >
                    <option value="">
                        {data.kind === 'supply'
                            ? 'A new supply'
                            : 'Choose a stone'}
                    </option>
                    {products.map((product) => (
                        <option key={product.value} value={product.value}>
                            {product.label}
                        </option>
                    ))}
                </Select>,
            )}
            {data.kind === 'supply' && data.product_id === '' && (
                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
                    {field(
                        'name',
                        'Name, with how it is sold',
                        <input
                            id="add-name"
                            maxLength={150}
                            placeholder="Stone adhesive, 20 kg bag"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            aria-invalid={!!errors.name}
                            className={inputClass}
                        />,
                    )}
                    {field(
                        'low_stock_level',
                        'Low-stock level',
                        text('low_stock_level'),
                    )}
                </div>
            )}
            {data.kind === 'slab' &&
                variants.length > 0 &&
                field(
                    'variant_id',
                    'Catalog size',
                    <Select
                        id="add-variant_id"
                        value={data.variant_id}
                        onChange={(event) => {
                            const variant = variants.find(
                                (one) => one.value === event.target.value,
                            );
                            form.setData({
                                ...data,
                                variant_id: event.target.value,
                                width: variant?.width ?? data.width,
                                length: variant?.length ?? data.length,
                                thickness: variant?.thickness || data.thickness,
                            });
                        }}
                    >
                        <option value="">Another size</option>
                        {variants.map((variant) => (
                            <option key={variant.value} value={variant.value}>
                                {variant.label}
                            </option>
                        ))}
                    </Select>,
                )}
            {data.kind === 'slab' && (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {field('width', 'Width (m)', text('width'))}
                    {field('length', 'Length (m)', text('length'))}
                    {field('thickness', 'Thick (mm)', text('thickness'))}
                    {field('count', 'Slabs', text('count'))}
                </div>
            )}
            {data.kind !== 'supply' &&
                field(
                    'finish_id',
                    'Finish',
                    <Select
                        id="add-finish_id"
                        value={data.finish_id}
                        onChange={(event) =>
                            setData('finish_id', event.target.value)
                        }
                    >
                        <option value="">Not set</option>
                        {choices.finishes.map((finish) => (
                            <option key={finish.value} value={finish.value}>
                                {finish.label}
                            </option>
                        ))}
                    </Select>,
                )}
            {data.kind !== 'slab' && (
                <div className="grid grid-cols-2 gap-3">
                    {field('quantity', 'How much', text('quantity'))}
                    {data.kind === 'other' &&
                        field(
                            'unit',
                            'Counted in',
                            <Select
                                id="add-unit"
                                value={data.unit}
                                onChange={(event) =>
                                    setData('unit', event.target.value)
                                }
                            >
                                {choices.units.map((unit) => (
                                    <option key={unit.value} value={unit.value}>
                                        {unit.label}
                                    </option>
                                ))}
                            </Select>,
                        )}
                </div>
            )}
            <LocationField
                id="add-location"
                value={data.location}
                onChange={(value) => setData('location', value)}
                locations={choices.locations}
                error={errors.location}
            />
            {data.kind === 'slab' &&
                field(
                    'photo',
                    'Photo (optional)',
                    <input
                        id="add-photo"
                        type="file"
                        accept="image/*"
                        onChange={(event) =>
                            setData('photo', event.target.files?.[0] ?? null)
                        }
                        className="text-sm"
                    />,
                )}
            {field(
                'reason',
                'Note (optional)',
                <input
                    id="add-reason"
                    maxLength={500}
                    placeholder="Shipment of 6 slabs"
                    value={data.reason}
                    onChange={(event) => setData('reason', event.target.value)}
                    className={inputClass}
                />,
            )}
        </FormDialog>
    );
}

/** A count, a move, damage or a low-stock level for one row. */
function StockAction({
    row,
    action,
    locations,
    onOpenChange,
}: {
    row: StockRow;
    action: 'count' | 'move' | 'damaged' | 'level';
    locations: string[];
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        counted: row.is_slab ? '1' : String(row.available),
        location: row.location ?? '',
        quantity: row.is_slab ? '1' : '',
        reason: '',
        low_stock_level: row.low_level === null ? '' : String(row.low_level),
    });
    const name = row.code ?? row.name;
    const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
    const reason = (label: string, placeholder: string) => (
        <Field id="stock-reason" label={label} error={form.errors.reason}>
            <textarea
                id="stock-reason"
                required
                rows={3}
                maxLength={500}
                placeholder={placeholder}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
                aria-invalid={!!form.errors.reason}
                className={cn(inputClass, 'h-auto py-2.5')}
            />
        </Field>
    );

    if (action === 'move') {
        return (
            <FormDialog
                open
                onOpenChange={onOpenChange}
                title={`Move ${name}`}
                description={`It is at ${row.location ?? 'no set place'} now.`}
                confirm="Move"
                processing={form.processing}
                onSubmit={() => {
                    form.transform((data) => ({ location: data.location }));
                    form.submit(move(row.id), done);
                }}
            >
                <LocationField
                    id="move-location"
                    label="New location"
                    value={form.data.location}
                    onChange={(value) => form.setData('location', value)}
                    locations={locations}
                    error={form.errors.location}
                />
            </FormDialog>
        );
    }

    if (action === 'level') {
        return (
            <FormDialog
                open
                onOpenChange={onOpenChange}
                title={`Low-stock level of ${row.name}`}
                description="You get an alert when what is available drops to this level. Leave it empty for none."
                confirm="Save"
                processing={form.processing}
                onSubmit={() => {
                    form.transform((data) => ({
                        low_stock_level: data.low_stock_level,
                    }));
                    form.submit(updateSupply(row.product_id), done);
                }}
            >
                <Field
                    id="stock-level"
                    label="Low-stock level"
                    error={form.errors.low_stock_level}
                >
                    <input
                        id="stock-level"
                        inputMode="numeric"
                        value={form.data.low_stock_level}
                        onChange={(event) =>
                            form.setData('low_stock_level', event.target.value)
                        }
                        className={inputClass}
                    />
                </Field>
            </FormDialog>
        );
    }

    if (action === 'damaged') {
        return (
            <FormDialog
                open
                onOpenChange={onOpenChange}
                title={`Mark ${name} damaged`}
                description="It stays in the records but is no longer for sale. A slab held for an order is replaced by another one when there is one."
                confirm="Mark damaged"
                processing={form.processing}
                onSubmit={() => {
                    form.transform((data) => ({
                        quantity: data.quantity,
                        reason: data.reason,
                    }));
                    form.submit(damaged(row.id), done);
                }}
            >
                {!row.is_slab && (
                    <Field
                        id="stock-quantity"
                        label={`How much${row.unit ? ` (${row.unit})` : ''}`}
                        error={form.errors.quantity}
                    >
                        <input
                            id="stock-quantity"
                            inputMode="decimal"
                            required
                            value={form.data.quantity}
                            onChange={(event) =>
                                form.setData('quantity', event.target.value)
                            }
                            className={inputClass}
                        />
                    </Field>
                )}
                {reason('What happened', 'It cracked on the rack.')}
            </FormDialog>
        );
    }

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={`Record a count of ${name}`}
            description={
                row.is_slab
                    ? 'Enter 1 if the slab is there, or 0 if it is not.'
                    : `The records show ${row.available}${row.unit ? ` ${row.unit}` : ''} available.`
            }
            confirm="Save count"
            processing={form.processing}
            onSubmit={() => {
                form.transform((data) => ({
                    counted: data.counted,
                    reason: data.reason,
                }));
                form.submit(count(row.id), done);
            }}
        >
            <Field
                id="stock-counted"
                label="Counted"
                error={form.errors.counted}
            >
                <input
                    id="stock-counted"
                    inputMode="decimal"
                    required
                    value={form.data.counted}
                    onChange={(event) =>
                        form.setData('counted', event.target.value)
                    }
                    className={inputClass}
                />
            </Field>
            {reason('Why it is different', 'Found 2 more bags on shelf S-02.')}
        </FormDialog>
    );
}
