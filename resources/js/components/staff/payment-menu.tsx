import { Link, router } from '@inertiajs/react';
import { Bell, MessageCircleMore, Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { NoMenu, RowMenu } from '@/components/staff/row-actions';
import { UpdatePaymentDialog } from '@/components/staff/update-payment-dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { remind } from '@/routes/accounting/payments';
import { inbox } from '@/routes/staff';
import type { Option, StatusBadge } from '@/types/marketing';
import type { Due } from '@/types/payments';

/** The three dots of an inquiry's payment: what is left to bill or pay, and its chat. */
export function PaymentMenu({
    reference,
    client,
    status,
    due,
    methods,
    today,
    chatId = null,
}: {
    reference: string;
    client: string;
    status: StatusBadge | null;
    due: Due | null;
    methods: Option[];
    today: string;
    /** The group chat, once this user joined it. */
    chatId?: number | null;
}) {
    const [isUpdating, setIsUpdating] = useState(false);
    const [isReminding, setIsReminding] = useState(false);
    const dots = useRef<HTMLButtonElement>(null);

    const chat = chatId !== null && (
        <DropdownMenuItem asChild>
            <Link href={inbox({ query: { chat: chatId } })}>
                <MessageCircleMore aria-hidden={true} /> Open chat
            </Link>
        </DropdownMenuItem>
    );

    if (!due) {
        return chat ? <RowMenu name={reference}>{chat}</RowMenu> : <NoMenu />;
    }

    const { request } = due;

    return (
        <>
            <RowMenu ref={dots} name={reference}>
                <DropdownMenuItem onSelect={() => setIsUpdating(true)}>
                    <Pencil aria-hidden={true} /> Update payment
                </DropdownMenuItem>
                {request && (
                    <DropdownMenuItem
                        disabled={!due.can_remind}
                        onSelect={() => setIsReminding(true)}
                    >
                        <Bell aria-hidden={true} />{' '}
                        {due.can_remind ? 'Remind client' : 'Reminded today'}
                    </DropdownMenuItem>
                )}
                {chat}
            </RowMenu>
            {request && (
                <ConfirmDialog
                    open={isReminding}
                    title={`Remind ${client}?`}
                    description="They get an email and a notification about the payment they owe. You can remind them once a day."
                    confirm="Send reminder"
                    tone="solid"
                    onClose={() => setIsReminding(false)}
                    onConfirm={() => {
                        router.post(
                            remind(request.id).url,
                            {},
                            { preserveScroll: true },
                        );
                        setIsReminding(false);
                    }}
                />
            )}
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
