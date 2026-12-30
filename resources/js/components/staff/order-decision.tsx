import { Link, useForm } from '@inertiajs/react';
import { Eye, FileSignature, FileText, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    decisionBox,
    decisionSide,
    DialogButtons,
    Rows,
    sheetClass,
} from '@/components/staff/decision-parts';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    ActionBar,
    Badge,
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    FieldError,
    inputClass,
    labelClass,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { store } from '@/routes/records/checks';
import type { CheckItem, CheckLine, OrderCheck } from '@/types/records';

/** One order: its checklist, its items and the approval. */
export function OrderDecision({
    check,
    record_url,
}: {
    check: OrderCheck;
    /** Where an approval given outside the app is recorded, for a role that does not have it on the same page. */
    record_url?: string;
}) {
    const { money, verified, blocker } = check;
    const [isAsking, setIsAsking] = useState(false);
    const form = useForm<{ checks: string[]; note: string }>({
        checks: [],
        note: '',
    });
    const { data, setData, errors } = form;
    const isOpen = !verified && !blocker;
    const ticked = (key: string) => !isOpen || data.checks.includes(key);
    const done = check.checks.filter((line) => ticked(line.key)).length;
    const isReady = isOpen && done === check.checks.length;
    const progress = `${done} of ${check.checks.length} checked`;

    const approve = () =>
        form.submit(store(check.reference), {
            preserveScroll: 'errors',
            onSuccess: () => setIsAsking(false),
            // The checklist shows its own error, behind the window.
            onError: (wrong) => setIsAsking(!!wrong.note),
        });

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5 max-lg:contents">
                <section
                    aria-labelledby="order-title"
                    className="flex flex-col items-start justify-between gap-4 border-b border-neutral-200 pb-5 max-lg:order-1 lg:flex-row"
                >
                    <div className="min-w-0 flex-1">
                        <Badge {...check.status} />
                        <h2
                            id="order-title"
                            className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] lg:text-[22px]"
                        >
                            {check.reference}, {check.title}
                        </h2>
                        <p className="mt-0.5 text-sm text-quiet">
                            For {check.client}
                            {check.paid && (
                                <span className="max-lg:hidden">
                                    {' '}
                                    · paid {check.paid}
                                </span>
                            )}
                            {check.waiting && ` · waiting ${check.waiting}`}
                        </p>
                    </div>
                    <Link
                        href={check.url}
                        className={staffButton({
                            variant: 'outline',
                            size: 'tap',
                            className: 'shrink-0',
                        })}
                    >
                        <FileText aria-hidden={true} className="size-4" />
                        View inquiry
                    </Link>
                </section>

                <p className="flex items-center gap-3 rounded-md border border-sky-100 bg-sky-50 px-4 py-3 text-sm max-lg:order-2">
                    <Eye aria-hidden={true} className="size-5 shrink-0" />
                    You check the order. You cannot change its details, files,
                    quotation or payments.
                </p>

                <Panel
                    boxed
                    title="Checklist"
                    className="max-lg:order-4"
                    aside={
                        <span className="font-semibold text-neutral-950">
                            {progress}
                        </span>
                    }
                >
                    <ul className="divide-y divide-dashed divide-neutral-200 px-4 lg:px-5">
                        {check.checks.map((line) => (
                            <CheckRow
                                key={line.key}
                                line={line}
                                checked={ticked(line.key)}
                                disabled={!isOpen}
                                onChange={(on) =>
                                    setData(
                                        'checks',
                                        on
                                            ? [...data.checks, line.key]
                                            : data.checks.filter(
                                                  (key) => key !== line.key,
                                              ),
                                    )
                                }
                            />
                        ))}
                    </ul>
                    {errors.checks && (
                        <div className="px-5 pb-4">
                            <FieldError message={errors.checks} />
                        </div>
                    )}
                </Panel>

                <Items items={check.items} />
            </div>

            <div
                className={cn(
                    decisionSide,
                    'flex flex-col gap-5 max-lg:contents lg:-m-px lg:p-px',
                )}
            >
                <section
                    aria-labelledby="your-check"
                    className={cn(decisionBox, 'max-lg:order-3')}
                >
                    <div className="max-lg:hidden">
                        <h2 id="your-check" className={labelClass}>
                            {verified ? 'Order approved' : 'Your check'}
                        </h2>
                        <p className="mt-2.5 font-display text-[30px] leading-[1.1] font-semibold tracking-[-0.04em]">
                            {money.total}
                        </p>
                        <p className="mt-0.5 text-[13px] text-quiet">
                            Total, VAT included
                        </p>
                    </div>
                    <Rows
                        rows={[['Total, VAT included', money.total]]}
                        className="-mb-3 lg:hidden"
                    />
                    <Rows
                        rows={[
                            ['Received', money.received],
                            ['Balance', money.balance],
                            ...(money.status
                                ? [
                                      ['Payment status', money.status] as [
                                          string,
                                          string,
                                      ],
                                  ]
                                : []),
                        ]}
                        className="lg:rounded-md lg:bg-neutral-100 lg:px-3.5 lg:py-2"
                    />
                    {verified ? (
                        <>
                            <p className="text-sm">
                                {verified.by} approved it on {verified.when}. It
                                moved to For job order.
                            </p>
                            {verified.note && (
                                <div>
                                    <p className={labelClass}>
                                        Note for operations
                                    </p>
                                    <p className="mt-1.5 text-sm whitespace-pre-line">
                                        {verified.note}
                                    </p>
                                </div>
                            )}
                        </>
                    ) : (
                        <>
                            <StaffButton
                                size="bar"
                                className="max-lg:hidden"
                                disabled={!isReady}
                                onClick={() => setIsAsking(true)}
                            >
                                Approve order
                            </StaffButton>
                            <p
                                className={cn(
                                    'text-[13px] lg:-mt-1',
                                    blocker
                                        ? 'font-semibold text-amber-800'
                                        : 'text-quiet',
                                )}
                            >
                                {blocker ??
                                    'It asks you to confirm in a window first. Every item has to be checked.'}
                            </p>
                        </>
                    )}
                </section>

                {record_url && (
                    <Panel
                        boxed
                        title="Approval given outside the app"
                        className="max-lg:order-6"
                        bodyClassName="flex flex-col items-start gap-3.5 p-4 lg:p-5"
                    >
                        <p className="text-sm">
                            For a client who approves by phone or on paper.
                            Proof is required.
                        </p>
                        <Link
                            href={record_url}
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                            })}
                        >
                            <FileSignature
                                aria-hidden={true}
                                className="size-4"
                            />
                            Record an approval
                        </Link>
                    </Panel>
                )}
            </div>

            <Dialog open={isAsking} onOpenChange={setIsAsking}>
                <DialogContent className={cn(dialogClass, sheetClass)}>
                    <DialogTitle className={dialogTitleClass}>
                        Approve order {check.reference}?
                    </DialogTitle>
                    <DialogDescription className="text-sm text-neutral-700">
                        The order moves to For job order, and operations starts.
                    </DialogDescription>
                    <Rows
                        rows={[
                            ['Total, VAT included', money.total],
                            ['Received', money.received],
                            ['Checklist', progress],
                        ]}
                        className="rounded-md bg-neutral-100 px-3.5 py-1.5"
                    />
                    <Field
                        id="note"
                        label="Note for operations"
                        error={errors.note}
                        hint="Only operations can read this. Sales, Accounting and the client cannot."
                    >
                        <textarea
                            id="note"
                            rows={4}
                            maxLength={1000}
                            value={data.note}
                            placeholder="Optional"
                            onChange={(event) =>
                                setData('note', event.target.value)
                            }
                            aria-invalid={!!errors.note}
                            className={inputClass}
                        />
                    </Field>
                    <DialogButtons
                        confirm="Approve order"
                        disabled={form.processing}
                        onConfirm={approve}
                        onCancel={() => setIsAsking(false)}
                    />
                </DialogContent>
            </Dialog>

            {!verified && (
                <ActionBar>
                    <p className="flex items-center justify-between">
                        <span>Total</span>
                        <strong className="text-base font-semibold">
                            {money.total}
                        </strong>
                    </p>
                    <StaffButton
                        size="bar"
                        disabled={!isReady}
                        onClick={() => setIsAsking(true)}
                    >
                        Approve order
                    </StaffButton>
                </ActionBar>
            )}
        </>
    );
}

