import type { UploadLimits } from '@/hooks/use-upload-limits';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            /** The Administrator's file limits. Null for a visitor. */
            uploads: UploadLimits | null;
            [key: string]: unknown;
        };
    }
}
