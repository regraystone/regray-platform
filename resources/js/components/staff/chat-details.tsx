import { Link, router, usePage } from '@inertiajs/react';
import { Calendar, FilePlus, Send } from 'lucide-react';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { QuoteButton } from '@/components/staff/quote-button';
import {
    Avatar,
    Badge,
    labelClass,
    staffButton,
    StaffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { create as createInquiry, show } from '@/routes/marketing/inquiries';
import { create as bookVisit } from '@/routes/marketing/visits';
import { askForForm } from '@/routes/staff/inbox';
import type { Chat } from '@/types/chat';
import type { StaffShared } from '@/types/marketing';

/** Who the chat is with, and what to do for them next. */
export function ChatDetails({
    chat,
    className,
}: {
    chat: Chat;
    className?: string;
}) {
    const isMarketing =
        (usePage().props.staff as StaffShared | null)?.role === 'Marketing';

    if (chat.group) {
        return <GroupDetails group={chat.group} className={className} />;
    }

    return chat.client && isMarketing ? (
        <ClientDetails chat={chat} client={chat.client} className={className} />
    ) : null;
}

function GroupDetails({
    group,
    className,
}: {
    group: NonNullable<Chat['group']>;
    className?: string;
}) {
    return (
        <aside aria-label="Details" className={className}>
            <h3 className={cn(labelClass, 'mb-3 font-sans')}>Status</h3>
            <Badge {...group.status} />
            <p className="mt-2 text-[13px] text-quiet">{group.next}.</p>
            <div className="mt-3 flex flex-col items-start gap-2">
                {group.quote && !group.quote.blocked && (
                    <QuoteButton
                        reference={group.reference}
                        quote={group.quote}
                    />
                )}
                {group.url && (
                    <Link
                        href={group.url}
                        className={staffButton({
                            variant: 'outline',
                            size: 'tap',
                        })}
                    >
                        Open {group.reference}
                    </Link>
                )}
            </div>

            <h3 className={cn(labelClass, 'mt-7 font-sans')}>Projects</h3>
            <ul className="mt-3 flex flex-col gap-3">
                {group.projects.map((project) => (
                    <li key={project.id} className="flex items-center gap-3">
                        <ProjectPhoto src={project.photo} className="size-11" />
                        <div className="min-w-0">
                            <p className="truncate font-semibold">
                                {project.name}
                            </p>
                            <p className="truncate text-[13px] text-quiet">
                                {project.note}
                            </p>
                        </div>
                    </li>
                ))}
            </ul>

            <h3 className={cn(labelClass, 'mt-7 font-sans')}>Members</h3>
            <ul className="mt-3 flex flex-col gap-3">
                {group.members.map((member) => (
                    <li key={member.name} className="flex items-center gap-3">
                        <Avatar name={member.name} />
                        <div className="min-w-0">
                            <p className="font-semibold">{member.name}</p>
                            <p className="text-[13px] text-quiet">
                                {member.role}
                            </p>
                        </div>
                    </li>
                ))}
            </ul>
        </aside>
    );
}

function ClientDetails({
    chat,
    client,
    className,
}: {
    chat: Chat;
    client: NonNullable<Chat['client']>;
    className?: string;
}) {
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
