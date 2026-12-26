import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useEffect } from 'react';
import { Select } from '@/components/staff/select';
import { LocationField } from '@/components/staff/supply-dialogs';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { releases } from '@/routes/supply';
import { show, store } from '@/routes/supply/returns';
import type { ReturnOrder } from '@/types/supply';

type Props = {
    order: ReturnOrder;
    locations: string[];
    inquiry_url: string;
};

type Choice = 'back' | 'damaged' | 'used';

/**
 * What comes back from a cancelled order once its refund is paid. Supply
 * Operations decides where each released material goes. Cut or used
 * materials stay with the order.
 */
export default function Returns({ order, locations, inquiry_url }: Props) {
    const { reference } = order;
    const form = useForm({
        choices: Object.fromEntries(
            order.stone.map((row) => [row.key, 'back' as Choice]),
        ),
        amounts: Object.fromEntries(
            order.stone.map((row) => [row.key, String(row.max)]),
        ),
        places: Object.fromEntries(
            order.stone.map((row) => [row.key, row.location ?? '']),
        ),
        supplies: Object.fromEntries(
            order.supplies.map((row) => [String(row.id), '0']),
        ),
        note: '',
    });
    const { data } = form;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Material release', href: releases() },
                { title: `${reference} returns`, href: show(reference) },
            ],
        });
    }, [reference]);

    const back = order.stone.filter((row) => data.choices[row.key] === 'back');
    const damaged = order.stone.filter(
        (row) => data.choices[row.key] === 'damaged',
    );
    const used = order.stone.filter((row) => data.choices[row.key] === 'used');

    const submit = () => {
        form.transform((current) => ({
            stone: order.stone.map((row) => {
                const amount = row.is_slab
                    ? row.max
                    : Number(current.amounts[row.key] || 0);

                return {
                    inquiry_item_id: row.inquiry_item_id,
                    stock_item_id: row.stock_item_id,
                    back: current.choices[row.key] === 'back' ? amount : 0,
                    damaged:
                        current.choices[row.key] === 'damaged' ? amount : 0,
                    location: current.places[row.key] || null,
                };
            }),
            supplies: Object.fromEntries(
                Object.entries(current.supplies).map(([id, value]) => [
                    id,
                    Number(value || 0),
                ]),
            ),
            note: current.note,
        }));
        form.submit(store(reference));
    };

    const confirmButton = (size: 'base' | 'bar') => (
        <StaffButton
            size={size}
            disabled={!order.waiting || form.processing}
            onClick={submit}
        >
            Confirm the returns
        </StaffButton>
    );

    return (
        <>
            <Head title={`Returns, ${reference}`} />
            <PageHead
                title="Returns from a cancelled order"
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
                {reference}, {order.title}, for {order.client}.{' '}
                {order.refund_paid
                    ? 'The refund is paid. Check what came back, then choose where it goes.'
                    : 'The refund is not paid yet.'}
            </PageHead>

            {!order.waiting && (
                <p className="mt-4 flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:mt-0 lg:mb-6 lg:px-5">
                    <TriangleAlert
                        aria-hidden={true}
                        className="mt-0.5 size-5 shrink-0"
                    />
                    <span>
                        Returns are checked once the order is cancelled and its
                        refund is paid.
                    </span>
                </p>
            )}

            <div className="mt-6 grid gap-6 pb-28 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start lg:pb-0">
                <div className="flex min-w-0 flex-col gap-6">
                    <Panel
                        boxed
                        title="Stone"
                        aside={`${order.stone.length} released`}
                        bodyClassName="divide-y divide-neutral-200"
                    >
                        {order.stone.length === 0 ? (
                            <EmptyRow>No stone was released.</EmptyRow>
                        ) : (
                            order.stone.map((row) => (
                                <div
                                    key={row.key}
                                    className="grid gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_200px]"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            {row.name}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {row.project}
                                            {row.released &&
                                                `, released ${row.released}`}
                                            {!row.is_slab &&
                                                `, ${row.max} ${row.unit ?? ''}`}
                                        </p>
                                    </div>
                                    <Field
                                        id={`choice-${row.key}`}
                                        label="Where it goes"
                                    >
                                        <Select
                                            id={`choice-${row.key}`}
                                            value={data.choices[row.key]}
                                            onChange={(event) =>
                                                form.setData('choices', {
                                                    ...data.choices,
                                                    [row.key]: event.target
                                                        .value as Choice,
                                                })
                                            }
                                        >
                                            <option value="back">
                                                Back to stock
                                            </option>
                                            <option value="damaged">
                                                Damaged
                                            </option>
                                            <option value="used">
                                                Cut or used, stays
                                            </option>
                                        </Select>
                                    </Field>
                                    {data.choices[row.key] !== 'used' &&
                                        !row.is_slab && (
                                            <Field
                                                id={`amount-${row.key}`}
                                                label={`How much (${row.unit ?? ''})`}
                                            >
                                                <input
                                                    id={`amount-${row.key}`}
                                                    inputMode="decimal"
                                                    value={
                                                        data.amounts[row.key]
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'amounts',
                                                            {
                                                                ...data.amounts,
                                                                [row.key]:
                                                                    event.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                    className={inputClass}
                                                />
                                            </Field>
                                        )}
                                    {data.choices[row.key] === 'back' && (
                                        <LocationField
                                            id={`place-${row.key}`}
                                            label="Put it at"
                                            value={data.places[row.key]}
                                            onChange={(value) =>
                                                form.setData('places', {
                                                    ...data.places,
                                                    [row.key]: value,
                                                })
                                            }
                                            locations={locations}
                                        />
                                    )}
                                </div>
                            ))
                        )}
                    </Panel>

                    {order.supplies.length > 0 && (
                        <Panel
                            boxed
                            title="Supplies and tools"
                            bodyClassName="divide-y divide-neutral-200"
                        >
                            {order.supplies.map((row) => (
                                <div
                                    key={row.id}
                                    className="grid gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_160px] sm:items-end"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            {row.name}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {row.max} released to {row.project}.
                                            Opened bags stay out.
                                        </p>
                                    </div>
                                    <Field
                                        id={`supply-${row.id}`}
                                        label="Coming back"
                                    >
                                        <input
                                            id={`supply-${row.id}`}
                                            inputMode="decimal"
                                            value={
                                                data.supplies[String(row.id)]
                                            }
                                            onChange={(event) =>
                                                form.setData('supplies', {
                                                    ...data.supplies,
                                                    [String(row.id)]:
                                                        event.target.value,
                                                })
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                </div>
                            ))}
                        </Panel>
                    )}

                    <Field id="returns-note" label="Note (optional)">
                        <textarea
                            id="returns-note"
                            rows={3}
                            maxLength={500}
                            value={data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            className={cn(inputClass, 'h-auto py-2.5')}
                        />
                    </Field>
                </div>

                <div className="flex flex-col gap-6">
                    <Panel boxed title="Result" bodyClassName="p-5 text-sm">
                        <dl className="flex flex-col gap-2">
                            <div className="flex justify-between gap-3">
                                <dt className="text-quiet">Back to stock</dt>
                                <dd className="font-semibold">{back.length}</dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-quiet">Damaged</dt>
                                <dd className="font-semibold">
                                    {damaged.length}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-quiet">Cannot go back</dt>
                                <dd className="font-semibold">{used.length}</dd>
                            </div>
                        </dl>
                        <p className="mt-4 text-quiet">
                            Confirming moves the order to Cancelled. Back to
                            stock is available to every client. Damaged stays in
                            the records, not for sale. Cut or used stays with
                            this order.
                        </p>
                        <div className="mt-4 max-lg:hidden">
                            {confirmButton('base')}
                        </div>
                    </Panel>
                </div>
            </div>

            <ActionBar>{confirmButton('bar')}</ActionBar>
        </>
    );
}

Returns.layout = {
    breadcrumbs: [{ title: 'Material release', href: releases() }],
};
