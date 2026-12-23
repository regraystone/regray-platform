import { Link, router } from '@inertiajs/react';
import {
    Bell,
    Calendar,
    CalendarClock,
    MessageCircleMore,
    UserRound,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Details } from '@/components/staff/details';
import {
    dangerItem,
    RowMenu,
    ViewButton,
    ViewDialog,
    ViewItem,
    ViewSection,
} from '@/components/staff/row-actions';
import { Badge, StaffButton, staffButton } from '@/components/staff/ui';
import { CancelVisit, MoveVisit } from '@/components/staff/visit-windows';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { visits as visitsPage } from '@/routes/marketing';
import { create as bookVisit, remind } from '@/routes/marketing/visits';
import { inbox } from '@/routes/staff';
import type { ListedVisit, Option } from '@/types/marketing';

/** The eye and the three dots of a visit. With children, those open the view instead of the eye. */
export function VisitActions({
    visit,
    stage,
    times,
    today,
    children,
}: {
    visit: ListedVisit;
    stage: 'waiting' | 'confirmed' | 'past';
    times: Option[];
    today: string;
    children?: ReactNode;
}) {
    const [open, setOpen] = useState<'view' | 'move' | 'cancel' | null>(null);
    const dots = useRef<HTMLButtonElement>(null);
    const name = `the visit of ${visit.client}`;
    const isComing = stage !== 'past';
    const remindLabel = `Remind ${visit.sales?.split(' ')[0] ?? 'Sales'}`;
    const change = visitsPage({ query: { visit: visit.id } });
    const close = () => setOpen(null);
    const sendReminder = () =>
        router.post(remind(visit.id), {}, { preserveScroll: true });
    const focusDots = (event: Event) => {
        event.preventDefault();
        dots.current?.focus();
    };

    return (
        <>
            {children ? (
                <button
                    type="button"
                    onClick={() => setOpen('view')}
                    className="min-w-0 flex-1 cursor-pointer py-4 pl-4 text-left outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset"
                >
                    {children}
                </button>
            ) : (
                <ViewButton name={name} onClick={() => setOpen('view')} />
            )}
            <RowMenu ref={dots} name={name}>
                {stage === 'waiting' && (
                    <DropdownMenuItem onSelect={sendReminder}>
                        <Bell aria-hidden={true} /> {remindLabel}
                    </DropdownMenuItem>
                )}
                {isComing && (
                    <>
                        <DropdownMenuItem asChild>
                            <Link href={change} preserveScroll>
                                <UserRound aria-hidden={true} /> Change sales
                                person
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => setOpen('move')}>
                            <CalendarClock aria-hidden={true} /> Move visit
                        </DropdownMenuItem>
                    </>
                )}
                {visit.chat_id !== null && (
                    <DropdownMenuItem asChild>
                        <Link href={inbox({ query: { chat: visit.chat_id } })}>
                            <MessageCircleMore aria-hidden={true} /> Open chat
                        </Link>
                    </DropdownMenuItem>
                )}
                {isComing ? (
                    <DropdownMenuItem
                        onSelect={() => setOpen('cancel')}
                        className={dangerItem}
                    >
                        <X aria-hidden={true} /> Cancel visit
                    </DropdownMenuItem>
                ) : (
                    <DropdownMenuItem asChild>
                        <Link
                            href={bookVisit({
                                query: { client: visit.client_id },
                            })}
                        >
                            <Calendar aria-hidden={true} /> Book a visit
                        </Link>
                    </DropdownMenuItem>
                )}
            </RowMenu>

            <ViewDialog
                open={open === 'view'}
                onOpenChange={(next) => !next && close()}
                title={visit.client}
                badge={<Badge {...visit.status} />}
                description={`Showroom visit, ${visit.day} at ${visit.time}`}
                footer={
                    isComing ? (
                        <>
                            <StaffButton
                                variant="danger"
                                onClick={() => setOpen('cancel')}
                            >
                                Cancel visit
                            </StaffButton>
                            <StaffButton
                                variant="outline"
                                onClick={() => setOpen('move')}
                            >
                                Move visit
                            </StaffButton>
                            <Link
                                href={change}
                                preserveScroll
                                className={staffButton({ variant: 'outline' })}
                            >
                                Change sales person
                            </Link>
                            {stage === 'waiting' && (
                                <StaffButton onClick={sendReminder}>
                                    {remindLabel}
                                </StaffButton>
                            )}
                        </>
                    ) : (
                        <StaffButton variant="outline" onClick={close}>
                            Close
                        </StaffButton>
                    )
                }
            >
                <VisitDetails visit={visit} stage={stage} />
            </ViewDialog>
            {isComing && (
                <>
                    <MoveVisit
                        visit={visit}
                        times={times}
                        today={today}
                        open={open === 'move'}
                        onClose={close}
                        onCloseAutoFocus={focusDots}
                    />
                    <CancelVisit
                        visit={visit}
                        open={open === 'cancel'}
                        onClose={close}
                        onCloseAutoFocus={focusDots}
                    />
                </>
            )}
        </>
    );
}

function VisitDetails({
    visit,
    stage,
}: {
    visit: ListedVisit;
    stage: 'waiting' | 'confirmed' | 'past';
}) {
    return (
        <>
            <Details
                rows={[
                    ['Date', visit.full_day],
                    ['Time', `${visit.time} to ${visit.ends}`],
                    ['Sales person', visit.sales ?? 'None'],
                    ['Phone', visit.phone ?? 'None'],
                    ['Email', visit.email ?? 'None'],
                    ['Inquiry', visit.inquiry ?? 'None yet'],
                    ['Booked by', visit.booked],
                    ['Lead owner', visit.owner],
                ]}
            />
            <ViewSection title="What they would like to see">
                <p className="break-words whitespace-pre-line">
                    {visit.notes ?? (
                        <span className="text-quiet">They did not say.</span>
                    )}
                </p>
            </ViewSection>
            {(visit.answers.length > 0 || stage === 'waiting') && (
                <ViewSection title="Answers from Sales">
                    {stage === 'waiting' && (
                        <ViewItem
                            title={visit.sales}
                            text={visit.since && `Waiting ${visit.since}`}
                        >
                            <Badge label="No answer yet" tone="slate" />
                        </ViewItem>
                    )}
                    {visit.answers.map((answer) => (
                        <ViewItem
                            key={answer.id}
                            title={answer.name}
                            text={[answer.when, answer.reason]
                                .filter(Boolean)
                                .join('. ')}
                        >
                            <Badge
                                label={
                                    answer.declined ? 'Declined' : 'Approved'
                                }
                                tone={answer.declined ? 'rose' : 'green'}
                            />
                        </ViewItem>
                    ))}
                </ViewSection>
            )}
        </>
    );
}
