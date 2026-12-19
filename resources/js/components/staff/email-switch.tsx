import { router } from '@inertiajs/react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { email } from '@/routes/staff/notifications';

/** Whether new messages and updates also go to the user's email. */
export function EmailSwitch({ on, address }: { on: boolean; address: string }) {
    const [isSaving, setIsSaving] = useState(false);

    return (
        <div className="flex items-center justify-between gap-4">
            <div className="min-w-0">
                <p id="email-switch" className="font-semibold">
                    Email me about new messages and updates
                </p>
                <p className="mt-0.5 text-[13px] break-words text-quiet">
                    Work handed to you and 24-hour reminders also go to{' '}
                    {address}.
                </p>
            </div>
            <button
                type="button"
                role="switch"
                aria-checked={on}
                aria-labelledby="email-switch"
                disabled={isSaving}
                onClick={() =>
                    router.post(
                        email(),
                        { on: !on },
                        {
                            preserveScroll: true,
                            preserveState: true,
                            onStart: () => setIsSaving(true),
                            onFinish: () => setIsSaving(false),
                        },
                    )
                }
                className="grid min-h-11 shrink-0 cursor-pointer place-items-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
            >
                <span
                    className={cn(
                        'block h-6 w-11 rounded-full p-0.5 transition-colors',
                        on ? 'bg-neutral-900' : 'bg-neutral-400',
                    )}
                >
                    <span
                        className={cn(
                            'block size-5 rounded-full bg-white transition-transform',
                            on && 'translate-x-5',
                        )}
                    />
                </span>
            </button>
        </div>
    );
}
