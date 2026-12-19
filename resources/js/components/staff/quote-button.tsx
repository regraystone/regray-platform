import { Link, router } from '@inertiajs/react';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { StaffButton, staffButton } from '@/components/staff/ui';
import { edit, store } from '@/routes/sales/quotations';
import type { QuoteAction } from '@/types/sales';

/** Opens the draft of a quotation, or starts the next revision. */
export function QuoteButton({
    reference,
    quote,
    variant = 'solid',
    size = 'tap',
    className,
}: {
    reference: string;
    quote: QuoteAction;
    variant?: 'solid' | 'outline';
    size?: 'base' | 'small' | 'tap' | 'bar';
    className?: string;
}) {
    if (quote.blocked) {
        return <p className="text-[13px] text-quiet">{quote.blocked}</p>;
    }

    if (quote.revision !== null) {
        return (
            <Link
                href={edit({
                    inquiry: reference,
                    quotation: quote.revision,
                })}
                className={staffButton({ variant, size, className })}
            >
                {quote.label}
            </Link>
        );
    }

    if (quote.needs_reason) {
        return (
            <ReasonDialog
                trigger={
                    <StaffButton
                        variant={variant}
                        size={size}
                        className={className}
                    >
                        {quote.label}
                    </StaffButton>
                }
                title={`${quote.label}?`}
                description="The client already approved a quotation. The owner and the client approve the new one before it replaces that."
                label="Why does it need a revision?"
                confirm={quote.label}
                action={store(reference)}
            />
        );
    }

    return (
        <StaffButton
            variant={variant}
            size={size}
            className={className}
            onClick={() => router.post(store(reference))}
        >
            {quote.label}
        </StaffButton>
    );
}
