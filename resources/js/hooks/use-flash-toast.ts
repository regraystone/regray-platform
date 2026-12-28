import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](data.message);
        });
    }, []);
}

/** For onSuccess: a blocked action comes back as an error message, so its window stays open with what was typed. */
export function unlessBlocked(done: () => void) {
    return (page: Page): void => {
        const flash = page.flash as { toast?: FlashToast } | undefined;

        if (flash?.toast?.type !== 'error') {
            done();
        }
    };
}
