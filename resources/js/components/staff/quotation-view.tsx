import { Details } from '@/components/staff/details';
import { QuotationDrawings } from '@/components/staff/quotation-drawings';
import { Panel, thClass } from '@/components/staff/ui';
import { amountOf, centavos, pesos } from '@/lib/quotation-totals';
import type { Totals } from '@/lib/quotation-totals';
import { cn } from '@/lib/utils';
import type { QuotationDetail } from '@/types/quotation';

/** A quotation already sent, which can no longer be changed. */
export function QuotationView({
    quotation,
    totals,
}: {
    quotation: QuotationDetail;
    totals: Totals;
}) {
    const isUpload = quotation.source === 'upload';
    const names = [
        ...new Set(quotation.items.map((item) => item.project_name)),
    ];
    const right = cn(thClass, 'text-right');

    return (
        <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
            <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
                {!isUpload &&
                    names.map((name) => (
                        <Panel key={name} title={name}>
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse">
                                    <thead>
                                        <tr className="border-b border-neutral-200">
                                            <th
                                                scope="col"
                                                className={cn(thClass, 'pl-5')}
                                            >
                                                Item
                                            </th>
                                            <th scope="col" className={right}>
                                                Qty
                                            </th>
                                            <th scope="col" className={right}>
                                                Unit price
                                            </th>
                                            <th
                                                scope="col"
                                                className={cn(right, 'pr-5')}
                                            >
                                                Amount
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200">
                                        {quotation.items
                                            .filter(
                                                (item) =>
                                                    item.project_name === name,
                                            )
                                            .map((item, index) => (
                                                <tr key={index}>
                                                    <td className="py-3 pr-3 pl-5">
                                                        <p className="font-semibold">
                                                            {item.name}
                                                        </p>
                                                        <p className="text-[13px] text-quiet">
                                                            {[
                                                                item.details,
                                                                item.is_preorder
                                                                    ? `Preorder${item.expected ? `, expected ${item.expected}` : ''}`
                                                                    : '',
                                                                item.was,
                                                            ]
                                                                .filter(Boolean)
                                                                .join('. ')}
                                                        </p>
                                                    </td>
                                                    <td className="p-3 text-right whitespace-nowrap">
                                                        {item.quantity}{' '}
                                                        {item.unit}
                                                    </td>
                                                    <td className="p-3 text-right whitespace-nowrap">
                                                        {pesos(
                                                            centavos(
                                                                item.unit_price,
                                                            ),
                                                        )}
                                                    </td>
                                                    <td className="py-3 pr-5 pl-3 text-right font-semibold whitespace-nowrap">
                                                        {pesos(amountOf(item))}
                                                    </td>
                                                </tr>
                                            ))}
                                    </tbody>
                                </table>
                            </div>
                        </Panel>
                    ))}
                <QuotationDrawings
                    reference={quotation.reference}
                    revision={quotation.revision}
                    drawings={quotation.drawings}
                    editable={false}
                />
                {quotation.terms.length > 0 && (
                    <Panel title="Other terms" bodyClassName="p-4 lg:p-5">
                        <ol className="flex list-decimal flex-col gap-3 pl-5">
                            {quotation.terms.map((term, index) => (
                                <li key={index} className="whitespace-pre-line">
                                    {term}
                                </li>
                            ))}
                        </ol>
                    </Panel>
                )}
            </div>
            <div className="flex flex-col gap-6 lg:w-[350px] lg:shrink-0">
                <Panel title="Cost summary" bodyClassName="p-4 lg:p-5">
                    <Details
                        rows={[
                            ...(isUpload
                                ? []
                                : ([
                                      ['Projects', pesos(totals.subtotal)],
                                      [
                                          `Discount, ${quotation.discount}%`,
                                          totals.discount > 0
                                              ? pesos(-totals.discount)
                                              : null,
                                      ],
                                      ['Fees', pesos(totals.fees)],
                                      [
                                          `VAT, ${quotation.vat_rate}%`,
                                          pesos(totals.vat),
                                      ],
                                  ] as [string, string | null][])),
                            ['Total', pesos(totals.total)],
                            ...quotation.payment_steps.map(
                                (step, index): [string, string] => [
                                    `${index + 1}. ${step.name}`,
                                    pesos(totals.steps[index] ?? 0),
                                ],
                            ),
                            ['Valid until', quotation.valid_until],
                        ]}
                    />
                </Panel>
                {quotation.owner_note && (
                    <Panel
                        title="Note for the owner"
                        bodyClassName="p-4 lg:p-5"
                    >
                        <p className="whitespace-pre-line">
                            {quotation.owner_note}
                        </p>
                    </Panel>
                )}
            </div>
        </div>
    );
}
