import { router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { SiteVisitTimeFields } from '@/components/staff/site-visit-time-fields';
import { Badge, Field, inputClass, StaffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { cancel, update, visited } from '@/routes/sales/site-visits';
import type { Option } from '@/types/marketing';
import type { SiteVisitRow } from '@/types/sales';

/** One site visit: how it stands, and what Sales can still do with it. */
export function SiteVisitCard({
    visit,
    times,
    durations,
    showClient = false,
    className,
}: {
    visit: SiteVisitRow;
    times: Option[];
    durations: Option[];
    showClient?: boolean;
    className?: string;
}) {
    return (
        <section
            aria-label={`Site visit, ${visit.client}`}
            className={cn(
                'flex flex-col gap-3 rounded-md border border-neutral-200 p-4 lg:p-5',
                className,
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-base font-semibold">
                    {showClient ? visit.client : visit.when}
                </h3>
                <Badge {...visit.status} />
            </div>
            <Details
                rows={[
                    ['Inquiry', showClient ? visit.reference : null],
                    ['When', showClient ? visit.when : null],
                    ['Where', visit.address],
                    ['With', visit.draftsman],
                    ['The client said', visit.reason],
                ]}
            />
            {visit.can_mark && (
                <StaffButton
                    onClick={() =>
                        router.post(
                            visited(visit.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    <Check aria-hidden={true} className="size-4" />
                    Site visited
                </StaffButton>
            )}
            {visit.can_change && (
                <div className="flex gap-2">
                    <MoveDialog
                        visit={visit}
                        times={times}
                        durations={durations}
                    />
                    <ReasonDialog
                        trigger={
                            <StaffButton
                                variant="danger"
                                size="tap"
                                className="flex-1"
                            >
                                Cancel visit
                            </StaffButton>
                        }
                        title="Cancel this site visit?"
                        description="The client and the draftsman are told, with your reason."
                        label="Why is it cancelled?"
                        confirm="Cancel visit"
                        action={cancel(visit.id)}
                    />
                </div>
            )}
        </section>
    );
}

function MoveDialog({
    visit,
    times,
    durations,
}: {
    visit: SiteVisitRow;
    times: Option[];
    durations: Option[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        date: visit.date,
        time: visit.time,
        minutes: String(visit.minutes),
        reason: '',
    });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <StaffButton variant="outline" size="tap" className="flex-1">
                    Change date
                </StaffButton>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto bg-white text-neutral-950 scheme-light">
                <DialogTitle className="font-display text-xl">
                    Change the date
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    The client confirms the new date, even if they confirmed the
                    old one.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(update(visit.id), {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    <SiteVisitTimeFields
                        values={form.data}
                        times={times}
                        durations={durations}
                        errors={form.errors}
                        onChange={(changes) => {
                            form.clearErrors('date', 'time', 'minutes');
                            form.setData((current) => ({
                                ...current,
                                ...changes,
                            }));
                        }}
                    />
                    <Field
                        id="move-reason"
                        label="Why is it moved?"
                        error={form.errors.reason}
                    >
                        <textarea
                            id="move-reason"
                            rows={2}
                            required
                            maxLength={1000}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            className={inputClass}
                        />
                    </Field>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton type="submit" disabled={form.processing}>
                            Change date
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
