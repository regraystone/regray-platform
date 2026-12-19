import { useEcho } from '@laravel/echo-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { typing } from '@/routes/staff/inbox';

/** How often the others are told, and how long they show it. */
const EVERY = 3_000;
const SHOWN = 5_000;

function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
}

/** Who is writing in this chat, and a way to say that the user is. */
export function useTyping(chatId: number): {
    people: string[];
    tell: () => void;
} {
    const userId = usePage().props.auth.user.id;
    const [people, setPeople] = useState<string[]>([]);
    const timers = useRef(new Map<string, ReturnType<typeof setTimeout>>());
    const told = useRef(0);

    useEcho<{ id: number; name: string }>(
        `App.Models.User.${userId}`,
        '.conversation.typing',
        ({ id, name }) => {
            if (id !== chatId) {
                return;
            }

            clearTimeout(timers.current.get(name));
            timers.current.set(
                name,
                setTimeout(
                    () => setPeople((now) => now.filter((who) => who !== name)),
                    SHOWN,
                ),
            );
            setPeople((now) => (now.includes(name) ? now : [...now, name]));
        },
        [chatId],
        'private',
    );

    useEffect(() => {
        const running = timers.current;

        return () => running.forEach((timer) => clearTimeout(timer));
    }, []);

    const tell = useCallback(() => {
        if (Date.now() - told.current < EVERY) {
            return;
        }

        told.current = Date.now();
        // Nothing to do when it fails: the message itself still goes out.
        void fetch(typing(chatId).url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
        }).catch(() => undefined);
    }, [chatId]);

    return { people, tell };
}
