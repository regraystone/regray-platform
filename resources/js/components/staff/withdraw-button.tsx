import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { statusTitleClass } from '@/components/staff/status-dialog';
import { dialogClass, StaffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { withdraw } from '@/routes/sales/quotations';

/** Takes a quotation back before the owner decides, after asking. */
export function WithdrawButton({
    reference,
    revision,
    note,
    className,
}: {
    reference: string;
    revision: number;
    /** What happens when it is withdrawn. */
    note: string;
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({});

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <StaffButton variant="outline" size="tap" className={className}>
                    Withdraw R{revision}
                </StaffButton>
            </DialogTrigger>
            <DialogContent
                className={cn(dialogClass, 'gap-5 text-sm sm:max-w-[480px]')}
            >
                <DialogTitle className={statusTitleClass}>
                    Withdraw quotation R{revision}?
                </DialogTitle>
                <DialogDescription className="-mt-3 text-neutral-950">
                    {note}
                </DialogDescription>
                <div className="flex flex-col-reverse gap-2 border-t border-neutral-200 pt-5 sm:flex-row sm:justify-end">
                    <StaffButton
                        variant="outline"
                        onClick={() => setOpen(false)}
                    >
                        Keep R{revision}
                    </StaffButton>
                    <StaffButton
                        disabled={form.processing}
                        onClick={() =>
                            form.submit(
                                withdraw({
                                    inquiry: reference,
                                    quotation: revision,
                                }),
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setOpen(false),
                                },
                            )
                        }
                    >
                        Withdraw R{revision}
                    </StaffButton>
                </div>
            </DialogContent>
        </Dialog>
    );
}
