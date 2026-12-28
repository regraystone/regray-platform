import { Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Select } from '@/components/staff/select';
import {
    AmountField,
    Choice,
    DateField,
    FormDialog,
    Next,
    ReasonField,
    Segments,
    Subject,
} from '@/components/staff/supply-window';
import { Field, FieldError } from '@/components/staff/ui';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { inventory } from '@/routes/supply';
import { arrived, date } from '@/routes/supply/preorders';
import {
    confirm as confirmOrder,
    damaged,
    release,
    takeBack,
    takeBackStone,
} from '@/routes/supply/releases';
import { store as storeReturns } from '@/routes/supply/returns';
import type {
    PreorderBrief,
    ReleasedStock,
    ReleaseLine,
    ReleaseOrder,
    ReleaseSupply,
    ReturnOrder,
} from '@/types/supply';

/**
 * Stone on preorder that arrived. It goes into the inventory, held for its
 * order.
 */
export function ArrivalDialog({
    reference,
    project,
    line,
    preorder,
    onOpenChange,
}: {
    reference: string;
    project: string;
    line: ReleaseLine;
    preorder: PreorderBrief;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        width: preorder.width,
        length: preorder.length,
        thickness: preorder.thickness,
        count: String(preorder.count),
    });
    const isMany = preorder.count > 1;

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Record arrival"
            description={`What came in for ${reference}.`}
            confirm="Record arrival"
            processing={form.processing}
            onSubmit={() => {
                form.transform(({ count, ...size }) =>
                    isMany ? { ...size, count } : size,
                );
                form.submit(arrived(preorder.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                });
            }}
        >
            <Subject
                photo={line.photo}
                name={line.name}
                text={project}
                facts={[
                    ['Quantity', preorder.quantity],
                    ['Expected', preorder.expected ?? 'No date'],
                ]}
            />
            {isMany && (
                <AmountField
                    id="arrived-count"
                    label="How many arrived"
                    hint={`Up to ${preorder.count}. The rest keeps waiting.`}
                    value={form.data.count}
                    onChange={(value) => form.setData('count', value)}
                    error={form.errors.count}
                />
            )}
            {line.kind === 'slab' && (
                <div>
                    <div className="grid grid-cols-3 gap-3">
                        <AmountField
                            id="arrived-width"
                            label="Width"
                            unit="m"
                            value={form.data.width}
                            onChange={(value) => form.setData('width', value)}
                            error={form.errors.width}
                        />
                        <AmountField
                            id="arrived-length"
                            label="Length"
                            unit="m"
                            value={form.data.length}
                            onChange={(value) => form.setData('length', value)}
                            error={form.errors.length}
                        />
                        <AmountField
                            id="arrived-thickness"
                            label="Thickness"
                            unit="mm"
                            value={form.data.thickness}
                            onChange={(value) =>
                                form.setData('thickness', value)
                            }
                            error={form.errors.thickness}
                        />
                    </div>
                    <p className="mt-2 text-[13px] text-quiet">
                        This is the size the client asked for. Change it if the
                        slabs are different.
                    </p>
                </div>
            )}
            <Next>
                It goes into the inventory, held for this order. Then you can
                release it.
            </Next>
        </FormDialog>
    );
}

/** A new arrival date, with why. Sales and the client hear both. */
export function DateDialog({
    preorder,
    name,
    onOpenChange,
}: {
    preorder: PreorderBrief;
    name: string;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        expected_at: preorder.expected_value ?? '',
        reason: '',
    });

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Change expected date"
            description="When the preorder arrives now."
            confirm="Save new date"
            disabled={form.data.expected_at === (preorder.expected_value ?? '')}
            processing={form.processing}
            onSubmit={() =>
                form.submit(date(preorder.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                })
            }
        >
            <Subject
                name={name}
                facts={[
                    ['Quantity', preorder.quantity],
                    ['Expected now', preorder.expected ?? 'No date'],
                ]}
            />
            <DateField
                id="preorder-date"
                label="New expected arrival"
                value={form.data.expected_at}
                onChange={(value) => form.setData('expected_at', value)}
                error={form.errors.expected_at}
            />
            <ReasonField
                label="Why the date changed"
                placeholder="The shipment missed its boat."
                value={form.data.reason}
                onChange={(value) => form.setData('reason', value)}
                error={form.errors.reason}
            />
            <Next>Sales and the client get the new date and your reason.</Next>
        </FormDialog>
    );
}

