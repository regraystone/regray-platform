import type { Paging } from '@/types/marketing';

export type RoleOption = { value: string; label: string; can: string[] };

export type AccountRow = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    two_factor: boolean;
    last_sign_in: string | null;
    temporary: boolean;
    deactivated: boolean;
};

export type AccountDetail = {
    id: number;
    name: string;
    email: string;
    phone: string;
    role: string | null;
    role_label: string | null;
    since: string | null;
    verified: boolean;
    two_factor: boolean;
    last_sign_in: string | null;
    password: string;
    deactivated: {
        on: string;
        by: string | null;
        reason: string | null;
    } | null;
    is_me: boolean;
};

export type PermissionItem = {
    value: string;
    label: string;
    on: boolean;
    fixed: string | null;
};

export type PermissionGroup = { name: string; permissions: PermissionItem[] };

export type { Paging };
