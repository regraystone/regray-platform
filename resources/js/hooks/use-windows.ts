import { useRef, useState } from 'react';

/** What had the focus. For an item of a row's menu, the dots that opened it. */
const focused = () => {
    const menu = document.activeElement?.closest('[role=menu]');

    return menu
        ? document.getElementById(menu.getAttribute('aria-labelledby') ?? '')
        : (document.activeElement as HTMLElement | null);
};

/** The window that is open on a page, which can open another. Closing gives the focus back. */
export function useWindows<T>() {
    const [opened, setOpened] = useState<T | null>(null);
    const opener = useRef<HTMLElement | null>(null);

    return {
        opened,
        open: (next: T) => {
            if (opened === null) {
                opener.current = focused();
            }

            setOpened(next);
        },
        close: (stays: boolean) => {
            if (!stays) {
                setOpened(null);
                // One window can open another, so the last one does not know what opened the first.
                setTimeout(() => opener.current?.focus());
            }
        },
    };
}
