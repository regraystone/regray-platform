import type { FormEvent, ReactNode } from 'react';
import { useLeaveCheck } from '@/components/staff/confirm-dialog';
import { windowClass } from '@/components/staff/supply-window';
import {
    captionClass,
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

/** What a window is open for. */
export type DrawerMode = 'add' | 'view' | 'edit';

/**
 * The window to add, view or edit an item, in the frame of the Supply
 * Operations windows. Viewing shows the fields without letting them change,
 * with a button to edit. Closing it with something typed asks first.
 */
export function CatalogDrawer({
    open,
    mode,
    title,
    description,
    processing,
    onClose,
    onEdit,
    onSubmit,
    viewAction,
    confirm,
    wide = false,
    className,
    children,
}: {
    open: boolean;
    mode: DrawerMode;
    title: string;
    description?: string;
    processing: boolean;
    onClose: () => void;
    /** Left out for an item that cannot change. */
    onEdit?: () => void;
    onSubmit: () => void;
    /** Another way on from viewing, beside Edit. */
    viewAction?: ReactNode;
    /** The button that saves, such as "Save brand". */
    confirm?: string;
    wide?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const check = useLeaveCheck(open, onClose);

    return (
        <Dialog open={open} onOpenChange={(next) => !next && check.leave()}>
            <DialogContent
                className={cn(
                    windowClass,
                    wide ? 'sm:max-w-[832px]' : 'sm:max-w-lg',
                    className,
                )}
                {...(!description && { 'aria-describedby': undefined })}
            >
                <form
                    onChange={check.onChange}
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        onSubmit();
                    }}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <div className="border-b border-neutral-200 px-5 py-4 sm:px-6">
                        <DialogTitle className={dialogTitleClass}>
                            {title}
                        </DialogTitle>
                        {description && (
                            <DialogDescription className="mt-1 pr-6 text-sm text-quiet">
                                {description}
                            </DialogDescription>
                        )}
                    </div>
                    {/* Around the fieldset, as a fieldset does not scroll by itself. */}
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        <fieldset
                            disabled={mode === 'view'}
                            className="flex min-w-0 flex-col gap-6 px-5 py-5 sm:px-6"
                        >
                            {children}
                        </fieldset>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 border-t border-neutral-200 bg-neutral-50 px-5 py-4 sm:px-6">
                        <StaffButton variant="outline" onClick={check.leave}>
                            {mode === 'view' ? 'Close' : 'Cancel'}
                        </StaffButton>
                        {mode === 'view' && viewAction}
                        {mode === 'view' ? (
                            onEdit && (
                                <StaffButton
                                    key="edit"
                                    onClick={(event) => {
                                        // So the click does not submit the form it now belongs to.
                                        event.preventDefault();
                                        onEdit();
                                    }}
                                >
                                    Edit
                                </StaffButton>
                            )
                        ) : (
                            <StaffButton
                                key="save"
                                type="submit"
                                disabled={processing}
                            >
                                {confirm ?? (mode === 'add' ? 'Add' : 'Save')}
                            </StaffButton>
                        )}
                    </div>
                </form>
                {check.dialog}
            </DialogContent>
        </Dialog>
    );
}

/** A heading over a group of a drawer's fields, such as Identity or Images. */
export function DrawerSection({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-4">
            <h3 className={`${captionClass} border-b border-neutral-200 pb-2`}>
                {title}
            </h3>
            {children}
        </section>
    );
}
