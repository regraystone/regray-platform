import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { FileText, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Select } from '@/components/staff/select';
import {
    ArrivalDialog,
    DateDialog,
    FormDialog,
} from '@/components/staff/supply-dialogs';
import {
    ActionBar,
    Badge,
    captionClass,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { inventory, releases } from '@/routes/supply';
import { ordered } from '@/routes/supply/preorders';
import {
    confirm,
    damaged,
    quantity as releaseQuantity,
    show,
    slabs as releaseSlabs,
    supply as releaseSupply,
    takeBack,
} from '@/routes/supply/releases';
import type {
    ReleaseLine,
    ReleaseOrder,
    ReleasedStock,
    ReleaseSupply,
} from '@/types/supply';

type Props = {
    order: ReleaseOrder;
    locations: string[];
    inquiry_url: string;
};

/** Releases one order's stone and supplies to its projects. */
export default function Release({ order, locations, inquiry_url }: Props) {
    const { reference } = order;
    const canRelease = order.blocker === null;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Material release', href: releases() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    const moveOn = order.can_confirm && (
        <StaffButton
            size="bar"
            onClick={() =>
                router.post(
                    confirm(reference).url,
                    {},
                    { preserveScroll: true },
                )
            }
        >
            Nothing left: move to Not started
        </StaffButton>
    );

    return (
        <>
            <Head title={`Material release, ${reference}`} />
            <PageHead
                title="Material release"
                badge={<Badge {...order.status} />}
                plain
                action={
                    <Link
                        href={inquiry_url}
                        className={staffButton({ variant: 'outline' })}
                    >
                        Open inquiry
                    </Link>
                }
            >
                {reference}
                {order.job_order && `, ${order.job_order.number}`}, for{' '}
                {order.client}.
                {order.target_date && ` Target date ${order.target_date}.`}
            </PageHead>
            <Link
                href={inquiry_url}
                className="mt-2 inline-block text-sm font-semibold underline underline-offset-4 lg:hidden"
            >
                Open inquiry
            </Link>

            {order.blocker && (
                <p className="mt-4 flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:mt-0 lg:mb-6 lg:px-5">
                    <TriangleAlert
                        aria-hidden={true}
                        className="mt-0.5 size-5 shrink-0"
                    />
                    <span>{order.blocker}</span>
                </p>
            )}

            <div
                className={cn(
                    'mt-6 grid gap-6 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start',
                    moveOn ? 'pb-28 lg:pb-0' : 'pb-6',
                )}
            >
                <div className="flex min-w-0 flex-col gap-6">
                    {order.projects.length === 0 ? (
                        <div className="rounded-md border border-neutral-200">
                            <EmptyRow>
                                Nothing on this order comes from the inventory.
                            </EmptyRow>
                        </div>
                    ) : (
                        order.projects.map((project) => (
                            <Panel
                                key={project.id}
                                boxed
                                title={project.name}
                                aside={project.service}
                                bodyClassName="divide-y divide-neutral-200"
                            >
                                {project.lines.map((line) => (
                                    <LineCard
                                        key={line.item_id}
                                        reference={reference}
                                        line={line}
                                        canRelease={canRelease}
                                        locations={locations}
                                    />
                                ))}
                                {project.supplies.length > 0 && (
                                    <Supplies
                                        reference={reference}
                                        supplies={project.supplies}
                                        canRelease={canRelease}
                                    />
                                )}
                            </Panel>
                        ))
                    )}
                </div>

                <div className="flex flex-col gap-6">
                    <Panel
                        boxed
                        title="Progress"
                        aside={`${order.progress.done} of ${order.progress.total} ready`}
                        bodyClassName="flex flex-col gap-3 p-5 text-sm"
                    >
                        {order.outstanding.length === 0 ? (
                            <p>Every material is released or has arrived.</p>
                        ) : (
                            <ul className="flex list-disc flex-col gap-1 pl-5">
                                {order.outstanding.map((left) => (
                                    <li key={left}>{left}</li>
                                ))}
                            </ul>
                        )}
                        <p className="text-quiet">
                            You can release part of an order. When nothing is
                            left, it moves to Not started and the Project
                            Coordinator takes over.
                        </p>
                        {moveOn && (
                            <div className="max-lg:hidden">{moveOn}</div>
                        )}
                    </Panel>

                    {order.job_order?.file && (
                        <Panel
                            boxed
                            title={`Job order ${order.job_order.number}`}
                            bodyClassName="p-5"
                        >
                            <a
                                href={order.job_order.file.url}
                                target="_blank"
                                rel="noreferrer"
                                className="flex items-center gap-3 rounded-md border border-neutral-200 p-3"
                            >
                                <FileText
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-semibold">
                                        {order.job_order.file.name}
                                    </span>
                                    <span className="text-[13px] text-quiet">
                                        {order.job_order.file.size}
                                    </span>
                                </span>
                            </a>
                        </Panel>
                    )}

                    <Panel
                        boxed
                        title="If something breaks"
                        bodyClassName="p-5"
                    >
                        <p className="text-sm text-quiet">
                            Report damage on the released stone. A replacement
                            is held from the inventory. With none, it becomes a
                            preorder. Finished furniture is ordered again from
                            its brand on the Preorders page.
                        </p>
                    </Panel>
                </div>
            </div>

            {moveOn && <ActionBar>{moveOn}</ActionBar>}
        </>
    );
}

