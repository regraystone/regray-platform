import { usePage } from '@inertiajs/react';

export type UploadLimits = {
    /** Files of one project or chat message. */
    files: number;
    /** New files the server takes in one save. */
    at_once: number;
    file_mb: number;
    /** All files of one message together. */
    total_mb: number;
};

export const MB = 1024 * 1024;

/** The file limits the Administrator set. The server checks them again. */
export function useUploadLimits(): UploadLimits {
    return (
        usePage().props.uploads ?? {
            files: 0,
            at_once: 0,
            file_mb: 0,
            total_mb: 0,
        }
    );
}
