import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useEffect } from 'react';
import { WithdrawButton } from '@/components/staff/withdraw-button';
import { QuotationForm } from '@/components/staff/quotation-form';
import { QuotationView } from '@/components/staff/quotation-view';
import { Badge, PageHead, staffButton } from '@/components/staff/ui';
import { quotationTotals } from '@/lib/quotation-totals';
import { inquiries } from '@/routes/sales';
import { show } from '@/routes/sales/inquiries';
import { edit, letter } from '@/routes/sales/quotations';
import type { QuotationDetail } from '@/types/quotation';

export default function QuotationPage({
    quotation,
}: {
    quotation: QuotationDetail;
}) {
    const { reference, name, revision } = quotation;
    const at = { inquiry: reference, quotation: revision };
    const letterUrl = letter(at).url;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
                {
                    title: name,
                    href: edit({
                        inquiry: reference,
                        quotation: revision,
                    }),
                },
            ],
        });
    }, [reference, name, revision]);

    return (
        <>
            <Head title={`Quotation ${name}, ${reference}`} />
            <Link
                href={show(reference)}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" />
                {reference}
            </Link>
            <PageHead
                title={`Quotation ${name}`}
                badge={<Badge {...quotation.status} />}
                action={
                    <div className="flex gap-2">
                        <Link
                            href={show(reference)}
                            className={staffButton({ variant: 'outline' })}
                        >
                            <ChevronLeft
                                aria-hidden={true}
                                className="size-4"
                            />
                            Back to the inquiry
                        </Link>
                        {!quotation.editable && quotation.letter && (
                            <a
                                href={quotation.letter.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={staffButton({ variant: 'outline' })}
                            >
                                View letter
                            </a>
                        )}
                        {quotation.withdraw && (
                            <WithdrawButton
                                reference={reference}
                                revision={revision}
                                note={quotation.withdraw}
                                className="text-sm"
                            />
                        )}
                    </div>
                }
            >
                {reference}, {quotation.title}, for {quotation.client}.
                {quotation.editable &&
                    quotation.replaces &&
                    ` Replaces ${quotation.replaces} once approved.`}
            </PageHead>

            {quotation.returned && (
                <p className="rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-rose-700 lg:mb-6">
                    <strong>{quotation.returned.by} returned it.</strong>{' '}
                    {quotation.returned.reason}
                </p>
            )}
            {quotation.revision_reason && (
                <p className="rounded-md bg-neutral-100 px-4 py-3 lg:mb-6">
                    <strong>Why it was revised.</strong>{' '}
                    {quotation.revision_reason}
                </p>
            )}

            {quotation.editable ? (
                <QuotationForm
                    key={quotation.id}
                    quotation={quotation}
                    onPreview={(save) => {
                        // Opened now, since a browser blocks a tab that opens later on its own.
                        const tab = window.open('', '_blank');
                        save(() => {
                            if (tab) {
                                tab.location.href = letterUrl;
                            } else {
                                window.location.href = letterUrl;
                            }
                        });
                    }}
                />
            ) : (
                <>
                    <div className="flex flex-wrap gap-2 lg:hidden">
                        {quotation.letter && (
                            <a
                                href={quotation.letter.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'tap',
                                })}
                            >
                                View letter
                            </a>
                        )}
                        {quotation.withdraw && (
                            <WithdrawButton
                                reference={reference}
                                revision={revision}
                                note={quotation.withdraw}
                            />
                        )}
                    </div>
                    <QuotationView
                        quotation={quotation}
                        totals={quotationTotals({
                            items: quotation.items,
                            discount: quotation.discount,
                            fees: [
                                quotation.delivery,
                                quotation.installation,
                                ...quotation.other_fees.map(
                                    (fee) => fee.amount,
                                ),
                            ],
                            vatRate: quotation.vat_rate,
                            uploadedTotal:
                                quotation.source === 'upload'
                                    ? quotation.total_value
                                    : null,
                            initial: {
                                type: quotation.initial_payment_type,
                                value: quotation.initial_payment_value,
                            },
                        })}
                    />
                </>
            )}
        </>
    );
}

QuotationPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