Release.layout = {
    breadcrumbs: [{ title: 'Material release', href: releases() }],
};

/** One stone or piece of furniture: what it needs, what went out, and what to pick next. */
function LineCard({
    reference,
    line,
    canRelease,
    locations,
}: {
    reference: string;
    line: ReleaseLine;
    canRelease: boolean;
    locations: string[];
}) {
    const [damage, setDamage] = useState<ReleasedStock | null>(null);
    const [arriving, setArriving] = useState(false);
    const [dating, setDating] = useState(false);
    const preorder = line.preorders[0] ?? null;
    const waiting = preorder !== null;

    return (
        <div className="flex flex-col gap-3 px-5 py-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-semibold">{line.name}</p>
                    <p className="text-[13px] text-quiet">
                        Needs {line.need}
                        {line.details && `. ${line.details}`}
                    </p>
                </div>
                <Badge {...line.state} />
            </div>

            {line.released.map((one) => (
                <div
                    key={one.stock_item_id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-neutral-50 px-3 py-2 text-sm"
                >
                    <span className="min-w-0">
                        <span className="font-semibold">{one.label}</span>
                        {one.amount && `, ${one.amount}`}
                        {one.location && `, ${one.location}`}
                        {one.by && (
                            <span className="block text-[13px] text-quiet">
                                Released by {one.by}, {one.when}
                            </span>
                        )}
                    </span>
                    <StaffButton
                        variant="outline"
                        size="tap"
                        onClick={() => setDamage(one)}
                    >
                        Report damage
                    </StaffButton>
                </div>
            ))}

            {waiting && (
                <div className="flex flex-col gap-2 rounded-md border border-violet-200 bg-violet-50 px-3 py-2.5 text-sm text-violet-900">
                    <p>
                        {line.kind === 'furniture' && !preorder.ordered
                            ? `Not ordered from the brand yet.`
                            : `Preorder, expected ${preorder.expected ?? 'on a date not set yet'}.`}
                        {preorder.late && ' It is late.'}{' '}
                        {line.kind === 'furniture'
                            ? 'Check it when it arrives. It goes straight to the project.'
                            : 'When it arrives, add it here. It is held for this order.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {line.kind === 'furniture' && !preorder.ordered ? (
                            <StaffButton
                                size="tap"
                                onClick={() =>
                                    router.post(
                                        ordered(preorder.id).url,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Mark as ordered
                            </StaffButton>
                        ) : (
                            <StaffButton
                                size="tap"
                                onClick={() => setArriving(true)}
                            >
                                {line.kind === 'furniture'
                                    ? 'It arrived'
                                    : 'Stone arrived'}
                            </StaffButton>
                        )}
                        <StaffButton
                            variant="outline"
                            size="tap"
                            onClick={() => setDating(true)}
                        >
                            Change date
                        </StaffButton>
                    </div>
                </div>
            )}

            {line.kind === 'slab' && line.left > 0 && !waiting && (
                <SlabPicker
                    key={`${line.left}-${line.options.map((option) => option.id).join()}`}
                    reference={reference}
                    line={line}
                    canRelease={canRelease}
                />
            )}
            {line.kind === 'quantity' && line.left > 0 && !waiting && (
                <QuantityPicker
                    key={`${line.left}-${line.options.map((option) => option.id).join()}`}
                    reference={reference}
                    line={line}
                    canRelease={canRelease}
                />
            )}

            {damage && (
                <DamageDialog
                    reference={reference}
                    line={line}
                    stock={damage}
                    onOpenChange={(open) => !open && setDamage(null)}
                />
            )}
            {arriving && preorder && (
                <ArrivalDialog
                    preorder={{ ...preorder, name: line.name, kind: line.kind }}
                    locations={locations}
                    onOpenChange={setArriving}
                />
            )}
            {dating && preorder && (
                <DateDialog
                    preorder={preorder}
                    name={line.name}
                    onOpenChange={setDating}
                />
            )}
        </div>
    );
}

function NotInStock() {
    return (
        <p className="rounded-md border border-rose-200 bg-rose-50 px-3 py-2.5 text-sm text-rose-900">
            Not in stock. Add it on the{' '}
            <Link
                href={inventory()}
                className="font-semibold underline underline-offset-4"
            >
                Inventory
            </Link>{' '}
            page first, then release it here.
        </p>
    );
}

/** Picks the slabs to release. The ones held for this order come first. */
function SlabPicker({
    reference,
    line,
    canRelease,
}: {
    reference: string;
    line: ReleaseLine;
    canRelease: boolean;
}) {
    const form = useForm({
        item_id: line.item_id,
        slabs: line.options
            .filter((option) => option.held)
            .slice(0, line.left)
            .map((option) => option.id),
    });

    if (line.options.length === 0) {
        return <NotInStock />;
    }

    const toggle = (id: number, on: boolean) =>
        form.setData(
            'slabs',
            on
                ? [...form.data.slabs, id]
                : form.data.slabs.filter((one) => one !== id),
        );
    const picked = form.data.slabs.length;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(releaseSlabs(reference), { preserveScroll: true });
            }}
            className="flex flex-col gap-2"
        >
            <p className={captionClass}>
                Pick {line.left} {line.left === 1 ? 'slab' : 'slabs'}. Slabs
                from the same block match best.
            </p>
            <div className="grid gap-2 sm:grid-cols-2">
                {line.options.map((option) => {
                    const on = form.data.slabs.includes(option.id);

                    return (
                        <label
                            key={option.id}
                            className={cn(
                                'flex cursor-pointer items-start gap-3 rounded-md border px-3 py-2.5 text-sm',
                                on
                                    ? 'border-neutral-900 ring-1 ring-neutral-900'
                                    : 'border-neutral-200',
                            )}
                        >
                            <input
                                type="checkbox"
                                checked={on}
                                disabled={!on && picked >= line.left}
                                onChange={(event) =>
                                    toggle(option.id, event.target.checked)
                                }
                                className="mt-0.5 size-4 accent-neutral-900"
                            />
                            <span className="min-w-0">
                                <span className="block font-semibold">
                                    {option.label}
                                    {option.held && (
                                        <span className="ml-2 text-[12px] font-normal text-blue-700">
                                            Held for this order
                                        </span>
                                    )}
                                </span>
                                <span className="block text-[13px] text-quiet">
                                    {[
                                        option.size,
                                        option.finish,
                                        option.location,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            </span>
                        </label>
                    );
                })}
            </div>
            {form.errors.slabs && (
                <p className="text-sm text-red-700">{form.errors.slabs}</p>
            )}
            <div>
                <StaffButton
                    type="submit"
                    size="tap"
                    disabled={!canRelease || picked === 0 || form.processing}
                >
                    Release {picked} {picked === 1 ? 'slab' : 'slabs'}
                </StaffButton>
            </div>
        </form>
    );
}

/** Releases other stone, counted by quantity, from one of its rows. */
function QuantityPicker({
    reference,
    line,
    canRelease,
}: {
    reference: string;
    line: ReleaseLine;
    canRelease: boolean;
}) {
    const form = useForm({
        item_id: line.item_id,
        stock_item_id: line.options[0]?.id ?? 0,
        quantity: String(line.left),
    });

    if (line.options.length === 0) {
        return <NotInStock />;
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(releaseQuantity(reference), {
                    preserveScroll: true,
                });
            }}
            className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px_auto] sm:items-end"
        >
            <Field
                id={`from-${line.item_id}`}
                label="From"
                error={form.errors.stock_item_id}
            >
                <Select
                    id={`from-${line.item_id}`}
                    value={form.data.stock_item_id}
                    onChange={(event) =>
                        form.setData(
                            'stock_item_id',
                            Number(event.target.value),
                        )
                    }
                >
                    {line.options.map((option) => (
                        <option key={option.id} value={option.id}>
                            {option.label}, {option.available} {line.unit}
                            {option.held ? ' (held)' : ''}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field
                id={`amount-${line.item_id}`}
                label={`Amount (${line.unit})`}
                error={form.errors.quantity}
            >
                <input
                    id={`amount-${line.item_id}`}
                    inputMode="decimal"
                    value={form.data.quantity}
                    onChange={(event) =>
                        form.setData('quantity', event.target.value)
                    }
                    aria-invalid={!!form.errors.quantity}
                    className={inputClass}
                />
            </Field>
            <StaffButton
                type="submit"
                disabled={!canRelease || form.processing}
            >
                Release
            </StaffButton>
        </form>
    );
}

/** The supplies the installers listed for this project. */
function Supplies({
    reference,
    supplies,
    canRelease,
}: {
    reference: string;
    supplies: ReleaseSupply[];
    canRelease: boolean;
}) {
    const [back, setBack] = useState<ReleaseSupply | null>(null);
    const action = (supply: ReleaseSupply) =>
        supply.left > 0 ? (
            supply.in_stock + 0.001 >= supply.left ? (
                <StaffButton
                    size="tap"
                    disabled={!canRelease}
                    onClick={() =>
                        router.post(
                            releaseSupply({
                                inquiry: reference,
                                supply: supply.id,
                            }).url,
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Release {supply.left}
                </StaffButton>
            ) : (
                <span className="text-[13px] text-rose-700">
                    {Math.round((supply.left - supply.in_stock) * 100) / 100}{' '}
                    short. Add it to the inventory first.
                </span>
            )
        ) : supply.extra > 0 ? (
            <Badge label={`${supply.extra} not needed`} tone="amber" />
        ) : (
            <Badge label="Released" tone="green" />
        );

    return (
        <div className="px-5 py-4">
            <p className="mb-2 font-semibold">Supplies for the installers</p>
            <table className="hidden w-full table-fixed border-collapse text-sm sm:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'pl-0')}>
                            Supply
                        </th>
                        <th scope="col" className={cn(thClass, 'w-20')}>
                            Needs
                        </th>
                        <th scope="col" className={cn(thClass, 'w-24')}>
                            In stock
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[38%]')}>
                            <span className="sr-only">Release</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {supplies.map((supply) => (
                        <tr key={supply.id}>
                            <td className="py-2.5 pr-3">
                                <p className="truncate font-semibold">
                                    {supply.name}
                                </p>
                                <p className="text-[13px] text-quiet">
                                    Listed by {supply.added_by}, {supply.added}
                                    {supply.out > 0 &&
                                        `. ${supply.released} out`}
                                </p>
                            </td>
                            <td className="p-3">{supply.need}</td>
                            <td className="p-3">{supply.in_stock}</td>
                            <td className="py-2.5 pl-3">
                                <span className="flex flex-wrap items-center justify-end gap-2">
                                    {action(supply)}
                                    {supply.out > 0 && (
                                        <StaffButton
                                            variant="outline"
                                            size="tap"
                                            onClick={() => setBack(supply)}
                                        >
                                            Take back
                                        </StaffButton>
                                    )}
                                </span>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="flex flex-col gap-3 sm:hidden">
                {supplies.map((supply) => (
                    <li
                        key={supply.id}
                        className="flex flex-col gap-2 rounded-md border border-neutral-200 p-3 text-sm"
                    >
                        <span className="font-semibold">{supply.name}</span>
                        <span className="text-[13px] text-quiet">
                            Needs {supply.need}, {supply.in_stock} in stock
                            {supply.out > 0 && `, ${supply.released} out`}
                        </span>
                        <span className="flex flex-wrap items-center gap-2">
                            {action(supply)}
                            {supply.out > 0 && (
                                <StaffButton
                                    variant="outline"
                                    size="tap"
                                    onClick={() => setBack(supply)}
                                >
                                    Take back
                                </StaffButton>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
            {back && (
                <TakeBackDialog
                    reference={reference}
                    supply={back}
                    onOpenChange={(open) => !open && setBack(null)}
                />
            )}
        </div>
    );
}

/** Tools and unused supplies that come back to the inventory. */
function TakeBackDialog({
    reference,
    supply,
    onOpenChange,
}: {
    reference: string;
    supply: ReleaseSupply;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({ quantity: String(supply.out) });

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={`Take back ${supply.name}`}
            description={`${supply.released} went out. What comes back goes into the inventory again.`}
            confirm="Take back"
            processing={form.processing}
            onSubmit={() =>
                form.submit(
                    takeBack({ inquiry: reference, supply: supply.id }),
                    {
                        preserveScroll: true,
                        onSuccess: () => onOpenChange(false),
                    },
                )
            }
        >
            <Field
                id="back-quantity"
                label="How many came back"
                error={form.errors.quantity}
            >
                <input
                    id="back-quantity"
                    inputMode="decimal"
                    required
                    value={form.data.quantity}
                    onChange={(event) =>
                        form.setData('quantity', event.target.value)
                    }
                    aria-invalid={!!form.errors.quantity}
                    className={inputClass}
                />
            </Field>
        </FormDialog>
    );
}

/** Released stone that broke. A replacement is held, or it becomes a preorder. */
function DamageDialog({
    reference,
    line,
    stock,
    onOpenChange,
}: {
    reference: string;
    line: ReleaseLine;
    stock: ReleasedStock;
    onOpenChange: (open: boolean) => void;
}) {
    const spare = line.options.some((option) => !option.held);
    const form = useForm({
        item_id: line.item_id,
        stock_item_id: stock.stock_item_id,
        quantity: String(stock.max),
        reason: '',
        expected_at: '',
    });

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={`Report damage on ${stock.label}`}
            description={
                spare
                    ? 'It is marked damaged, and a replacement from the inventory is held for this order. Release it after.'
                    : 'It is marked damaged. There is no replacement in stock, so it becomes a preorder.'
            }
            confirm="Mark damaged"
            processing={form.processing}
            onSubmit={() =>
                form.submit(damaged(reference), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
        >
            {line.kind === 'quantity' && (
                <Field
                    id="damage-quantity"
                    label={`How much (${line.unit})`}
                    error={form.errors.quantity}
                >
                    <input
                        id="damage-quantity"
                        inputMode="decimal"
                        required
                        value={form.data.quantity}
                        onChange={(event) =>
                            form.setData('quantity', event.target.value)
                        }
                        aria-invalid={!!form.errors.quantity}
                        className={inputClass}
                    />
                </Field>
            )}
            <Field
                id="damage-reason"
                label="What happened"
                error={form.errors.reason}
            >
                <textarea
                    id="damage-reason"
                    required
                    rows={3}
                    maxLength={500}
                    placeholder="It cracked while it was cut."
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={cn(inputClass, 'h-auto py-2.5')}
                />
            </Field>
            {(!spare || form.errors.expected_at) && (
                <Field
                    id="damage-expected"
                    label="When a replacement arrives"
                    error={form.errors.expected_at}
                >
                    <input
                        id="damage-expected"
                        type="date"
                        value={form.data.expected_at}
                        onChange={(event) =>
                            form.setData('expected_at', event.target.value)
                        }
                        aria-invalid={!!form.errors.expected_at}
                        className={inputClass}
                    />
                </Field>
            )}
        </FormDialog>
    );
}
