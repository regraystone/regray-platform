import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Calendar,
    Check,
    MessageCircleMore,
    Plus,
    UserRound,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Details } from '@/components/staff/details';
import { LeadNotes } from '@/components/staff/lead-notes';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import {
    dangerItem,
    iconButton,
    RowMenu,
    ViewButton,
    ViewDialog,
    ViewItem,
    ViewSection,
} from '@/components/staff/row-actions';
import { Badge, StaffButton, staffButton } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { withQuery } from '@/lib/utils';
import { create, lost, show } from '@/routes/marketing/inquiries';
import { store as storeNote } from '@/routes/marketing/leads/notes';
import { create as bookVisit } from '@/routes/marketing/visits';
import { inbox } from '@/routes/staff';
import type { LeadRow, Tone } from '@/types/marketing';

export const leadTones: Record<LeadRow['status'], Tone> = {
    unclaimed: 'amber',
    claimed: 'blue',
    qualified: 'green',
    lost: 'rose',
};

/** Marks a new inquiry as lost, with the reason. */
export function MarkLost({
    reference,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    reference: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus?: (event: Event) => void;
}) {
    return (
        <ReasonDialog
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Mark ${reference} as lost?`}
            description="The inquiry will be cancelled. The client can still send a new one later, and you stay their lead owner."
            label="Reason, only staff see it"
            confirm="Mark as lost"
            action={lost(reference)}
        />
    );
}

/** The eye and the three dots of a lead. With children, those open the view instead of the eye. */
export function LeadActions({
    lead,
    children,
}: {
    lead: LeadRow;
    children?: ReactNode;
}) {
    const { url } = usePage();
    const { name, view, inquiry, next } = lead;
    const [isViewing, setIsViewing] = useState(false);
    const [isLosing, setIsLosing] = useState(false);
    const dots = useRef<HTMLButtonElement>(null);
    // Opens over the list, so the page and the search stay.
    const qualify =
        lead.can_qualify && inquiry
            ? withQuery(url, { inquiry: inquiry.reference })
            : null;
    const newInquiry = create({ query: { client: view.client_id } });

    return (
        <>
            {children ? (
                <button
                    type="button"
                    onClick={() => setIsViewing(true)}
                    className="min-w-0 flex-1 cursor-pointer py-3.5 pl-4 text-left outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset"
                >
                    {children}
                </button>
            ) : (
                <ViewButton name={name} onClick={() => setIsViewing(true)} />
            )}
            <RowMenu ref={dots} name={name}>
                {qualify && (
                    <DropdownMenuItem asChild>
                        <Link href={qualify} preserveScroll>
                            <Check aria-hidden={true} /> Qualify
                        </Link>
                    </DropdownMenuItem>
                )}
                {next.kind === 'assign' && (
                    <DropdownMenuItem asChild>
                        <Link href={next.url}>
                            <UserRound aria-hidden={true} /> Assign Sales
                        </Link>
                    </DropdownMenuItem>
                )}
                {!inquiry && (
                    <DropdownMenuItem asChild>
                        <Link href={newInquiry}>
                            <Plus aria-hidden={true} /> Create inquiry
                        </Link>
                    </DropdownMenuItem>
                )}
                {view.chat_id !== null && (
                    <DropdownMenuItem asChild>
                        <Link href={inbox({ query: { chat: view.chat_id } })}>
                            <MessageCircleMore aria-hidden={true} /> Open chat
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link
                        href={bookVisit({ query: { client: view.client_id } })}
                    >
                        <Calendar aria-hidden={true} /> Book a visit
                    </Link>
                </DropdownMenuItem>
                {qualify && (
                    <DropdownMenuItem
                        onSelect={() => setIsLosing(true)}
                        className={dangerItem}
                    >
                        <X aria-hidden={true} /> Mark as lost
                    </DropdownMenuItem>
                )}
            </RowMenu>

            <ViewDialog
                open={isViewing}
                onOpenChange={setIsViewing}
                title={name}
                badge={
                    <Badge label={lead.status} tone={leadTones[lead.status]} />
                }
                description={
                    lead.status === 'claimed'
                        ? `Lead, next step: ${next.label.toLowerCase()}`
                        : 'Lead'
                }
                footer={
                    <>
                        {view.chat_id !== null && (
                            <Link
                                href={inbox({ query: { chat: view.chat_id } })}
                                className={staffButton({ variant: 'outline' })}
                            >
                                <MessageCircleMore
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Open chat
                            </Link>
                        )}
                        {qualify ? (
                            <Link
                                href={qualify}
                                preserveScroll
                                className={staffButton()}
                            >
                                Qualify
                            </Link>
                        ) : next.kind === 'assign' ? (
                            <Link href={next.url} className={staffButton()}>
                                Assign Sales
                            </Link>
                        ) : !inquiry ? (
                            <Link href={newInquiry} className={staffButton()}>
                                Create inquiry
                            </Link>
                        ) : (
                            <StaffButton
                                variant="outline"
                                onClick={() => setIsViewing(false)}
                            >
                                Close
                            </StaffButton>
                        )}
                    </>
                }
            >
                <LeadDetails lead={lead} />
            </ViewDialog>

            {inquiry && (
                <MarkLost
                    reference={inquiry.reference}
                    open={isLosing}
                    onOpenChange={setIsLosing}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        dots.current?.focus();
                    }}
                />
            )}
        </>
    );
}

function LeadDetails({ lead }: { lead: LeadRow }) {
    const { view } = lead;
    const count = view.inquiries.length;

    return (
        <>
            {view.lost_reason && (
                <p className="rounded-md border border-rose-200 bg-rose-50 px-4 py-3 break-words whitespace-pre-line text-rose-700">
                    <strong>Why it was lost:</strong> {view.lost_reason}
                </p>
            )}
            <Details
                rows={[
                    ['Phone', view.phone ?? 'None'],
                    ['Email', view.email ?? 'None'],
                    ['Company', view.company ?? 'None'],
                    ['Account', view.has_account ? 'Has an account' : 'None'],
                    ['How it came in', lead.source],
                    ['Lead owner', view.owner],
                    ['Claimed', view.claimed_at],
                ]}
            />
            <ViewSection
                title="Inquiries"
                aside={
                    count > 0
                        ? `${count} ${count === 1 ? 'inquiry' : 'inquiries'}`
                        : undefined
                }
            >
                {count === 0 && <p className="text-quiet">None yet.</p>}
                {view.inquiries.map((inquiry) => (
                    <ViewItem
                        key={inquiry.reference}
                        title={`${inquiry.reference}, ${inquiry.title}`}
                        text={`Sent ${inquiry.sent}`}
                    >
                        <Badge {...inquiry.status} />
                        <Link
                            href={show(inquiry.reference)}
                            aria-label={`Open ${inquiry.reference}`}
                            className={iconButton}
                        >
                            <ArrowRight aria-hidden={true} className="size-4" />
                        </Link>
                    </ViewItem>
                ))}
            </ViewSection>
            <ViewSection
                title="Showroom visits"
                aside={
                    view.visits.length > 0
                        ? `${view.visits.length} coming up`
                        : undefined
                }
            >
                {view.visits.length === 0 && (
                    <p className="text-quiet">None coming up.</p>
                )}
                {view.visits.map((visit) => (
                    <ViewItem
                        key={visit.id}
                        title={visit.when}
                        text={
                            visit.sales
                                ? `With ${visit.sales}`
                                : 'No sales person yet'
                        }
                    >
                        <Badge {...visit.status} />
                    </ViewItem>
                ))}
            </ViewSection>
            <ViewSection title="Notes">
                <LeadNotes
                    action={storeNote(lead.id)}
                    notes={view.notes}
                    canAdd={lead.status !== 'lost'}
                />
            </ViewSection>
        </>
    );
}
