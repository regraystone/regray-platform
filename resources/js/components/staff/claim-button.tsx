import { router } from '@inertiajs/react';
import { useState } from 'react';
import { StaffButton } from '@/components/staff/ui';
import { claim } from '@/routes/marketing/leads';

/** Claims a lead. If someone else was first, a message says who. */
export function ClaimButton({
    leadId,
    name,
    ...props
}: {
    leadId: number;
    name: string;
    className?: string;
    variant?: 'solid' | 'outline';
    size?: 'base' | 'small' | 'tap' | 'bar';
}) {
    const [busy, setBusy] = useState(false);

    return (
        <StaffButton
            {...props}
            disabled={busy}
            onClick={() =>
                router.post(
                    claim(leadId),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    },
                )
            }
        >
            Claim lead<span className="sr-only"> of {name}</span>
        </StaffButton>
    );
}
