import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    AdminGrid,
    SearchField,
    SideCard,
    useListFilters,
} from '@/components/admin/ui';
import { Paging } from '@/components/staff/paging';
import { Select } from '@/components/staff/select';
import {
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { prices as pricesPage } from '@/routes/admin';
import { store } from '@/routes/admin/prices';
import type { Option, Paging as PagingData } from '@/types/marketing';

type Price = { price: string; unit: string; unit_value: string; from: string };

type Row = {
    key: string;
    name: string;
    detail: string | null;
    price: Price | null;
    next: Price | null;
    history: Price[];
};

/** One page of a table, 10 rows at a time. */
type Table = { rows: Row[]; paging: PagingData };

type Props = {
    filters: { q: string };
    stones: Table;
    work: Table;
    /** Every row, for the picker. */
    items: Row[];
    missing: number;
    units: Option[];
    today: string;
};

/** Product and service prices, which the AI quotation draft reads. Clients never see this list. */
export default function Prices({
    filters,
    stones,
    work,
    items,
    missing,
    units,
    today,
}: Props) {
    const { search, find } = useListFilters(pricesPage().url, filters);
    const [chosen, setChosen] = useState<Row | null>(null);
    const firstMissing = items.find((row) => !row.price && !row.next);

    return (
        <>
            <Head title="Price list" />
            <PageHead title="Price list">
                Prices for each stone size and each kind of work. A new price
                starts on its day; quotations keep the price they were made
                with. Clients never see this list.
            </PageHead>

            <AdminGrid
                side={
                    <ChangePrice
                        key={chosen?.key ?? 'none'}
                        row={chosen}
                        rows={items}
                        units={units}
                        today={today}
                        onPick={setChosen}
                    />
                }
            >
                {missing > 0 && firstMissing && (
                    <p className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        {missing} {missing === 1 ? 'item has' : 'items have'} no
                        price, so the AI draft leaves{' '}
                        {missing === 1 ? 'it' : 'them'} blank.
                        <StaffButton
                            variant="outline"
                            size="small"
                            onClick={() => setChosen(firstMissing)}
                        >
                            Add its price
                        </StaffButton>
                    </p>
                )}
                <SearchField
                    id="price-search"
                    label="Search by name"
                    value={search}
                    onChange={find}
                />
                <PriceTable
                    id="price-stones"
                    title="Stones"
                    first="Stone"
                    table={stones}
                    param="stones_page"
                    chosen={chosen}
                    onPick={setChosen}
                />
                <PriceTable
                    id="price-work"
                    title="Work"
                    first="Work"
                    table={work}
                    param="work_page"
                    chosen={chosen}
                    onPick={setChosen}
                />
            </AdminGrid>
        </>
    );
}

function PriceTable({
    id,
    title,
    first,
    table,
    param,
    chosen,
    onPick,
}: {
    id: string;
    title: string;
    first: string;
    table: Table;
    param: string;
    chosen: Row | null;
    onPick: (row: Row) => void;
}) {
    const { rows, paging } = table;

    return (
        <section
            id={id}
            aria-label={title}
            className="scroll-mt-20 rounded-md border border-neutral-200"
        >
            <div className="flex min-h-[54px] items-center justify-between border-b border-neutral-200 px-5 py-2">
                <h2 className="font-semibold">{title}</h2>
                <span className="text-[13px] text-quiet">{paging.total}</span>
            </div>
            {rows.length === 0 ? (
                <EmptyRow>Nothing matches.</EmptyRow>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[620px] table-fixed border-collapse">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                {[first, 'Price', 'Since', 'Next price'].map(
                                    (name, index) => (
                                        <th
                                            key={name}
                                            scope="col"
                                            className={cn(
                                                thClass,
                                                'first:pl-5 last:pr-5',
                                                index === 0 ? '' : 'w-[22%]',
                                            )}
                                        >
                                            {name}
                                        </th>
                                    ),
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {rows.map((row) => (
                                <tr
                                    key={row.key}
                                    className={cn(
                                        'cursor-pointer hover:bg-neutral-50',
                                        chosen?.key === row.key &&
                                            'bg-neutral-100',
                                    )}
                                    onClick={() => onPick(row)}
                                >
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 pl-5 text-left font-normal"
                                    >
                                        <button
                                            type="button"
                                            className="text-left font-semibold hover:underline"
                                            onClick={() => onPick(row)}
                                        >
                                            {row.name}
                                        </button>
                                        {row.detail && (
                                            <span className="block text-[13px] text-quiet">
                                                {row.detail}
                                            </span>
                                        )}
                                    </th>
                                    <td className="p-3 text-sm">
                                        {row.price ? (
                                            <>
                                                <span className="font-semibold">
                                                    {row.price.price}
                                                </span>
                                                <span className="block text-[13px] text-quiet">
                                                    per {row.price.unit}
                                                </span>
                                            </>
                                        ) : (
                                            <span className="text-amber-800">
                                                No price
                                            </span>
                                        )}
                                    </td>
                                    <td className="p-3 text-sm">
                                        {row.price?.from ?? '—'}
                                    </td>
                                    <td className="py-3 pr-5 pl-3 text-sm">
                                        {row.next
                                            ? `${row.next.price} from ${row.next.from}`
                                            : '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <div className="border-t border-neutral-200 empty:hidden">
                <Paging paging={paging} list={id} param={param} />
            </div>
        </section>
    );
}

function ChangePrice({
    row,
    rows,
    units,
    today,
    onPick,
}: {
    row: Row | null;
    rows: Row[];
    units: Option[];
    today: string;
    onPick: (row: Row | null) => void;
}) {
    const form = useForm({
        item: row?.key ?? '',
        unit: row?.price?.unit_value ?? row?.next?.unit_value ?? 'sqm',
        price: '',
        effective_from: today,
    });

    return (
        <>
            <SideCard
                title={
                    row
                        ? `Change ${row.name}${row.detail ? `, ${row.detail}` : ''}`
                        : 'Add a price'
                }
            >
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(store(), {
                            preserveScroll: true,
                            onSuccess: () => form.reset('price'),
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    {!row && (
                        <Field
                            id="price-item"
                            label="Stone or work"
                            error={form.errors.item}
                        >
                            <Select
                                id="price-item"
                                required
                                value={form.data.item}
                                onChange={(event) =>
                                    onPick(
                                        rows.find(
                                            (one) =>
                                                one.key === event.target.value,
                                        ) ?? null,
                                    )
                                }
                            >
                                <option value="">Choose one</option>
                                {rows.map((one) => (
                                    <option key={one.key} value={one.key}>
                                        {one.name}
                                        {one.detail ? `, ${one.detail}` : ''}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <Field
                            id="price-amount"
                            label="New price (₱)"
                            error={form.errors.price}
                        >
                            <input
                                id="price-amount"
                                type="number"
                                required
                                min="0.01"
                                step="0.01"
                                inputMode="decimal"
                                value={form.data.price}
                                onChange={(event) =>
                                    form.setData('price', event.target.value)
                                }
                                aria-invalid={!!form.errors.price}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id="price-unit"
                            label="Per"
                            error={form.errors.unit}
                        >
                            <Select
                                id="price-unit"
                                value={form.data.unit}
                                onChange={(event) =>
                                    form.setData('unit', event.target.value)
                                }
                            >
                                {units.map((unit) => (
                                    <option key={unit.value} value={unit.value}>
                                        {unit.label}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                    </div>
                    <Field
                        id="price-from"
                        label="Starts on"
                        error={form.errors.effective_from}
                    >
                        <input
                            id="price-from"
                            type="date"
                            required
                            min={today}
                            value={form.data.effective_from}
                            onChange={(event) =>
                                form.setData(
                                    'effective_from',
                                    event.target.value,
                                )
                            }
                            aria-invalid={!!form.errors.effective_from}
                            className={inputClass}
                        />
                    </Field>
                    <StaffButton
                        type="submit"
                        disabled={!form.data.item || form.processing}
                    >
                        Save new price
                    </StaffButton>
                </form>
            </SideCard>
            {row && (
                <SideCard title="Price history">
                    {row.history.length === 0 ? (
                        <p className="text-sm text-quiet">No price yet.</p>
                    ) : (
                        <ul className="flex flex-col divide-y divide-neutral-100 text-sm">
                            {row.history.map((price) => (
                                <li
                                    key={`${price.from}-${price.unit}`}
                                    className="flex justify-between gap-3 py-2"
                                >
                                    <span className="font-semibold">
                                        {price.price} per {price.unit}
                                    </span>
                                    <span className="text-quiet">
                                        from {price.from}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SideCard>
            )}
        </>
    );
}

Prices.layout = {
    breadcrumbs: [{ title: 'Price list', href: pricesPage() }],
};