/** What of a line can go out now. While a preorder is on its way, only the stock held for it. */
const choicesOf = (line: ReleaseLine) =>
    line.kind === 'furniture' || line.left <= 0
        ? []
        : line.options.filter(
              (option) => option.held || line.preorders.length === 0,
          );

const isReady = (supply: ReleaseSupply) => supply.left > 0 && supply.short <= 0;

/** Whether the order has stone, or only supplies, that can go out. */
export function releasable(order: ReleaseOrder) {
    return {
        stone: order.projects.some((project) =>
            project.lines.some((line) => choicesOf(line).length > 0),
        ),
        supplies: order.projects.some((project) =>
            project.supplies.some(isReady),
        ),
    };
}

/** The errors no field shows, once each. */
function OtherErrors({
    errors,
    shown,
}: {
    errors: Record<string, string | undefined>;
    shown: RegExp;
}) {
    const rest = Object.keys(errors).filter((key) => !shown.test(key));

    return [...new Set(rest.map((key) => errors[key]))].map((error) => (
        <FieldError key={error} message={error} />
    ));
}

/** Releases what is ticked, of every project of the order, at once. */
export function ReleaseDialog({
    order,
    onOpenChange,
}: {
    order: ReleaseOrder;
    onOpenChange: (open: boolean) => void;
}) {
    const lines = order.projects
        .flatMap((project) => project.lines)
        .filter((line) => choicesOf(line).length > 0);
    const slabLines = lines.filter((line) => line.kind === 'slab');
    const quantityLines = lines.filter((line) => line.kind === 'quantity');
    const waiting = order.projects
        .flatMap((project) => project.supplies)
        .filter((supply) => supply.left > 0);
    const amountOf = (line: ReleaseLine) => {
        const first = choicesOf(line)[0];

        return {
            item_id: line.item_id,
            stock_item_id: first.id,
            quantity: String(Math.min(line.left, first.available)),
            on: true,
        };
    };
    const form = useForm({
        slabs: slabLines.map((line) => ({
            item_id: line.item_id,
            slabs: choicesOf(line)
                .filter((option) => option.held)
                .slice(0, line.left)
                .map((option) => option.id),
        })),
        quantities: quantityLines.map(amountOf),
        supplies: waiting.filter(isReady).map((supply) => supply.id),
    });
    // The order can change while the window is open, so only what it still offers counts as picked.
    const data = {
        slabs: slabLines.map((line) => ({
            item_id: line.item_id,
            slabs: (
                form.data.slabs.find((row) => row.item_id === line.item_id)
                    ?.slabs ?? []
            ).filter((id) => choicesOf(line).some((one) => one.id === id)),
        })),
        quantities: quantityLines.map((line) => {
            const row = form.data.quantities.find(
                (one) => one.item_id === line.item_id,
            );

            return row &&
                choicesOf(line).some((one) => one.id === row.stock_item_id)
                ? row
                : { ...amountOf(line), on: false };
        }),
        supplies: waiting
            .map((supply) => supply.id)
            .filter((id) => form.data.supplies.includes(id)),
    };
    const { stone, supplies } = releasable(order);
    const isPicked = (supply: ReleaseSupply) =>
        data.supplies.includes(supply.id);
    /** What the ticked supplies leave in stock for this one. Projects can need the same supply. */
    const stockFor = (supply: ReleaseSupply) =>
        waiting
            .filter(
                (other) =>
                    other.id !== supply.id &&
                    other.product_id === supply.product_id &&
                    isPicked(other),
            )
            .reduce((stock, other) => stock - other.left, supply.in_stock);
    const supplyText = (supply: ReleaseSupply) => {
        const stock = Math.round(Math.max(0, stockFor(supply)) * 100) / 100;

        if (stock >= supply.left) {
            return `${supply.left} to release, ${stock} in stock`;
        }

        return supply.in_stock >= supply.left
            ? `Needs ${supply.left}. What is in stock is picked for another project.`
            : `Needs ${supply.left}, ${stock} left in stock. ${Math.round((supply.left - stock) * 100) / 100} short.`;
    };
    const slabs = data.slabs.reduce((sum, row) => sum + row.slabs.length, 0);
    const amounts = data.quantities.filter((row) => row.on).length;
    const count = slabs + amounts + data.supplies.length;
    const noun =
        count === slabs
            ? lines.some((line) => line.returned)
                ? ['piece', 'pieces']
                : ['slab', 'slabs']
            : count === data.supplies.length
              ? ['supply', 'supplies']
              : ['material', 'materials'];
    const errors: Record<string, string | undefined> = form.errors;
    // Only the ticked rows are sent, so the server counts only those.
    const amountError = (item: number) =>
        errors[
            `quantities.${data.quantities.filter((row) => row.on).findIndex((row) => row.item_id === item)}.quantity`
        ];

    const submit = () => {
        form.transform(() => ({
            slabs: data.slabs.filter((row) => row.slabs.length > 0),
            quantities: data.quantities.filter((row) => row.on),
            supplies: data.supplies,
        }));
        form.submit(release(order.reference), {
            preserveScroll: true,
            // Also when it was blocked: the stock changed, so it starts again from what is there now.
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            wide
            title={`Release ${stone ? 'materials' : 'supplies'}`}
            description={`${order.reference}, ${order.client}. ${stone ? 'What is held for this order is ticked. To swap one, untick it first.' : 'You can release the rest later.'}`}
            summary={
                count === 0
                    ? 'Nothing picked yet'
                    : `${count} ${noun[count === 1 ? 0 : 1]} picked`
            }
            confirm={count === 0 ? 'Release' : `Release ${count}`}
            processing={form.processing}
            disabled={count === 0}
            onSubmit={submit}
        >
            {order.projects.map((project) => {
                const open = project.lines.filter((line) =>
                    lines.includes(line),
                );
                const listed = project.supplies.filter((supply) =>
                    waiting.includes(supply),
                );

                return (
                    (open.length > 0 || listed.length > 0) && (
                        <section
                            key={project.id}
                            aria-label={project.name}
                            className="rounded-md border border-neutral-200"
                        >
                            <h3 className="border-b border-neutral-200 bg-neutral-100 px-4 py-2.5 text-sm font-semibold">
                                {project.name}
                            </h3>
                            <div className="flex flex-col gap-5 p-4">
                                {open.map((line) => (
                                    <fieldset
                                        key={line.item_id}
                                        className="flex min-w-0 flex-col gap-2"
                                    >
                                        <LineLegend
                                            name={line.name}
                                            text={`Needs ${line.need}`}
                                            aside={
                                                line.kind === 'slab'
                                                    ? `${data.slabs.find((row) => row.item_id === line.item_id)?.slabs.length ?? 0} of ${line.left} picked`
                                                    : `${line.left} ${line.unit} left`
                                            }
                                        />
                                        {line.kind === 'slab' ? (
                                            <SlabChoices
                                                line={line}
                                                picked={
                                                    data.slabs.find(
                                                        (row) =>
                                                            row.item_id ===
                                                            line.item_id,
                                                    )?.slabs ?? []
                                                }
                                                elsewhere={data.slabs.flatMap(
                                                    (row) =>
                                                        row.item_id ===
                                                        line.item_id
                                                            ? []
                                                            : row.slabs,
                                                )}
                                                onPick={(picked) =>
                                                    form.setData(
                                                        'slabs',
                                                        data.slabs.map((row) =>
                                                            row.item_id ===
                                                            line.item_id
                                                                ? {
                                                                      ...row,
                                                                      slabs: picked,
                                                                  }
                                                                : row,
                                                        ),
                                                    )
                                                }
                                            />
                                        ) : (
                                            <QuantityChoice
                                                line={line}
                                                row={data.quantities.find(
                                                    (row) =>
                                                        row.item_id ===
                                                        line.item_id,
                                                )!}
                                                error={amountError(
                                                    line.item_id,
                                                )}
                                                onChange={(changes) =>
                                                    form.setData(
                                                        'quantities',
                                                        data.quantities.map(
                                                            (row) =>
                                                                row.item_id ===
                                                                line.item_id
                                                                    ? {
                                                                          ...row,
                                                                          ...changes,
                                                                      }
                                                                    : row,
                                                        ),
                                                    )
                                                }
                                            />
                                        )}
                                    </fieldset>
                                ))}
                                {listed.length > 0 && (
                                    <fieldset className="flex min-w-0 flex-col gap-2">
                                        <LineLegend
                                            name="Supplies"
                                            text="For the installers"
                                            aside={`${listed.filter(isPicked).length} of ${listed.length} picked`}
                                        />
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {listed.map((supply) => (
                                                <Choice
                                                    key={supply.id}
                                                    checked={isPicked(supply)}
                                                    disabled={
                                                        !isPicked(supply) &&
                                                        stockFor(supply) +
                                                            0.001 <
                                                            supply.left
                                                    }
                                                    onChange={(on) =>
                                                        form.setData(
                                                            'supplies',
                                                            on
                                                                ? [
                                                                      ...data.supplies,
                                                                      supply.id,
                                                                  ]
                                                                : data.supplies.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          supply.id,
                                                                  ),
                                                        )
                                                    }
                                                    title={supply.name}
                                                    text={supplyText(supply)}
                                                />
                                            ))}
                                        </div>
                                    </fieldset>
                                )}
                            </div>
                        </section>
                    )
                );
            })}
            {supplies && waiting.some((supply) => !isReady(supply)) && (
                <p className="text-sm text-quiet">
                    Short on something?{' '}
                    <Link
                        href={inventory()}
                        className="font-semibold text-neutral-950 underline underline-offset-4"
                    >
                        Add it to the inventory
                    </Link>{' '}
                    first.
                </p>
            )}
            <OtherErrors
                errors={errors}
                shown={/^quantities\.\d+\.quantity$/}
            />
        </FormDialog>
    );
}

/** A material in the Release window, with how much of it is picked. */
function LineLegend({
    name,
    text,
    aside,
}: {
    name: string;
    text: string;
    aside: string;
}) {
    return (
        <legend className="mb-2.5 w-full">
            <span className="flex items-baseline justify-between gap-3 text-sm">
                <span className="min-w-0 font-semibold break-words">
                    {name}
                </span>
                <span className="shrink-0 text-[13px] font-semibold">
                    {aside}
                </span>
            </span>
            <span className="block text-[13px] text-quiet">{text}</span>
        </legend>
    );
}

function SlabChoices({
    line,
    picked,
    elsewhere,
    onPick,
}: {
    line: ReleaseLine;
    picked: number[];
    /** Picked for the other lines. One slab goes to one of them. */
    elsewhere: number[];
    onPick: (picked: number[]) => void;
}) {
    return (
        <div className="grid gap-2 sm:grid-cols-2">
            {choicesOf(line).map((option) => {
                const on = picked.includes(option.id);
                const isTaken = elsewhere.includes(option.id);

                return (
                    <Choice
                        key={option.id}
                        checked={on}
                        disabled={
                            !on && (isTaken || picked.length >= line.left)
                        }
                        onChange={(checked) =>
                            onPick(
                                checked
                                    ? [...picked, option.id]
                                    : picked.filter((id) => id !== option.id),
                            )
                        }
                        title={option.label}
                        note={
                            isTaken
                                ? 'Picked for another line'
                                : option.held && 'Held for this order'
                        }
                        text={[option.size, option.finish]
                            .filter(Boolean)
                            .join(', ')}
                    />
                );
            })}
        </div>
    );
}

/** Other stone, counted by quantity, from one of its rows. */
function QuantityChoice({
    line,
    row,
    error,
    onChange,
}: {
    line: ReleaseLine;
    row: { stock_item_id: number; quantity: string; on: boolean };
    error?: string;
    onChange: (changes: Partial<typeof row>) => void;
}) {
    const id = line.item_id;

    return (
        <>
            <Choice
                checked={row.on}
                onChange={(on) => onChange({ on })}
                title="Release it now"
                text="Untick it to leave it for later."
            />
            {row.on && (
                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
                    <Field id={`from-${id}`} label="From">
                        <Select
                            id={`from-${id}`}
                            value={row.stock_item_id}
                            onChange={(event) =>
                                onChange({
                                    stock_item_id: Number(event.target.value),
                                })
                            }
                        >
                            {choicesOf(line).map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.label}, {option.available}{' '}
                                    {line.unit}
                                    {option.held ? ' (held)' : ''}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <AmountField
                        id={`amount-${id}`}
                        label="Amount"
                        unit={line.unit}
                        value={row.quantity}
                        onChange={(quantity) => onChange({ quantity })}
                        error={error}
                    />
                </div>
            )}
        </>
    );
}

/** An order with nothing in the inventory to release moves on. */
export function MoveOnDialog({
    reference,
    onOpenChange,
}: {
    reference: string;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({});

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Move to Not started?"
            description="Nothing is left to release."
            confirm="Move to Not started"
            processing={form.processing}
            onSubmit={() =>
                form.submit(confirmOrder(reference), {
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                })
            }
        >
            <Subject
                name={reference}
                text="Nothing on it is waiting for the inventory."
            />
            <Next>The Project Coordinator sets its schedule from here.</Next>
        </FormDialog>
    );
}

/** Supplies, or stone the order no longer needs, that come back to the inventory. */
export function TakeBackDialog({
    reference,
    ...props
}: { reference: string; onOpenChange: (open: boolean) => void } & (
    | { supply: ReleaseSupply }
    | { line: ReleaseLine; stock: ReleasedStock }
)) {
    if ('supply' in props) {
        const { supply, onOpenChange } = props;

        return (
            <TakeBack
                subject={
                    <Subject
                        name={supply.name}
                        facts={[
                            ['Released', supply.released],
                            ['Order needs', supply.need],
                        ]}
                    />
                }
                action={takeBack({ inquiry: reference, supply: supply.id })}
                data={{ quantity: String(supply.extra || supply.out) }}
                hint={`Up to ${supply.out} can come back.`}
                onOpenChange={onOpenChange}
            />
        );
    }

    const { line, stock, onOpenChange } = props;
    const isSlab = line.kind === 'slab';

    return (
        <TakeBack
            subject={
                <Subject
                    photo={line.photo}
                    name={stock.label}
                    text={isSlab ? line.name : null}
                    facts={
                        isSlab
                            ? []
                            : [
                                  ['Released', `${stock.max} ${line.unit}`],
                                  ['Not needed', `${line.extra} ${line.unit}`],
                              ]
                    }
                />
            }
            action={takeBackStone(reference)}
            data={{
                item_id: line.item_id,
                stock_item_id: stock.stock_item_id,
                quantity: isSlab
                    ? '1'
                    : String(Math.min(stock.max, line.extra)),
            }}
            whole={isSlab}
            unit={line.unit}
            hint={`Up to ${Math.min(stock.max, line.extra)} ${line.unit} can come back.`}
            onOpenChange={onOpenChange}
        />
    );
}

function TakeBack({
    subject,
    action,
    data,
    whole = false,
    unit,
    hint,
    onOpenChange,
}: {
    subject: ReactNode;
    action: ReturnType<typeof takeBackStone>;
    data: { quantity: string; item_id?: number; stock_item_id?: number };
    /** A slab always comes back whole. */
    whole?: boolean;
    unit?: string;
    hint: string;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm(data);

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Take back"
            description="Released, and back from the project."
            confirm="Take back"
            processing={form.processing}
            onSubmit={() =>
                form.submit(action, {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                })
            }
        >
            {subject}
            {whole ? (
                <FieldError message={form.errors.quantity} />
            ) : (
                <AmountField
                    id="back-quantity"
                    label="How much came back"
                    unit={unit}
                    hint={hint}
                    value={form.data.quantity}
                    onChange={(value) => form.setData('quantity', value)}
                    error={form.errors.quantity}
                />
            )}
            <Next>It goes into the inventory again, for any order.</Next>
        </FormDialog>
    );
}

/** Released stone that broke. A replacement is held, or it becomes a preorder. */
export function DamageDialog({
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
    const form = useForm({
        item_id: line.item_id,
        stock_item_id: stock.stock_item_id,
        quantity: String(stock.max),
        reason: '',
        expected_at: '',
    });
    const broke = Number(form.data.quantity) || stock.max;
    // How much has to be replaced, the same as the server works out.
    const lacks = Math.round(Math.min(broke, broke - line.surplus) * 100) / 100;
    const isCovered = lacks <= line.spare;

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Report damage"
            description={`Released to ${reference}, and broke after.`}
            confirm="Mark damaged"
            danger
            processing={form.processing}
            onSubmit={() =>
                form.submit(damaged(reference), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(() => onOpenChange(false)),
                })
            }
        >
            <Subject
                photo={line.photo}
                name={stock.label}
                text={
                    line.kind === 'slab'
                        ? line.name
                        : `${stock.max} ${line.unit} released`
                }
            />
            {line.kind === 'quantity' && (
                <AmountField
                    id="damage-quantity"
                    label="How much broke"
                    unit={line.unit}
                    value={form.data.quantity}
                    onChange={(value) => form.setData('quantity', value)}
                    error={form.errors.quantity}
                />
            )}
            <ReasonField
                label="What happened"
                placeholder="It cracked while it was cut."
                value={form.data.reason}
                onChange={(value) => form.setData('reason', value)}
                error={form.errors.reason}
            />
            {((lacks > 0 && !isCovered && !line.returned) ||
                form.errors.expected_at) && (
                <DateField
                    id="damage-expected"
                    label="When a replacement arrives"
                    value={form.data.expected_at}
                    onChange={(value) => form.setData('expected_at', value)}
                    error={form.errors.expected_at}
                />
            )}
            <Next>
                {lacks <= 0
                    ? 'The order has enough without it, so no replacement is needed.'
                    : isCovered
                      ? 'A replacement from the inventory is held for this order. Release it after.'
                      : line.returned
                        ? 'It was the only one, so nothing replaces it. Sales is told.'
                        : line.spare > 0
                          ? 'There is not enough in stock to replace all of it, so the rest becomes a preorder.'
                          : 'There is no replacement in stock, so it becomes a preorder.'}
            </Next>
        </FormDialog>
    );
}

