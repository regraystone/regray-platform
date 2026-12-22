import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Details } from '@/components/staff/details';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { MoveDialog } from '@/components/staff/move-site-visit-dialog';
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
import { cancel, visited } from '@/routes/sales/site-visits';
import type { Option } from '@/types/marketing';
import type { SiteVisitRow } from '@/types/sales';

/** A site visit: how it stands, and what Sales can still do with it. Only the client confirms it. */
export function SiteVisitDialog({
    visit,
    times,
    durations,
    onClose,
}: {
    visit: SiteVisitRow & { needs_date: boolean; note: string | null };
    times: Option[];
    durations: Option[];
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent className={cn(dialogClass, 'text-sm')}>
                <div className="flex flex-col items-start gap-1.5">
                    <Badge {...visit.status} />
                    <DialogTitle className={dialogTitleClass}>
                        {visit.can_mark
                            ? `Did you visit ${visit.client}’s site?`
                            : visit.client}
                    </DialogTitle>
                    <DialogDescription className="text-neutral-950">
                        {visit.when}, site visit
                    </DialogDescription>
                </div>
                <Details
                    rows={[
                        ['Inquiry', visit.reference],
                        ['Where', visit.address],
                        ['With', visit.draftsman],
                        ['The client said', visit.reason],
                    ]}
                />
                {visit.note && (
                    <p className="text-[13px]/[1.45] text-quiet">
                        {visit.note}
                    </p>
                )}
                {visit.can_mark && (
                    <StaffButton
                        onClick={() =>
                            router.post(
                                visited(visit.id),
                                {},
                                { preserveScroll: true, onSuccess: onClose },
                            )
                        }
                    >
                        <Check aria-hidden={true} className="size-4" />
                        Site visited
                    </StaffButton>
                )}
                {visit.can_change && (
                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row">
                        <ReasonDialog
                            trigger={
                                <StaffButton
                                    variant="danger"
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
                            onDone={onClose}
                        />
                        <MoveDialog
                            trigger={
                                <StaffButton
                                    variant="outline"
                                    className="flex-1"
                                >
                                    Change date
                                </StaffButton>
                            }
                            visit={visit}
                            times={times}
                            durations={durations}
                            startsOpen={visit.needs_date}
                            onDone={onClose}
                        />
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
