import { router, usePage, usePoll } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { useEffect, useRef } from 'react';

/** Forms only need the menu's counts, so their own lists are not loaded again. */
const forms = [
    'marketing/record-client',
    'marketing/record-inquiry',
    'marketing/book-visit',
];

/** Tells the server nobody is looking, so an open chat is not marked as read. */
function headers(): Record<string, string> {
    return document.hidden ? { 'X-Background-Refresh': '1' } : {};
}

/**
 * Keeps an open staff page up to date: at once when the server says something
 * changed, and once a minute in case that message never comes.
 */
export function useLiveWork(): void {
    const { props, component } = usePage();
    const userId = props.auth.user.id;
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const only = forms.includes(component) ? ['staff'] : undefined;

    const refresh = () => {
        clearTimeout(timer.current);

        // Several changes at once, such as a new lead and its first message, load the page once.
        timer.current = setTimeout(() => {
            router.reload({ only, headers: headers() });
        }, 250);
    };

    useEffect(() => () => clearTimeout(timer.current), []);

    useEcho(
        'marketing',
        ['.work.changed', '.conversation.updated'],
        refresh,
        [component],
        'private',
    );
    useEcho(
        `App.Models.User.${userId}`,
        [
            '.conversation.updated',
            '.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated',
        ],
        refresh,
        [component],
        'private',
    );

    usePoll(60_000, () => ({ only, headers: headers() }));
}
