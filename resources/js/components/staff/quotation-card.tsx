import { Link, router } from '@inertiajs/react';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { Badge, StaffButton, staffButton } from '@/components/staff/ui';
import { edit, withdraw } from '@/routes/sales/quotations';
import type { QuotationSummary } from '@/types/sales';

/** Takes a quotation back before the owner decides. */
export function WithdrawButton({
    reference,
    revision,
    className,
}: {
    reference: string;
    revision: number;
    className?: string;
}) {
    return (
        <StaffButton
            variant="outline"
            size="tap"
            className={className}
            onClick={() =>
                router.post(
                    withdraw({
                        inquiry: reference,
                        quotation: revision,
                    }),
                    {},
                    { preserveScroll: true },
                )
            }
        >
            Withdraw R{revision}
        </StaffButton>
    );
}

/** One revision of an inquiry's quotation. */
export function QuotationCard({
    quotation,
    readOnly = false,
}: {
    quotation: QuotationSummary;
    /** For who only reads it. Opening and withdrawing are for its sales person. */
    readOnly?: boolean;
}) {
    const files = [
        ...(quotation.letter ? [quotation.letter] : []),
        ...quotation.drawings,
    ];

    return (
        <section
            aria-label={`Quotation ${quotation.name}`}
            className="flex flex-col gap-4 rounded-md border border-neutral-200 p-4 lg:p-5"
        >
            <div className="flex flex-wrap items-center gap-3">
                <h3 className="text-base font-semibold">
                    Quotation {quotation.name}
                </h3>
                <Badge {...quotation.status} />
                <p className="text-[13px] text-quiet">
                    {[quotation.when, quotation.by && `by ${quotation.by}`]
                        .filter(Boolean)
                        .join(' ')}
                </p>
            </div>
            {quotation.reason && (
                <p className="rounded-md bg-neutral-100 px-3.5 py-2.5">
                    {quotation.reason}
                </p>
            )}
            <Details
                rows={[
                    ['Total', quotation.total],
                    ['Initial payment', quotation.initial],
                    ['Valid until', quotation.valid_until],
                ]}
            />
            {quotation.effect && (
                <div className="rounded-md bg-neutral-100 p-4">
                    <Details
                        rows={[
                            ['Paid so far', quotation.effect.paid],
                            [quotation.effect.label, quotation.effect.amount],
                            ['New balance', quotation.effect.balance],
                        ]}
                    />
                </div>
            )}
            {files.length > 0 && <FileLinks files={files} />}
            {!readOnly && (
                <div className="flex flex-wrap gap-2">
                    <Link
                        href={edit({
                            inquiry: quotation.reference,
                            quotation: quotation.revision,
                        })}
                        className={staffButton({
                            variant: 'outline',
                            size: 'tap',
                        })}
                    >
                        Open {quotation.name}
                    </Link>
                    {quotation.can_withdraw && (
                        <WithdrawButton
                            reference={quotation.reference}
                            revision={quotation.revision}
                        />
                    )}
                </div>
            )}
        </section>
    );
}
