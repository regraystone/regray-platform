import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import { BookVisitFields } from '@/components/staff/book-visit-fields';
import { QualifyForm } from '@/components/staff/qualify-form';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { store as storeNote } from '@/routes/marketing/leads/notes';
import { store as storeVisit } from '@/routes/marketing/visits';
import type { InquiryDetail } from '@/types/inquiry';
import type { ClosedDay, Option, StaffOption } from '@/types/marketing';

export type BookingTimes = {
    times: Option[];
    today: string;
    closed: ClosedDay[];
};

type Props = {
    inquiry: InquiryDetail;
    open: boolean;
    onClose: () => void;
    onCloseAutoFocus: (event: Event) => void;
};

/** The forms are inside the window, so they start empty each time it opens. */
function Window({
    title,
    text,
    open,
    onClose,
    onCloseAutoFocus,
    children,
}: Omit<Props, 'inquiry'> & {
    title: string;
    text: string;
    children: ReactNode;
}) {
    return (
        <LeaveDialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                className={cn(
                    dialogClass,
                    'grid-cols-[minmax(0,1fr)] gap-[18px] text-sm sm:max-w-[560px]',
                )}
            >
                <div>
                    <DialogTitle className={dialogTitleClass}>
                        {title}
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-quiet">
                        {text}
                    </DialogDescription>
                </div>
                {children}
            </DialogContent>
        </LeaveDialog>
    );
}

function Buttons({
    confirm,
    busy,
    onBack,
}: {
    confirm: string;
    busy: boolean;
    onBack: () => void;
}) {
    return (
        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <StaffButton variant="outline" onClick={onBack}>
                Back
            </StaffButton>
            <StaffButton type="submit" disabled={busy}>
                {confirm}
            </StaffButton>
        </div>
    );
}

/** Gives an inquiry its team. */
export function QualifyWindow({
    inquiry,
    salesPeople,
    draftsmen,
    ...props
}: Props & { salesPeople: StaffOption[]; draftsmen: StaffOption[] }) {
    return (
        <Window
            title={`Qualify ${inquiry.reference}`}
            text={`${inquiry.title}, for ${inquiry.client.name}`}
            {...props}
        >
            <QualifyForm
                reference={inquiry.reference}
                hasAccount={inquiry.client.has_account}
                salesPeople={salesPeople}
                draftsmen={draftsmen}
                onBack={props.onClose}
            />
        </Window>
    );
}

/** Books a showroom visit for the client. The sales person is picked after it. */
export function BookVisitWindow({
    inquiry: { client },
    booking,
    ...props
}: Props & { booking: BookingTimes }) {
    return (
        <Window
            title="Book a visit"
            text={`For ${[client.name, client.phone].filter(Boolean).join(', ')}`}
            {...props}
        >
            <BookVisitForm
                client={client}
                booking={booking}
                onBack={props.onClose}
            />
        </Window>
    );
}

function BookVisitForm({
    client,
    booking,
    onBack,
}: {
    client: InquiryDetail['client'];
    booking: BookingTimes;
    onBack: () => void;
}) {
    const form = useForm({
        client_id: client.id,
        date: '',
        time: '',
        notes: '',
    });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(storeVisit(), { preserveScroll: true });
            }}
            className="flex flex-col gap-[18px]"
        >
            <BookVisitFields
                data={form.data}
                errors={form.errors}
                times={booking.times}
                today={booking.today}
                hasAccount={client.has_account}
                closed={booking.closed
                    .slice(0, 3)
                    .map((day) => `${day.day} (${day.name})`)
                    .join(', ')}
                onChange={(changes) =>
                    form.setData((data) => ({ ...data, ...changes }))
                }
            />
            <Buttons
                confirm="Book the visit"
                busy={form.processing}
                onBack={onBack}
            />
        </form>
    );
}

/** Adds a follow-up note to the lead. */
export function AddNoteWindow({ inquiry, ...props }: Props) {
    return (
        <Window
            title="Add a note"
            text={`${inquiry.reference}, for ${inquiry.client.name}`}
            {...props}
        >
            <AddNoteForm leadId={inquiry.lead.id} onDone={props.onClose} />
        </Window>
    );
}

function AddNoteForm({
    leadId,
    onDone,
}: {
    leadId: number;
    onDone: () => void;
}) {
    const form = useForm({ body: '' });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(storeNote(leadId), {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
            className="flex flex-col gap-[18px]"
        >
            <Field
                id="note-body"
                label="Note, only staff see it"
                error={form.errors.body}
            >
                <textarea
                    id="note-body"
                    rows={3}
                    required
                    maxLength={2000}
                    value={form.data.body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                    aria-invalid={!!form.errors.body}
                    className={inputClass}
                />
            </Field>
            <Buttons
                confirm="Add note"
                busy={form.processing}
                onBack={onDone}
            />
        </form>
    );
}