type Fate = 'back' | 'damaged' | 'used';

/**
 * What comes back from a cancelled order once its refund is paid. Supply
 * Operations decides where each released material goes.
 */
export function ReturnsDialog({
    order,
    onOpenChange,
}: {
    order: ReturnOrder;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        stone: order.stone.map((row) => ({
            fate: 'back' as Fate,
            amount: String(row.max),
        })),
        supplies: Object.fromEntries(
            order.supplies.map((row) => [String(row.id), '0']),
        ),
        note: '',
    });
    const { data } = form;
    const errors: Record<string, string | undefined> = form.errors;
    const change = (
        index: number,
        changes: Partial<(typeof data.stone)[number]>,
    ) =>
        form.setData(
            'stone',
            data.stone.map((one, at) =>
                at === index ? { ...one, ...changes } : one,
            ),
        );

    const submit = () => {
        form.transform((current) => ({
            stone: order.stone.map((row, index) => {
                const { fate, amount } = current.stone[index];

                return {
                    inquiry_item_id: row.inquiry_item_id,
                    stock_item_id: row.stock_item_id,
                    back: fate === 'back' ? amount || 0 : 0,
                    damaged: fate === 'damaged' ? amount || 0 : 0,
                };
            }),
            supplies: Object.fromEntries(
                Object.entries(current.supplies).map(([id, value]) => [
                    id,
                    value || 0,
                ]),
            ),
            note: current.note,
        }));
        form.submit(storeReturns(order.reference), {
            onSuccess: unlessBlocked(() => onOpenChange(false)),
        });
    };

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            wide
            title="Check returns"
            description={`${order.reference}, ${order.client}. Choose where each released material goes.`}
            confirm="Confirm returns"
            processing={form.processing}
            onSubmit={submit}
        >
            {order.stone.map((row, index) => {
                const { fate, amount } = data.stone[index];
                const error =
                    errors[`stone.${index}.back`] ??
                    errors[`stone.${index}.damaged`];

                return (
                    <div
                        key={row.key}
                        className="flex min-w-0 flex-col gap-3.5 rounded-md border border-neutral-200 p-4"
                    >
                        <div className="text-sm">
                            <p className="font-semibold">{row.name}</p>
                            <p className="text-[13px] text-quiet">
                                {[
                                    row.project,
                                    row.released && `released ${row.released}`,
                                    !row.is_slab &&
                                        `${row.max} ${row.unit ?? ''}`,
                                ]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                        </div>
                        <Segments
                            name={`fate-${row.key}`}
                            label="Where it goes"
                            value={fate}
                            options={[
                                ['back', 'Back to stock'],
                                ['damaged', 'Damaged'],
                                ['used', 'Cut or used'],
                            ]}
                            onChange={(value) => change(index, { fate: value })}
                        />
                        {fate !== 'used' && !row.is_slab ? (
                            <AmountField
                                id={`amount-${row.key}`}
                                label="How much"
                                unit={row.unit}
                                hint={`${row.max} ${row.unit ?? ''} went out. The rest stays with the order.`}
                                value={amount}
                                onChange={(value) =>
                                    change(index, { amount: value })
                                }
                                error={error}
                            />
                        ) : (
                            <FieldError message={error} />
                        )}
                    </div>
                );
            })}
            {order.supplies.length > 0 && (
                <section
                    aria-label="Supplies"
                    className="rounded-md border border-neutral-200"
                >
                    <h3 className="border-b border-neutral-200 bg-neutral-100 px-4 py-2.5 text-sm font-semibold">
                        Supplies coming back
                    </h3>
                    <div className="divide-y divide-neutral-200">
                        {order.supplies.map((row) => (
                            <div
                                key={row.id}
                                className="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_160px]"
                            >
                                <div className="min-w-0 text-sm">
                                    <p className="font-semibold">{row.name}</p>
                                    <p className="text-[13px] text-quiet">
                                        {row.project}. Opened bags stay out.
                                    </p>
                                </div>
                                <AmountField
                                    id={`supply-${row.id}`}
                                    label="How many"
                                    unit={`of ${row.max}`}
                                    required={false}
                                    value={data.supplies[String(row.id)]}
                                    onChange={(value) =>
                                        form.setData('supplies', {
                                            ...data.supplies,
                                            [String(row.id)]: value,
                                        })
                                    }
                                    error={errors[`supplies.${row.id}`]}
                                />
                            </div>
                        ))}
                    </div>
                </section>
            )}
            <ReasonField
                id="returns-note"
                label="Note (optional)"
                placeholder="One corner is chipped."
                required={false}
                value={data.note}
                onChange={(value) => form.setData('note', value)}
                error={errors.note}
            />
            <OtherErrors
                errors={errors}
                shown={/^(note|supplies\.\d+|stone\.\d+\.(back|damaged))$/}
            />
            <Next>
                Back to stock is available to every order. Damaged is not for
                sale. The order moves to Cancelled.
            </Next>
        </FormDialog>
    );
}
