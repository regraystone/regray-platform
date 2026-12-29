import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Bug,
    Pencil,
    ReceiptText,
    Settings,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { comingSoon, HubRow, HubSection } from '@/components/settings/ui';
import { useInitials } from '@/hooks/use-initials';
import { edit, settings, show } from '@/routes/profile';
import type { StaffShared } from '@/types/marketing';

/** What ProfileController sends beside the shared props. */
type ProfileSummary = {
    phone: string | null;
    company: string | null;
    /** Null until clients have a Quotations page here. */
    openQuotations: number | null;
    /** Null until clients have an Addresses page here. */
    hasDefaultAddress: boolean | null;
    /** Null until clients have a Rewards page here. */
    rewards: { points: number; tier: string } | null;
};

/** A short word in a pill beside a title: a count, Soon or Coming soon. */
const Pill = ({ children }: { children: ReactNode }) => (
    <span className="rounded-full border border-border bg-background px-2 py-0.5 text-[0.625rem] font-semibold tracking-[0.06em] whitespace-nowrap text-muted-foreground uppercase">
        {children}
    </span>
);

const cardButton =
    'mt-auto inline-flex min-h-11 items-center gap-2 self-start px-4 py-2.5 text-[0.6875rem] font-bold tracking-[0.08em] uppercase transition-colors';

/**
 * One of Activity's cards: its icon, title and pill, a line on what it holds
 * and its button, a link when the page exists, otherwise "coming soon".
 */
const ActivityCard = ({
    icon: Icon,
    title,
    pill,
    description,
    action,
    href,
}: {
    icon: LucideIcon;
    title: string;
    pill?: string;
    description: string;
    action: string;
    href?: string;
}) => (
    <div className="flex flex-col gap-3 p-5 sm:p-6">
        <div className="flex flex-wrap items-center gap-2">
            <Icon className="size-4 shrink-0" aria-hidden />
            <h4 className="text-sm font-bold tracking-[-0.02em] sm:text-base">
                {title}
            </h4>
            {pill ? <Pill>{pill}</Pill> : null}
        </div>
        <p className="mb-2 text-sm text-muted-foreground">{description}</p>
        {href ? (
            <Link
                href={href}
                className={`${cardButton} bg-foreground text-background hover:bg-foreground/80`}
            >
                {action}
                <ArrowRight className="size-3.5" aria-hidden />
            </Link>
        ) : (
            <button
                type="button"
                onClick={comingSoon}
                className={`${cardButton} cursor-pointer border border-foreground hover:bg-foreground hover:text-background`}
            >
                {action}
                <ArrowRight className="size-3.5" aria-hidden />
            </button>
        )}
    </div>
);

/**
 * Your account, copied from Regray's Profile page.
 *
 * "My Profile", then who is signed in (their initials; their name, email, the
 * phone and company they gave and, for staff, their role) with Edit profile.
 * Below, the doors in labelled groups: Account; Activity (Payment and
 * Warranties); Saved & Preferences; Feedback. Regray also draws Quotations,
 * Loyalty & Rewards, Schedule, Delivery Addresses and Saved Items for a
 * reader who has those pages; none is built here yet, so they are left out.
 *
 * Placeholder doors (Payment, Warranties and Report a Bug) are marked Soon and
 * display a "coming soon" toast when used.
 */
export default function Profile({ summary }: { summary: ProfileSummary }) {
    const getInitials = useInitials();
    const { auth, staff } = usePage<{ staff: StaffShared | null }>().props;
    const user = auth.user;
    const roles = staff?.role ? [staff.role] : [];

    return (
        <>
            <Head title="My Profile" />

            <div className="mx-auto w-full max-w-4xl">
                <div className="mb-8 border-b border-border pb-6 sm:mb-10 sm:pb-8">
                    <h1 className="font-display text-3xl font-light tracking-[-0.01em] sm:text-4xl">
                        My Profile
                    </h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Manage your account, quotations and preferences.
                    </p>
                </div>

                <div className="mb-10 grid items-center gap-6 sm:mb-12 lg:grid-cols-2 lg:gap-8">
                    <section
                        aria-label="Your account"
                        className="flex min-w-0 items-center gap-5"
                    >
                        <span className="grid size-20 shrink-0 place-items-center rounded-full bg-primary text-2xl font-normal text-primary-foreground sm:size-22">
                            {getInitials(user.name) || 'R'}
                        </span>
                        <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="truncate font-display text-xl font-normal sm:text-[1.375rem]">
                                    {user.name}
                                </p>
                                {roles.map((role) => (
                                    <Pill key={role}>{role}</Pill>
                                ))}
                            </div>
                            <p className="flex min-w-0 items-center gap-x-1.5 text-sm text-muted-foreground">
                                <span className="truncate">{user.email}</span>
                                {user.email_verified_at ? (
                                    <BadgeCheck
                                        className="size-3.5 shrink-0 text-foreground"
                                        aria-label="Verified"
                                    />
                                ) : null}
                            </p>
                            {summary.phone ? (
                                <p className="text-sm text-muted-foreground">
                                    {summary.phone}
                                </p>
                            ) : null}
                            {summary.company ? (
                                <p className="text-sm text-muted-foreground">
                                    {summary.company}
                                </p>
                            ) : null}
                            <Link
                                href={edit()}
                                className="relative mt-1.5 inline-flex items-center gap-1.5 border-b border-foreground pb-0.5 text-xs font-bold tracking-[0.06em] uppercase transition-opacity before:absolute before:inset-x-0 before:-inset-y-3.5 hover:opacity-70"
                            >
                                Edit profile
                                <Pencil className="size-3" aria-hidden />
                            </Link>
                        </div>
                    </section>
                </div>

                <div className="space-y-9 sm:space-y-10">
                    <HubSection title="Account">
                        <HubRow
                            icon={UserRound}
                            title="Profile Details"
                            description="Your name, email, password and sign-in security"
                            href={edit().url}
                        />
                    </HubSection>

                    <section>
                        <h3 className="mb-3 text-[0.6875rem] font-bold tracking-[0.16em] text-foreground uppercase">
                            Activity
                        </h3>
                        <div className="grid divide-y divide-border border border-border md:grid-cols-2 md:divide-x md:divide-y-0">
                            <ActivityCard
                                icon={ReceiptText}
                                title="Payment"
                                pill="Soon"
                                description="Payments and refunds on your quotations, with their receipts and status."
                                action="View payments"
                            />
                            <ActivityCard
                                icon={ShieldCheck}
                                title="Warranties"
                                pill="Soon"
                                description="Your coverage and terms."
                                action="View warranties"
                            />
                        </div>
                    </section>

                    <HubSection title="Saved & Preferences">
                        <HubRow
                            icon={Settings}
                            title="Settings"
                            description="Account, help & support, and your session"
                            href={settings().url}
                        />
                    </HubSection>

                    <HubSection title="Feedback">
                        <HubRow
                            icon={Bug}
                            title="Report a Bug"
                            description="Report issues and feedback"
                            onClick={comingSoon}
                            tag="Soon"
                        />
                    </HubSection>
                </div>
            </div>
        </>
    );
}

Profile.layout = { breadcrumbs: [{ title: 'Profile', href: show() }] };
