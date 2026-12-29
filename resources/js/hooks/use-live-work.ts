import { router, usePage, usePoll } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { useEffect, useRef } from 'react';
import type { StaffShared } from '@/types/marketing';

/** Forms only need the menu's counts, so their own lists are not loaded again. */
const forms = [
    'marketing/record-client',
    'marketing/record-inquiry',
    'marketing/book-visit',
    'staff/edit-inquiry',
    'sales/quotation',
];

/**
 * Pages that are never reloaded on their own. Reloading the security page
 * while two-factor is being set up makes Fortify throw the new secret away,
 * so the code from the app would no longer match.
 */
const still = ['settings/security'];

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
    const role = (props.staff as StaffShared | null)?.role;
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const only = forms.includes(component) ? ['staff'] : undefined;
    const isStill = useRef(still.includes(component));

    const refresh = () => {
        clearTimeout(timer.current);

        if (isStill.current) {
            return;
        }

        // Several changes at once, such as a new lead and its first message, load the page once.
        timer.current = setTimeout(() => {
            router.reload({ only, headers: headers() });
        }, 250);
    };

    useEffect(() => {
        isStill.current = still.includes(component);
    }, [component]);

    useEffect(() => () => clearTimeout(timer.current), []);

    // Marketing hears of unclaimed leads, and the Owner's inbox of every group
    // chat. The others listen to their own channel here too.
    const shared =
        (role === 'Owner' || role === 'Administrator') &&
        component === 'staff/inbox'
            ? 'group-chats'
            : `App.Models.User.${userId}`;

    useEcho(
        role === 'Marketing' ? 'marketing' : shared,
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

    usePoll(60_000, () => ({
        only,
        headers: headers(),
        onBefore: () => !isStill.current,
    }));
}
