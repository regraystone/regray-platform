import type { Paging } from '@/types/marketing';

/** A role, with how many permissions it has. */
export type RoleOption = { value: string; label: string; can: number };

export type AccountRow = {
    id: number;
    name: string;
    email: string;
    phone: string;
    role: string | null;
    role_label: string | null;
    since: string | null;
    two_factor: boolean;
    /** "Dec 29, 2026", and the shorter "Dec 29". */
    last_sign_in: string | null;
    signed_in: string | null;
    deactivated: boolean;
    is_me: boolean;
    /** What someone else must have before it can be deactivated. */
    open: { inquiries: number; leads: number; visits: number };
};

export type RoleRow = {
    value: string;
    label: string;
    people: string[];
    editable: boolean;
    /** Why each permission that cannot be moved for this role is fixed. */
    fixed: Record<string, string>;
    permissions: string[];
};

export type PermissionGroup = {
    name: string;
    permissions: { value: string; label: string }[];
};

export type { Paging };
