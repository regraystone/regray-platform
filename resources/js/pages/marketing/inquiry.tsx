import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    Calendar,
    ChevronLeft,
    MessageCircleMore,
    PenLine,
} from 'lucide-react';
import { useEffect } from 'react';
import { ClaimButton } from '@/components/staff/claim-button';
import { Details } from '@/components/staff/details';
import {
    HistoryPanel,
    ProjectPanel,
    siteRows,
} from '@/components/staff/inquiry-parts';
import { LeadNotes } from '@/components/staff/lead-notes';
import { QualifyForm } from '@/components/staff/qualify-form';
import {
    Avatar,
    Badge,
    PageHead,
    Panel,
    staffButton,
} from '@/components/staff/ui';
import { inquiries } from '@/routes/marketing';
import { show } from '@/routes/marketing/inquiries';
import { create as bookVisit } from '@/routes/marketing/visits';
import { inbox } from '@/routes/staff';
import { edit } from '@/routes/staff/inquiries';
import { store as storeNote } from '@/routes/marketing/leads/notes';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { StaffOption } from '@/types/marketing';

export default function InquiryPage({
    inquiry,
    mine,
    canEdit,
    history,
    histories,
    salesPeople,
    draftsmen,
}: {
    inquiry: InquiryDetail;
    mine: boolean;
    canEdit: boolean;
    history: HistoryEntry[];
    histories: Record<string, string>;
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
                    <div className="flex gap-2">
                        <Link
                            href={inquiries()}
                            className={staffButton({ variant: 'outline' })}
                        >
                            <ChevronLeft
                                aria-hidden={true}
                                className="size-4"
                            />
                            Back to inquiries
                        </Link>
                        {canEdit && (
                            <Link
                                href={edit(reference)}
                                className={staffButton({ variant: 'outline' })}
                            >
                                <PenLine
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Edit details
                            </Link>
                        )}
                    </div>
                }
            >
                {reference}, {client.name}. Sent {inquiry.sent}.
            </PageHead>

            {canEdit && (
                <Link
                    href={edit(reference)}
                    className={staffButton({
                        variant: 'outline',
                        size: 'tap',
                        className: 'self-start lg:hidden',
                    })}
                >
                    <PenLine aria-hidden={true} className="size-4" />
                    Edit details
                </Link>
            )}

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <div className="contents lg:flex lg:min-w-0 lg:flex-1 lg:flex-col lg:gap-6">
                    {inquiry.projects.map((project, index) => (
                        <ProjectPanel
                            key={project.id}
                            project={project}
                            number={index + 1}
                            className="max-lg:order-2"
                        />
                    ))}

                    <Panel
                        title="Site and delivery"
                        className="max-lg:order-3"
                        bodyClassName="p-4 lg:p-5"
                    >
                        <Details rows={siteRows(inquiry)} />
                    </Panel>

                    <HistoryPanel
                        entries={history}
                        kinds={histories}
                        className="max-lg:order-5"
                    />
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
                            action={storeNote(inquiry.lead.id)}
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
