import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    kinds,
    look,
    standing,
    states,
} from '@/components/staff/calendar-looks';
import { sheetClass } from '@/components/staff/decision-parts';
import { Details } from '@/components/staff/details';
import {
    dialogClass,
    dialogTitleClass,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type {
    CalendarKind,
    CalendarVisit,
    CalendarWindow,
} from '@/types/calendar';

type Standing = Pick<CalendarVisit, 'kind' | 'state' | 'word'>;

/** The box of a window about a schedule: what it is and how it stands, its title and its rows. */
export function ScheduleDialog({
    kind,
    name,
    badge,
    title,
    text,
    rows,
    note,
    onClose,
    children,
}: {
    /** Without one it is about a whole schedule, so its name says what. */
    kind?: CalendarKind;
    name?: string;
    badge?: ReactNode;
    title: string;
    text: string;
    rows: [string, ReactNode][];
    note?: string | null;
    onClose: () => void;
    children: ReactNode;
}) {
    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent
                className={cn(
                    dialogClass,
                    sheetClass,
                    // The button that closes it: easy to tap, and level with the first line.
                    'text-sm [&>button]:top-4 [&>button]:right-3 [&>button]:grid [&>button]:size-11 [&>button]:place-items-center max-sm:[&>button]:top-3 max-sm:[&>button]:right-1',
                )}
            >
                {/* Room for the button that closes it. */}
                <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 pr-8">
                    <span className="flex items-center gap-2 font-semibold">
                        <span
                            aria-hidden={true}
                            className={cn(
                                'size-4 rounded',
                                kind
                                    ? look(kind, 'confirmed')
                                    : 'bg-neutral-900',
                            )}
                        />
                        {name ?? (kind && kinds[kind].label)}
                    </span>
                    {badge}
                </div>
                <div>
                    <DialogTitle className={dialogTitleClass}>
                        {title}
                    </DialogTitle>
                    <DialogDescription className="mt-0.5 text-neutral-950">
                        {text}
                    </DialogDescription>
                </div>
                {rows.length > 0 && (
                    <div className="border-t border-neutral-200 pt-2.5">
                        <Details rows={rows} />
                    </div>
                )}
                {note && (
                    <p className="rounded-md bg-neutral-100 px-3 py-2.5">
                        {note}
                    </p>
                )}
                {children}
            </DialogContent>
        </Dialog>
    );
}

export function StandingBadge(standingOf: Standing) {
    const Icon = states[standingOf.state].icon;

    return (
        <span
            className={cn(
                'inline-flex min-h-7 items-center gap-1.5 rounded px-2.5 py-0.5 text-[13px] font-semibold',
                look(standingOf.kind, standingOf.state),
            )}
        >
            {Icon && <Icon aria-hidden={true} className="size-3.5" />}
            {standing(standingOf)}
        </span>
    );
}

export const windowButtons =
    'flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:flex-wrap sm:justify-end';

/** What opens when a schedule on the calendar is clicked. */
export function CalendarWindowDialog({
    visit,
    details,
    isClient,
    onClose,
}: {
    visit: CalendarVisit;
    details: CalendarWindow;
    isClient: boolean;
    onClose: () => void;
}) {
    return (
        <ScheduleDialog
            kind={visit.kind}
            name={
                visit.kind === 'delivery'
                    ? visit.name
                    : isClient && visit.kind === 'target'
                      ? 'Your target date'
                      : undefined
            }
            badge={<StandingBadge {...visit} />}
            title={details.title}
            text={details.text}
            rows={details.rows}
            note={details.note}
            onClose={onClose}
        >
            <div className={windowButtons}>
                <StaffButton variant="outline" size="tap" onClick={onClose}>
                    Close
                </StaffButton>
                {details.url && (
                    <Link
                        href={details.url}
                        className={staffButton({
                            size: 'tap',
                            variant: details.action ? 'outline' : 'solid',
                        })}
                    >
                        Open inquiry
                    </Link>
                )}
                {details.action && (
                    <Link
                        href={details.action.url}
                        className={staffButton({ size: 'tap' })}
                    >
                        {details.action.label}
                    </Link>
                )}
            </div>
        </ScheduleDialog>
    );
}
