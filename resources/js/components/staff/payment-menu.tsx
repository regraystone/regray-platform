import { router } from '@inertiajs/react';
import { Bell, Wallet } from 'lucide-react';
import { useRef, useState } from 'react';
import { NoMenu, RowMenu } from '@/components/staff/row-actions';
import { UpdatePaymentDialog } from '@/components/staff/update-payment-dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { remind } from '@/routes/accounting/payments';
import type { Option, StatusBadge } from '@/types/marketing';
import type { Due } from '@/types/payments';

/** The three dots of an inquiry's payment, while something is left to bill or pay. */
export function PaymentMenu({
    reference,
    client,
    status,
    due,
    methods,
    today,
}: {
    reference: string;
    client: string;
    status: StatusBadge | null;
    due: Due | null;
    methods: Option[];
    today: string;
}) {
    const [isUpdating, setIsUpdating] = useState(false);
    const dots = useRef<HTMLButtonElement>(null);

    if (!due) {
        return <NoMenu />;
    }

    const { request } = due;

    return (
        <>
            <RowMenu ref={dots} name={reference}>
                <DropdownMenuItem onSelect={() => setIsUpdating(true)}>
                    <Wallet aria-hidden={true} /> Update payment
                </DropdownMenuItem>
                {request && (
                    <DropdownMenuItem
                        disabled={!due.can_remind}
                        onSelect={() =>
                            router.post(
                                remind(request.id).url,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Bell aria-hidden={true} />{' '}
                        {due.can_remind ? 'Remind client' : 'Reminded today'}
                    </DropdownMenuItem>
                )}
            </RowMenu>
            <UpdatePaymentDialog
                reference={reference}
                client={client}
                status={status}
                due={due}
                methods={methods}
                today={today}
                open={isUpdating}
                onOpenChange={setIsUpdating}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    dots.current?.focus();
                }}
            />
        </>
    );
}
