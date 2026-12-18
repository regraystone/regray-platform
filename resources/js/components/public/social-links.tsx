import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Social = { platform: string; name: string; url: string; icon: ReactNode };

/** Regray Design Group on social media. */
export const socials: Social[] = [
    {
        platform: 'instagram',
        name: 'Instagram',
        url: 'https://www.instagram.com/regraystoneph/',
        icon: (
            <svg
                width="18"
                height="18"
                viewBox="0 0 24 24"
                aria-hidden={true}
                fill="none"
                stroke="currentColor"
                strokeWidth="1.7"
            >
                <rect x="3.5" y="3.5" width="17" height="17" rx="4.5" />
                <circle cx="12" cy="12" r="4" />
                <circle
                    cx="17.3"
                    cy="6.7"
                    r=".9"
                    fill="currentColor"
                    stroke="none"
                />
            </svg>
        ),
    },
    {
        platform: 'facebook',
        name: 'Facebook',
        url: 'https://www.facebook.com/Regraystone',
        icon: (
            <svg
                width="18"
                height="18"
                viewBox="0 0 24 24"
                aria-hidden={true}
                fill="currentColor"
            >
                <path d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.8v3h2.6V21h3.1z" />
            </svg>
        ),
    },
    {
        platform: 'pinterest',
        name: 'Pinterest',
        url: 'https://ph.pinterest.com/regraystone/',
        icon: (
            <svg
                width="18"
                height="18"
                viewBox="0 0 24 24"
                aria-hidden={true}
                fill="currentColor"
            >
                <path d="M12 2a10 10 0 0 0-3.6 19.3c-.1-.8-.2-2 0-2.9l1.2-5s-.3-.6-.3-1.5c0-1.4.8-2.5 1.8-2.5.9 0 1.3.7 1.3 1.5 0 .9-.6 2.2-.9 3.4-.2 1 .5 1.9 1.6 1.9 1.9 0 3.3-2 3.3-4.9 0-2.5-1.8-4.3-4.4-4.3-3 0-4.8 2.3-4.8 4.6 0 .9.4 1.9.8 2.4l.1.4-.3 1.2c0 .2-.2.2-.4.1-1.3-.6-2.1-2.5-2.1-4 0-3.3 2.4-6.3 6.9-6.3 3.6 0 6.4 2.6 6.4 6 0 3.6-2.3 6.5-5.4 6.5-1.1 0-2.1-.6-2.4-1.2l-.7 2.5c-.2.9-.9 2.1-1.3 2.8A10 10 0 1 0 12 2z" />
            </svg>
        ),
    },
    {
        platform: 'youtube',
        name: 'YouTube',
        url: 'https://www.youtube.com/@regraystone',
        icon: (
            <svg
                width="18"
                height="18"
                viewBox="0 0 24 24"
                aria-hidden={true}
                fill="currentColor"
            >
                <path
                    fillRule="evenodd"
                    d="M21.6 7.2a2.5 2.5 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4a2.5 2.5 0 0 0-1.8 1.8C2 8.8 2 12 2 12s0 3.2.4 4.8a2.5 2.5 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8c.4-1.6.4-4.8.4-4.8s0-3.2-.4-4.8zM10 15V9l5.2 3L10 15z"
                />
            </svg>
        ),
    },
    {
        platform: 'tiktok',
        name: 'TikTok',
        url: 'https://www.tiktok.com/@regraystone',
        icon: (
            <svg
                width="17"
                height="17"
                viewBox="0 0 24 24"
                aria-hidden={true}
                fill="currentColor"
            >
                <path d="M16.6 3h-3.1v12.2a2.8 2.8 0 1 1-2-2.7V9.3a6 6 0 1 0 5.1 5.9V9.1a7.6 7.6 0 0 0 4.4 1.4V7.4a4.4 4.4 0 0 1-4.4-4.4z" />
            </svg>
        ),
    },
    {
        platform: 'linkedin',
        name: 'LinkedIn',
        url: 'https://ph.linkedin.com/company/regraystone',
        icon: (
            <svg
                width="17"
                height="17"
                viewBox="0 0 24 24"
                aria-hidden={true}
                fill="currentColor"
            >
                <path d="M5 3.5a2.2 2.2 0 1 1 0 4.4 2.2 2.2 0 0 1 0-4.4zM3.1 9.4h3.8V21H3.1zM9.4 9.4h3.6V11h.1c.5-.9 1.7-1.9 3.6-1.9 3.8 0 4.5 2.5 4.5 5.8V21h-3.8v-5.4c0-1.3 0-2.9-1.8-2.9s-2.1 1.4-2.1 2.8V21H9.4z" />
            </svg>
        ),
    },
];

/** The icon for a social media platform, by its value ("facebook"). */
export function socialIcon(platform: string): ReactNode {
    return socials.find((social) => social.platform === platform)?.icon ?? null;
}

/**
 * Round social media buttons. `tone` is the background they sit on: the
 * navy footer or a light page.
 */
export function SocialLinks({
    tone = 'dark',
    className,
}: {
    tone?: 'dark' | 'light';
    className?: string;
}) {
    return (
        <ul
            aria-label="Regray on social media"
            className={cn(
                'flex flex-wrap items-center justify-center gap-2',
                className,
            )}
        >
            {socials.map((social) => (
                <li key={social.name}>
                    <a
                        href={social.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        title={social.name}
                        className={cn(
                            'flex size-11 items-center justify-center rounded-full border transition-colors',
                            tone === 'dark'
                                ? 'border-white/30 text-white hover:border-white hover:bg-white hover:text-navy'
                                : 'border-line text-foreground hover:border-foreground hover:bg-foreground hover:text-background',
                        )}
                    >
                        {social.icon}
                        <span className="sr-only">
                            {social.name} (opens in a new tab)
                        </span>
                    </a>
                </li>
            ))}
        </ul>
    );
}