function CheckRow({
    line,
    checked,
    disabled,
    onChange,
}: {
    line: CheckLine;
    checked: boolean;
    disabled: boolean;
    onChange: (on: boolean) => void;
}) {
    const id = `check-${line.key}`;
    const isFile = line.link.url.startsWith('http');

    return (
        <li className="flex items-start gap-3 py-4">
            <input
                id={id}
                type="checkbox"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
                className="mt-0.5 size-5 shrink-0 cursor-pointer accent-neutral-900 disabled:cursor-default"
            />
            <div className="min-w-0 flex-1">
                <label
                    htmlFor={id}
                    className="relative block cursor-pointer text-[15px] font-semibold before:absolute before:inset-x-0 before:-inset-y-3 lg:text-sm"
                >
                    {line.title}
                </label>
                <p className="mt-0.5 text-[13px] text-quiet">{line.detail}</p>
                {line.warning && (
                    <p className="mt-1.5 flex items-center gap-1.5 text-[13px] font-semibold text-amber-800">
                        <TriangleAlert
                            aria-hidden={true}
                            className="size-4 shrink-0"
                        />
                        {line.warning}
                    </p>
                )}
            </div>
            <Open
                url={line.link.url}
                isFile={isFile}
                label={`${line.link.label}, ${line.title}`}
            >
                {line.link.label}
            </Open>
        </li>
    );
}

