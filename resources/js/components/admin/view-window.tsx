import type { ComponentProps, ReactNode } from 'react';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import { Details } from '@/components/staff/details';

/** Shows a row in a window, with nothing to change. */
export function ViewWindow({
    title,
    description,
    rows,
    top,
    action,
    onClose,
    children,
}: {
    title: string;
    description?: string;
    rows: ComponentProps<typeof Details>['rows'];
    /** Above the rows, such as a tier's card. */
    top?: ReactNode;
    /** Another way on, beside Close. */
    action?: ReactNode;
    onClose: () => void;
    /** Below the rows. */
    children?: ReactNode;
}) {
    return (
        <CatalogDrawer
            open
            mode="view"
            title={title}
            description={description}
            processing={false}
            viewAction={action}
            onClose={onClose}
            onSubmit={onClose}
        >
            {top}
            <Details lined rows={rows} />
            {children}
        </CatalogDrawer>
    );
}
