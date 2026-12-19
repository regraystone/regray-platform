import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    Calendar,
    ChevronLeft,
    FileText,
    Image,
    MessageCircleMore,
} from 'lucide-react';
import { useEffect } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { LeadNotes } from '@/components/staff/lead-notes';
import type { LeadNote } from '@/components/staff/lead-notes';
import { QualifyForm } from '@/components/staff/qualify-form';
import {
    Avatar,
    Badge,
    PageHead,
    Panel,
    staffButton,
} from '@/components/staff/ui';
import { inbox, inquiries } from '@/routes/marketing';
import { show } from '@/routes/marketing/inquiries';
import { create as bookVisit } from '@/routes/marketing/visits';
import type { PrivateFile, StaffOption, StatusBadge } from '@/types/marketing';

type Inquiry = {
    reference: string;
    title: string;
    status: StatusBadge;
    sent: string;
    source: string;
    property_type: string | null;
    delivery_method: string;
    target_date: string | null;
    can_qualify: boolean;
    address: {
        line: string;
        landmark: string | null;
        contact_name: string | null;
        contact_phone: string | null;
    } | null;
    client: {
        id: number;
        name: string;
        company: string | null;
        phone: string | null;
        email: string | null;
        has_account: boolean;
        chat_id: number | null;
    };
    lead: { id: number; owner: string | null };
    lost_reason: string | null;
    team: { name: string; role: string }[];
    group_chat_id: number | null;
    projects: {
        id: number;
        name: string;
        service: string;
        wants_stone_advice: boolean;
        notes: string | null;
        brands: string[];
        items: {
            id: number;
            name: string;
            details: string;
            quantity: number;
        }[];
        files: PrivateFile[];
    }[];
    notes: LeadNote[];
    history: {
        id: number;
        label: string;
        reason: string | null;
        by: string | null;
        when: string;
    }[];
};

function Details({ rows }: { rows: [string, string | null | undefined][] }) {
    return (
        <dl className="flex flex-col divide-y divide-dashed divide-neutral-300">
            {rows
                .filter(([, value]) => value)
                .map(([label, value]) => (
                    <div
                        key={label}
                        className="flex justify-between gap-6 py-2.5 first:pt-0 last:pb-0"
                    >
                        <dt className="shrink-0 text-[13px] text-quiet">
                            {label}
                        </dt>
                        <dd className="min-w-0 text-right font-semibold break-words">
                            {value}
                        </dd>
                    </div>
                ))}
        </dl>
    );
}

