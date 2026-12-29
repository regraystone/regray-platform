import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { StaffButton } from '@/components/staff/ui';
import { useIsAdministrator } from '@/hooks/use-mine';
import { claim } from '@/routes/marketing/leads';

/** Claims a lead. If someone else was first, a message says who. The Administrator, who seldom claims one, is asked first. */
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
    const [asks, setAsks] = useState(false);
    const isAdministrator = useIsAdministrator();
    const send = () =>
        router.post(
            claim(leadId),
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <>
            <StaffButton
                {...props}
                disabled={busy}
                onClick={isAdministrator ? () => setAsks(true) : send}
            >
                Claim lead<span className="sr-only"> of {name}</span>
            </StaffButton>
            <ConfirmDialog
                open={asks}
                tone="solid"
                title={`Claim ${name}?`}
                description="You become the lead owner, and the chat moves to you."
                confirm="Claim lead"
                onClose={() => setAsks(false)}
                onConfirm={() => {
                    setAsks(false);
                    send();
                }}
            />
        </>
    );
}
