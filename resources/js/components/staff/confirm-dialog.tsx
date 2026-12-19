import { StaffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/** Asks before something that cannot be undone, when no reason is needed. */
export function ConfirmDialog({
    open,
    title,
    description,
    confirm,
    tone = 'danger',
    onConfirm,
    onClose,
}: {
    open: boolean;
    title: string;
    description: string;
    confirm: string;
    tone?: 'danger' | 'solid';
    onConfirm: () => void;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="bg-white text-neutral-950 scheme-light">
                <DialogTitle className="font-display text-xl">
                    {title}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    {description}
                </DialogDescription>
                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <StaffButton variant="outline" onClick={onClose}>
                        Back
                    </StaffButton>
                    <StaffButton variant={tone} onClick={onConfirm}>
                        {confirm}
                    </StaffButton>
                </div>
            </DialogContent>
        </Dialog>
    );
}