/** Opens a page of the inquiry, a file, or the items below. */
function Open({
    url,
    isFile,
    label,
    children,
}: {
    url: string;
    isFile: boolean;
    label: string;
    children: ReactNode;
}) {
    const className =
        'inline-flex min-h-11 min-w-11 shrink-0 items-center justify-end self-center text-sm font-semibold underline underline-offset-4 hover:text-neutral-600';

    return url.startsWith('/') ? (
        <Link href={url} aria-label={label} className={className}>
            {children}
        </Link>
    ) : (
        <a
            href={url}
            aria-label={label}
            className={className}
            {...(isFile ? { target: '_blank', rel: 'noreferrer' } : {})}
        >
            {children}
        </a>
    );
}

function Items({ items }: { items: CheckItem[] }) {
    return (
        <Panel
            boxed
            id="items"
            title="Items"
            className="max-lg:order-5"
            aside={`${items.length} ${items.length === 1 ? 'item' : 'items'}`}
        >
            {items.length === 0 ? (
                <EmptyRow>The approved quotation has no items.</EmptyRow>
            ) : (
                <>
                    <table className="hidden w-full table-fixed border-collapse lg:table">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[36%] pl-5')}
                                >
                                    Project
                                </th>
                                <th scope="col" className={thClass}>
                                    Stone
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[14%]')}
                                >
                                    Size
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[18%] pr-5')}
                                >
                                    Stock
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {items.map((item) => (
                                <tr key={item.id}>
                                    <td className="py-3 pr-3 pl-5">
                                        <div className="flex items-center gap-3">
                                            <ProjectPhoto
                                                src={item.photo}
                                                className="size-12"
                                            />
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold">
                                                    {item.project}
                                                </p>
                                                {item.service && (
                                                    <p className="truncate text-[13px] text-quiet">
                                                        {item.service}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="p-3">
                                        <p className="font-semibold">
                                            {item.name}
                                        </p>
                                        {item.details && (
                                            <p className="text-[13px] text-quiet">
                                                {item.details}
                                            </p>
                                        )}
                                    </td>
                                    <td className="p-3">{item.quantity}</td>
                                    <td className="py-3 pr-5 pl-3">
                                        <Stock item={item} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <ul className="divide-y divide-neutral-200 lg:hidden">
                        {items.map((item) => (
                            <li key={item.id} className="flex gap-3 p-4">
                                <ProjectPhoto
                                    src={item.photo}
                                    className="size-12"
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">
                                        {item.project}
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        {item.name}
                                        {item.details &&
                                            `, ${item.details}`}.{' '}
                                        {item.quantity}
                                    </p>
                                    <div className="mt-2">
                                        <Stock item={item} />
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Panel>
    );
}

function Stock({ item }: { item: CheckItem }) {
    return (
        <>
            <Badge label={item.stock.label} tone={item.stock.tone} />
            {item.stock.note && (
                <span className="mt-1 block text-[13px] text-quiet">
                    {item.stock.note}
                </span>
            )}
        </>
    );
}