export default function InquiryPage({
    inquiry,
    mine,
    salesPeople,
    draftsmen,
}: {
    inquiry: Inquiry;
    mine: boolean;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
}) {
    const { client, reference } = inquiry;
    const unclaimed = inquiry.lead.owner === null;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    return (
        <>
            <Head title={`${reference}, ${inquiry.title}`} />
            <Link
                href={inquiries()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Inquiries
            </Link>
            <PageHead
                title={inquiry.title}
                badge={<Badge {...inquiry.status} />}
                action={
                    <Link
                        href={inquiries()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to inquiries
                    </Link>
                }
            >
                {reference}, {client.name}. Sent {inquiry.sent}.
            </PageHead>

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="contents lg:flex lg:min-w-0 lg:flex-1 lg:flex-col lg:gap-6">
                    {inquiry.projects.map((project, index) => (
                        <Panel
                            key={project.id}
                            title={`Project ${index + 1}: ${project.name}`}
                            className="max-lg:order-2"
                            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
                        >
                            <Details
                                rows={[
                                    ['Service', project.service],
                                    [
                                        'Preferred brands',
                                        project.brands.join(', '),
                                    ],
                                    [
                                        'Stone',
                                        project.wants_stone_advice
                                            ? 'Wants Regray to recommend one'
                                            : null,
                                    ],
                                ]}
                            />
                            {project.items.length > 0 && (
                                <ul className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
                                    {project.items.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex justify-between gap-4 px-4 py-3"
                                        >
                                            <div>
                                                <p className="font-semibold">
                                                    {item.name}
                                                </p>
                                                {item.details && (
                                                    <p className="text-[13px] text-quiet">
                                                        {item.details}
                                                    </p>
                                                )}
                                            </div>
                                            <p className="shrink-0">
                                                {item.quantity}{' '}
                                                {item.quantity === 1
                                                    ? 'piece'
                                                    : 'pieces'}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {project.notes && (
                                <p className="whitespace-pre-line">
                                    {project.notes}
                                </p>
                            )}
                            {project.files.length > 0 && (
                                <ul className="grid gap-2 lg:grid-cols-2">
                                    {project.files.map((file) => {
                                        const Icon = file.is_image
                                            ? Image
                                            : FileText;

                                        return (
                                            <li key={file.id}>
                                                <a
                                                    href={file.url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="flex min-h-11 items-center gap-2.5 rounded-md bg-neutral-100 px-3 text-sm hover:bg-neutral-200"
                                                >
                                                    <Icon
                                                        aria-hidden={true}
                                                        className="size-4 shrink-0"
                                                    />
                                                    <span className="min-w-0 flex-1 truncate font-medium">
                                                        {file.name}
                                                    </span>
                                                    <span className="shrink-0 text-xs text-quiet">
                                                        {file.size}
                                                    </span>
                                                </a>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </Panel>
                    ))}

                    <Panel
                        title="Site and delivery"
                        className="max-lg:order-3"
                        bodyClassName="p-4 lg:p-5"
                    >
                        <Details
                            rows={[
                                ['How they get it', inquiry.delivery_method],
                                ['Address', inquiry.address?.line],
                                ['Landmark', inquiry.address?.landmark],
                                [
                                    'Contact at the site',
                                    [
                                        inquiry.address?.contact_name,
                                        inquiry.address?.contact_phone,
                                    ]
                                        .filter(Boolean)
                                        .join(', '),
                                ],
                                ['Property type', inquiry.property_type],
                                ['Target date', inquiry.target_date],
                                ['How it came in', inquiry.source],
                            ]}
                        />
                    </Panel>

                    <Panel
                        title="History"
                        className="max-lg:order-5"
                        bodyClassName="p-4 lg:p-5"
                    >
                        <ol className="flex flex-col gap-4">
                            {inquiry.history.map((row) => (
                                <li key={row.id} className="flex gap-3">
                                    <span
                                        aria-hidden={true}
                                        className="mt-1.5 size-2 shrink-0 rounded-full bg-neutral-900"
                                    />
                                    <div>
                                        <p className="font-semibold">
                                            {row.label}
                                        </p>
                                        {row.reason && <p>{row.reason}</p>}
                                        <p className="text-[13px] text-quiet">
                                            {row.when}, by{' '}
                                            {row.by ?? 'the system'}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </Panel>
                </div>

                <div className="contents lg:flex lg:w-[360px] lg:shrink-0 lg:flex-col lg:gap-6">
                    {unclaimed && (
                        <section className="flex flex-col gap-3 rounded-md border-2 border-neutral-900 p-4 max-lg:order-1 lg:p-6">
                            <h2 className="text-xl font-semibold">
                                Nobody has claimed it
                            </h2>
                            <p>
                                Claim the lead to become its owner. After that,
                                only you can qualify it.
                            </p>
                            <ClaimButton
                                leadId={inquiry.lead.id}
                                name={client.name}
                            />
                        </section>
                    )}

                    {mine && inquiry.can_qualify && (
                        <section
                            aria-labelledby="decide"
                            className="rounded-md border-2 border-neutral-900 p-4 max-lg:order-1 lg:p-6"
                        >
                            <h2
                                id="decide"
                                className="mb-3 text-xl font-semibold"
                            >
                                Qualify
                            </h2>
                            <QualifyForm
                                reference={reference}
                                hasAccount={client.has_account}
                                salesPeople={salesPeople}
                                draftsmen={draftsmen}
                                stacked
                            />
                        </section>
                    )}

                    {inquiry.lost_reason && (
                        <section className="rounded-md border border-rose-200 bg-rose-50 p-4 text-rose-700 max-lg:order-1 lg:p-5">
                            <h2 className="font-sans text-sm font-bold">
                                Marked as lost
                            </h2>
                            <p>{inquiry.lost_reason}</p>
                        </section>
                    )}

                    {inquiry.team.length > 0 && (
                        <Panel
                            title="Team"
                            className="max-lg:order-1"
                            bodyClassName="flex flex-col gap-3 p-4 lg:p-5"
                        >
                            {inquiry.team.map((person) => (
                                <div
                                    key={person.name}
                                    className="flex items-center gap-3"
                                >
                                    <Avatar name={person.name} />
                                    <div>
                                        <p className="font-semibold">
                                            {person.name}
                                        </p>
                                        <p className="text-[13px] text-quiet">
                                            {person.role}
                                        </p>
                                    </div>
                                </div>
                            ))}
                            {inquiry.group_chat_id !== null && mine && (
                                <Link
                                    href={inbox({
                                        query: { chat: inquiry.group_chat_id },
                                    })}
                                    className={staffButton({
                                        variant: 'outline',
                                        size: 'tap',
                                    })}
                                >
                                    <MessageCircleMore
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Read the group chat
                                </Link>
                            )}
                        </Panel>
                    )}

                    <Panel
                        title="Client"
                        className="max-lg:order-1"
                        bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
                    >
                        <Details
                            rows={[
                                ['Name', client.name],
                                ['Company', client.company],
                                ['Cell phone', client.phone],
                                ['Email', client.email],
                                [
                                    'Account',
                                    client.has_account ? 'Yes' : 'None',
                                ],
                                ['Lead owner', inquiry.lead.owner],
                            ]}
                        />
                        {mine && (
                            <div className="flex flex-col gap-2">
                                {client.chat_id !== null && (
                                    <Link
                                        href={inbox({
                                            query: { chat: client.chat_id },
                                        })}
                                        className={staffButton({
                                            variant: 'outline',
                                            size: 'tap',
                                        })}
                                    >
                                        <MessageCircleMore
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                        Open the chat
                                    </Link>
                                )}
                                <Link
                                    href={bookVisit({
                                        query: { client: client.id },
                                    })}
                                    className={staffButton({
                                        variant: 'outline',
                                        size: 'tap',
                                    })}
                                >
                                    <Calendar
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Book a visit
                                </Link>
                            </div>
                        )}
                    </Panel>

                    <Panel
                        title="Notes"
                        className="max-lg:order-4"
                        bodyClassName="p-4 lg:p-5"
                    >
                        <LeadNotes
                            leadId={inquiry.lead.id}
                            notes={inquiry.notes}
                            canAdd={mine}
                        />
                    </Panel>
                </div>
            </div>
        </>
    );
}

InquiryPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
