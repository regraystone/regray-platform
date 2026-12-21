import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Details } from '@/components/staff/details';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import {
    Badge,
    dialogClass,
    dialogTitleClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { approve, attendance, decline } from '@/routes/sales/visits';
import type { ShowroomVisit } from '@/types/sales';

/** A showroom visit of the user: to approve or decline it, to mark who came, or only to read. */
export function ShowroomVisitDialog({
    visit,
    onClose,
}: {
    visit: ShowroomVisit;
    onClose: () => void;
}) {
    const owner = visit.owner ?? 'Marketing';
    const options = { preserveScroll: true, onSuccess: onClose };

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent className={cn(dialogClass, 'text-sm')}>
                <div className="flex flex-col items-start gap-1.5">
                    <Badge {...visit.status} />
                    <DialogTitle className={dialogTitleClass}>
                        {visit.can_mark
                            ? `Did ${visit.client} come?`
                            : visit.client}
                    </DialogTitle>
                    <DialogDescription className="text-neutral-950">
                        {visit.when}, showroom visit
                    </DialogDescription>
                </div>
                <Details
                    rows={[
                        ['Inquiry', visit.inquiry ?? 'None yet'],
                        ['Notes', visit.notes],
                        [
                            'Assigned by',
                            [visit.owner, visit.assigned]
                                .filter(Boolean)
                                .join(', '),
                        ],
                        ['Your day', visit.day],
                    ]}
                />
                {visit.can_answer && (
                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row">
                        <ReasonDialog
                            trigger={
                                <StaffButton
                                    variant="danger"
                                    className="flex-1"
                                >
                                    Decline
                                </StaffButton>
                            }
                            title={`Decline ${visit.client}’s visit?`}
                            description={`It goes back to ${owner}, to choose someone else. The client is not told.`}
                            label="Why can’t you take it?"
                            confirm={`Send back to ${owner}`}
                            action={decline(visit.id)}
                        />
                        <StaffButton
                            className="flex-1"
                            onClick={() =>
                                router.post(approve(visit.id), {}, options)
                            }
                        >
                            Approve visit
                        </StaffButton>
                    </div>
                )}
                {visit.can_mark && (
                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row">
                        <StaffButton
                            variant="outline"
                            className="flex-1"
                            onClick={() =>
                                router.post(
                                    attendance(visit.id),
                                    { came: false },
                                    options,
                                )
                            }
                        >
                            Did not come
                        </StaffButton>
                        <StaffButton
                            className="flex-1"
                            onClick={() =>
                                router.post(
                                    attendance(visit.id),
                                    { came: true },
                                    options,
                                )
                            }
                        >
                            <Check aria-hidden={true} className="size-4" />
                            Attended
                        </StaffButton>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
