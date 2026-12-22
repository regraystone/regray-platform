import { Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { EmptyInquiryTab } from '@/components/staff/inquiry-documents';
import { QuoteButton } from '@/components/staff/quote-button';
import { Badge, Panel, staffButton, thClass } from '@/components/staff/ui';
import { WithdrawButton } from '@/components/staff/withdraw-button';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/sales/quotations';
import type { InquiryProgress, QuoteAction } from '@/types/sales';

const noteClass = 'rounded-md bg-neutral-100 px-4 py-3 break-words';

/** The latest quotation line by line, and every revision before it. */
export function InquiryQuotations({
    reference,
    progress,
    quote,
}: {
    reference: string;
    progress: Pick<InquiryProgress, 'quotations' | 'breakdown'>;
    /** For its sales person, who opens and changes them. Anyone else only reads. */
    quote?: QuoteAction;
}) {
    const { quotations, breakdown } = progress;
    const latest = quotations[0];

    if (!latest || !breakdown) {
        return (
            <EmptyInquiryTab
                title="No quotation yet"
                action={
                    quote &&
                    !quote.blocked && (
                        <QuoteButton reference={reference} quote={quote} />
                    )
                }
            >
                One quotation covers every project in the inquiry.
            </EmptyInquiryTab>
        );
    }

    const open = (revision: number) =>
        edit({ inquiry: reference, quotation: revision });
    const reasons = quotations.filter((row) => row.reason && row.said);

    return (
        <>
            <Panel
                boxed
                title={`Quotation ${latest.name}`}
                aside={<Badge {...latest.status} />}
            >
                {breakdown.notes.length > 0 && (
                    <div className="flex flex-col gap-3 border-b border-neutral-200 px-5 py-4">
                        {breakdown.notes.map((note) => (
                            <p key={note.label} className={noteClass}>
                                <strong>{note.label}:</strong> {note.text}
                            </p>
                        ))}
                    </div>
                )}
                {breakdown.items.length > 0 && (
                    <div className="overflow-x-auto border-b border-neutral-200">
                        <table className="w-full min-w-[640px] table-fixed border-collapse">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[48%] pl-5')}
                                    >
                                        Item
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(
                                            thClass,
                                            'w-[14%] text-right',
                                        )}
                                    >
                                        Quantity
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(
                                            thClass,
                                            'w-[18%] text-right',
                                        )}
                                    >
                                        Price
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(
                                            thClass,
                                            'pr-5 text-right',
                                        )}
                                    >
                                        Amount
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {breakdown.items.map((item, index) => (
                                    <tr key={index}>
                                        <th
                                            scope="row"
                                            className="py-3 pr-3 pl-5 text-left font-normal"
                                        >
                                            <span className="block font-semibold">
                                                {item.project}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {item.details}
                                            </span>
                                        </th>
                                        <td className="p-3 text-right whitespace-nowrap">
                                            {item.quantity}
                                        </td>
                                        <td className="p-3 text-right whitespace-nowrap">
                                            {item.price ?? 'Not set'}
                                        </td>
                                        <td className="py-3 pr-5 pl-3 text-right font-semibold whitespace-nowrap">
                                            {item.amount}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="flex flex-wrap justify-between gap-4 px-5 pt-3 pb-4">
                    <div className="order-last flex flex-[1_1_260px] flex-wrap items-end gap-2 lg:order-first">
                        {quote && (
                            <Link
                                href={open(latest.revision)}
                                className={staffButton({ size: 'tap' })}
                            >
                                Open {latest.name}
                            </Link>
                        )}
                        {latest.letter && (
                            <a
                                href={latest.letter.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'tap',
                                })}
                            >
                                <FileText
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Preview PDF
                            </a>
                        )}
                        {latest.withdraw && (
                            <WithdrawButton
                                reference={reference}
                                revision={latest.revision}
                                note={latest.withdraw}
                            />
                        )}
                    </div>
                    <dl className="flex-[1_1_100%] divide-y divide-dashed divide-neutral-300 lg:flex-[0_1_340px]">
                        {breakdown.costs.map((cost, index) => (
                            <div
                                key={index}
                                className="flex items-baseline justify-between gap-5 py-2.5"
                            >
                                <dt className="text-[13px] text-quiet">
                                    {cost.label}
                                </dt>
                                <dd className="font-semibold">{cost.value}</dd>
                            </div>
                        ))}
                        <div className="flex items-baseline justify-between gap-5 py-2.5">
                            <dt className="text-[13px] font-bold">Total</dt>
                            <dd className="text-lg font-semibold">
                                {latest.total}
                            </dd>
                        </div>
                        {latest.effect &&
                            (
                                [
                                    ['Paid so far', latest.effect.paid],
                                    [latest.effect.label, latest.effect.amount],
                                    ['New balance', latest.effect.balance],
                                ] as const
                            ).map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex items-baseline justify-between gap-5 py-2.5"
                                >
                                    <dt className="text-[13px] text-quiet">
                                        {label}
                                    </dt>
                                    <dd className="font-semibold">{value}</dd>
                                </div>
                            ))}
                    </dl>
                </div>
            </Panel>
            <Panel boxed title="Every revision">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[680px] table-fixed border-collapse">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[12%] pl-5')}
                                >
                                    Revision
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[14%]')}
                                >
                                    Sent
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[20%]')}
                                >
                                    Status
                                </th>
                                <th
                                    scope="col"
                                    className={cn(
                                        thClass,
                                        'w-[20%] text-right',
                                    )}
                                >
                                    Total
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[18%]')}
                                >
                                    Valid until
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'pr-5 text-right')}
                                >
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {quotations.map((row) => (
                                <tr key={row.id}>
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 pl-5 text-left font-bold"
                                    >
                                        {row.name}
                                    </th>
                                    <td className="p-3">
                                        {row.sent ?? 'Not sent'}
                                    </td>
                                    <td className="p-3">
                                        <Badge {...row.status} />
                                    </td>
                                    <td className="p-3 text-right font-semibold whitespace-nowrap">
                                        {row.total}
                                    </td>
                                    <td className="p-3 whitespace-nowrap">
                                        {row.valid_until ?? '—'}
                                    </td>
                                    <td className="py-3 pr-5 pl-3 text-right">
                                        {quote ? (
                                            <Link
                                                href={open(row.revision)}
                                                aria-label={`Open ${row.name}`}
                                                className={staffButton({
                                                    variant: 'outline',
                                                    size: 'tap',
                                                })}
                                            >
                                                Open
                                            </Link>
                                        ) : row.letter ? (
                                            <a
                                                href={row.letter.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                aria-label={`Preview ${row.name}`}
                                                className={staffButton({
                                                    variant: 'outline',
                                                    size: 'tap',
                                                })}
                                            >
                                                Preview
                                            </a>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {reasons.length > 0 && (
                    <div className="flex flex-col gap-3 border-t border-neutral-200 px-5 py-4">
                        {reasons.map((row) => (
                            <p key={row.id} className={noteClass}>
                                <strong>{row.said}:</strong> {row.reason}
                            </p>
                        ))}
                    </div>
                )}
            </Panel>
        </>
    );
}
