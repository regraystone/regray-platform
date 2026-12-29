import type { FormEvent, ReactNode } from 'react';
import { captionClass, StaffButton } from '@/components/staff/ui';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';

/** What a drawer is open for. */
export type DrawerMode = 'add' | 'view' | 'edit';

/**
 * The drawer that opens from the right to add, view or edit an item. Its
 * fields are grouped under headings. Viewing shows them without letting
 * them change, with a button to edit.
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
    children,
}: {
    open: boolean;
    mode: DrawerMode;
    title: string;
    description?: string;
    processing: boolean;
    onClose: () => void;
    onEdit: () => void;
    onSubmit: () => void;
    children: ReactNode;
}) {
    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
            <SheetContent
                side="right"
                className="w-full gap-0 bg-white text-neutral-950 scheme-light sm:max-w-xl"
            >
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        onSubmit();
                    }}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <div className="border-b border-neutral-200 px-5 py-4 pr-12">
                        <SheetTitle className="font-display text-xl leading-7 font-normal">
                            {title}
                        </SheetTitle>
                        {description && (
                            <SheetDescription className="mt-1 text-sm text-quiet">
                                {description}
                            </SheetDescription>
                        )}
                    </div>
                    <fieldset
                        disabled={mode === 'view'}
                        className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-5 py-5"
                    >
                        {children}
                    </fieldset>
                    <div className="flex flex-col-reverse gap-2 border-t border-neutral-200 px-5 py-4 sm:flex-row sm:justify-end">
                        <StaffButton variant="outline" onClick={onClose}>
                            {mode === 'view' ? 'Close' : 'Cancel'}
                        </StaffButton>
                        {mode === 'view' ? (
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
                        ) : (
                            <StaffButton
                                key="save"
                                type="submit"
                                disabled={processing}
                            >
                                {mode === 'add' ? 'Add' : 'Save'}
                            </StaffButton>
                        )}
                    </div>
                </form>
            </SheetContent>
        </Sheet>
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
