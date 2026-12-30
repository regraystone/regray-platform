import { usePage } from '@inertiajs/react';
import type { StaffShared } from '@/types/marketing';

/** What the menu and the bell need of whoever is signed in: staff, or a client on their own pages. */
export function useMine(): StaffShared | null {
    const { staff, client } = usePage().props;

    return (staff ?? client ?? null) as StaffShared | null;
}

/** For a page of another role that shows the Administrator more. */
export function useIsAdministrator(): boolean {
    return useMine()?.role === 'Administrator';
}
