import { Link, router } from '@inertiajs/react';
import { Calendar, FilePlus, Send } from 'lucide-react';
import type { Chat } from '@/components/staff/chat-pane';
import { labelClass, staffButton, StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { askForForm } from '@/routes/marketing/inbox';
import { create as createInquiry, show } from '@/routes/marketing/inquiries';
import { create as bookVisit } from '@/routes/marketing/visits';

/** Who the client is, and what to do for them next. */
export function ChatDetails({
    chat,
    className,
}: {
    chat: Chat;
    className?: string;
}) {
    const { client } = chat;
    const button = staffButton({
        variant: 'outline',
        size: 'tap',
        className: 'w-full',
    });

    if (!client) {
        return chat.inquiry === null ? null : (
            <aside aria-label="Details" className={className}>
                <h3 className={cn(labelClass, 'mb-3 font-sans')}>Inquiry</h3>
                <Link href={show(chat.inquiry)} className={button}>
                    Open {chat.inquiry}
                </Link>
            </aside>
        );
    }

    const steps = [
        {
            label: 'Create the inquiry',
            icon: FilePlus,
            onClick: () =>
                router.visit(createInquiry({ query: { client: client.id } })),
        },
        {
            label: 'Ask for the form',
            icon: Send,
            onClick: () =>
                router.post(askForForm(chat.id), {}, { preserveScroll: true }),
        },
        {
            label: 'Book a visit',
            icon: Calendar,
            onClick: () =>
                router.visit(bookVisit({ query: { client: client.id } })),
        },
    ];

    return (
        <aside aria-label="Details" className={className}>
            <h3 className={cn(labelClass, 'font-sans')}>Client</h3>
            <p className="mt-3 font-semibold">{client.name}</p>
            <p className="text-[13px] text-quiet">{client.account}</p>
            <dl className="mt-2.5 divide-y divide-dashed divide-neutral-300">
                {[
                    ['Cell phone', client.phone ?? 'None'],
                    ['Email', client.email],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="flex items-baseline justify-between gap-4 py-2.5"
                    >
                        <dt className="text-[13px] text-quiet">{label}</dt>
                        <dd className="font-semibold">{value}</dd>
                    </div>
                ))}
                <div className="flex items-baseline justify-between gap-4 py-2.5">
                    <dt className="text-[13px] text-quiet">Inquiries</dt>
                    <dd className="flex flex-col items-end font-semibold">
                        {client.inquiries.length === 0 && 'None yet'}
                        {client.inquiries.map((reference) => (
                            <Link
                                key={reference}
                                href={show(reference)}
                                className="underline underline-offset-4"
                            >
                                {reference}
                            </Link>
                        ))}
                    </dd>
                </div>
                <div className="flex items-baseline justify-between gap-4 py-2.5">
                    <dt className="text-[13px] text-quiet">Visits</dt>
                    <dd className="text-right font-semibold">
                        {client.visit ?? 'None yet'}
                    </dd>
                </div>
            </dl>

            <h3 className={cn(labelClass, 'mt-7 font-sans')}>
                {chat.unclaimed ? 'After you claim' : 'Next steps'}
            </h3>
            <div className="mt-3 flex flex-col gap-3">
                {steps.map((step) => (
                    <StaffButton
                        key={step.label}
                        variant="outline"
                        size="tap"
                        disabled={chat.unclaimed}
                        onClick={step.onClick}
                    >
                        <step.icon aria-hidden={true} className="size-4" />
                        {step.label}
                    </StaffButton>
                ))}
            </div>
            {client.inquiries.length === 0 && (
                <p className="mt-3 text-[13px]/[1.45] text-quiet">
                    A lead needs an inquiry before you can qualify it.
                </p>
            )}
        </aside>
    );
}
