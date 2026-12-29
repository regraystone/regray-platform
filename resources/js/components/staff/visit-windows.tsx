import { useForm } from '@inertiajs/react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Details } from '@/components/staff/details';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import {
    Badge,
    dialogClass,
    dialogTitleClass,
    Field,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { cancel, update } from '@/routes/marketing/visits';
import type { Option, VisitToChange } from '@/types/marketing';

type Props = {
    visit: VisitToChange;
    open: boolean;
    onClose: () => void;
    onCloseAutoFocus?: (event: Event) => void;
};

/** When the visit is now, and who takes it. */
function Now({ visit }: { visit: VisitToChange }) {
    return (
        <Details
            rows={[
                ['Visit now', `${visit.day} at ${visit.time}`],
                ['Sales person', visit.sales ?? 'None yet'],
            ]}
        />
    );
}

const noteClass = 'rounded-md bg-neutral-100 px-4 py-3 text-sm';

/** Gives a visit another day or time. Its sales person approves it again. */
export function MoveVisit({
    visit,
    times,
    today,
    open,
    onClose,
    onCloseAutoFocus,
}: Props & { times: Option[]; today: string }) {
    return (
        <LeaveDialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                className={cn(
                    dialogClass,
                    'grid-cols-[minmax(0,1fr)] gap-[18px] text-sm sm:max-w-[600px]',
                )}
            >
                <div>
                    <div className="flex flex-wrap items-center gap-2.5 pr-9">
                        <DialogTitle className={cn(dialogTitleClass, 'pr-0')}>
                            Move visit
                        </DialogTitle>
                        <Badge {...visit.status} />
                    </div>
                    <DialogDescription className="mt-1 text-quiet">
                        {visit.client}
                    </DialogDescription>
                </div>
                <Now visit={visit} />
                {/* Inside the window, so it starts from the visit's time each time it opens. */}
                <MoveForm
                    visit={visit}
                    times={times}
                    today={today}
                    onClose={onClose}
                />
            </DialogContent>
        </LeaveDialog>
    );
}

function MoveForm({
    visit,
    times,
    today,
    onClose,
}: {
    visit: VisitToChange;
    times: Option[];
    today: string;
    onClose: () => void;
}) {
    const form = useForm({
        reason: '',
        date: visit.date,
        time: visit.starts,
    });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                event.stopPropagation();
                form.submit(update(visit.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
            className="flex flex-col gap-[18px]"
        >
            <VisitTimeFields
                dateLabel="New date"
                timeLabel="New time"
                date={form.data.date}
                time={form.data.time}
                times={times}
                today={today}
                errors={form.errors}
                onChange={(changes) =>
                    form.setData((data) => ({ ...data, ...changes }))
                }
            />
            <Field
                id="move-reason"
                label="Reason, the client will see it"
                error={form.errors.reason}
            >
                <textarea
                    id="move-reason"
                    rows={3}
                    required
                    maxLength={1000}
                    placeholder="Why is it moved?"
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={inputClass}
                />
            </Field>
            <p className={noteClass}>
                {visit.sales
                    ? `${visit.sales} has to approve the new time. The client and ${visit.sales} are told.`
                    : 'The client is told. Then pick a sales person for the new time.'}
            </p>
            <div className="flex flex-col-reverse gap-2 border-t border-neutral-200 pt-[18px] sm:flex-row sm:justify-end">
                <StaffButton variant="outline" onClick={onClose}>
                    Back
                </StaffButton>
                <StaffButton type="submit" disabled={form.processing}>
                    Move visit
                </StaffButton>
            </div>
        </form>
    );
}

export function CancelVisit({ visit, open, onClose, onCloseAutoFocus }: Props) {
    return (
        <ReasonDialog
            open={open}
            onOpenChange={(next) => !next && onClose()}
            onCloseAutoFocus={onCloseAutoFocus}
            title="Cancel this visit?"
            description={visit.client}
            details={<Now visit={visit} />}
            label="Reason, the client will see it"
            note={
                <p className={noteClass}>
                    {visit.sales
                        ? `The client and ${visit.sales} are told.`
                        : 'The client is told.'}{' '}
                    A cancelled visit cannot be reopened, but you can book a new
                    one.
                </p>
            }
            back="Keep visit"
            confirm="Cancel visit"
            action={cancel(visit.id)}
        />
    );
}
