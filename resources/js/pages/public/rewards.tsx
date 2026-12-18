import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowLeftRight,
    BadgePercent,
    CalendarClock,
    Check,
    Gift,
    Hammer,
    Package,
    ShieldCheck,
    ShieldPlus,
    Sofa,
    Sparkles,
    Tag,
    Truck,
    Warehouse,
    Wrench,
} from 'lucide-react';
import { dashboard, login, register } from '@/routes';

/** The membership tiers, lowest first. */
const tiers = [
    {
        name: 'Silver',
        range: 'Below ₱1M lifetime purchases',
        rate: '1%',
        swatch: 'linear-gradient(135deg, rgb(241, 240, 238) 0%, rgb(217, 215, 211) 45%, rgb(236, 234, 230) 60%, rgb(201, 198, 193) 100%)',
    },
    {
        name: 'Gold',
        range: '₱1M to below ₱5M',
        rate: '1.5%',
        swatch: 'linear-gradient(135deg, rgb(239, 226, 200) 0%, rgb(214, 185, 138) 45%, rgb(234, 215, 178) 62%, rgb(191, 154, 98) 100%)',
    },
    {
        name: 'Platinum',
        range: '₱5M to below ₱10M',
        rate: '2%',
        swatch: 'linear-gradient(135deg, rgb(227, 228, 230) 0%, rgb(169, 171, 176) 42%, rgb(210, 211, 214) 60%, rgb(141, 143, 149) 100%)',
    },
    {
        name: 'Black',
        range: '₱10M and above',
        rate: '3%',
        swatch: 'linear-gradient(135deg, rgb(58, 56, 53) 0%, rgb(18, 17, 16) 45%, rgb(43, 41, 38) 62%, rgb(5, 5, 5) 100%)',
    },
];

/**
 * Each benefit, and from which tier it applies (0 Silver to 3 Black). The
 * loyalty rewards row shows each tier's rate instead of a tick.
 */
const benefits: {
    name: string;
    icon: LucideIcon;
    from: number;
    rates?: boolean;
}[] = [
    { name: 'Loyalty rewards', icon: BadgePercent, from: 0, rates: true },
    { name: 'Member-exclusive promotions', icon: Sparkles, from: 0 },
    { name: 'Complimentary storage', icon: Warehouse, from: 0 },
    { name: 'Cross-brand discounts', icon: ArrowLeftRight, from: 1 },
    { name: 'Extended price validity', icon: CalendarClock, from: 1 },
    { name: 'Lifetime maintenance discounts', icon: Wrench, from: 2 },
    { name: 'Complimentary maintenance', icon: ShieldCheck, from: 3 },
    { name: 'Free additional 2-year warranty', icon: ShieldPlus, from: 3 },
];

const forWhom = [
    'For all members',
    'From Gold and above',
    'From Platinum and above',
    'For Black members',
];

const redeemable: { name: string; icon: LucideIcon }[] = [
    { name: 'Product credits', icon: Package },
    { name: 'Product discounts', icon: Tag },
    { name: 'Delivery credits', icon: Truck },
    { name: 'Installation credits', icon: Hammer },
    { name: 'Furniture and home accessories', icon: Sofa },
];

/** A point is worth ₱0.25. */
const pointValues = [1_000, 10_000, 50_000, 100_000, 500_000, 1_000_000];

const terms = [
    'Every ₱25 spent earns 1 base point, and your membership tier multiplies it: Silver earns 1%, Gold 1.5%, Platinum 2% and Black 3% back in points.',
    '1 point is worth ₱0.25 when you redeem it.',
    'Points are credited once a project is fully paid.',
    'Points never expire.',
    'Points cannot be transferred, and cannot be exchanged for cash.',
    'Your membership upgrades on its own as your lifetime purchases grow, and never resets. Redeeming points does not affect it.',
    'If a project is refunded, in full or in part, the points it earned are taken back and it no longer counts toward your lifetime purchases.',
    'Storage duration, maintenance coverage, cross-brand discounts and extended price validity are subject to final approval.',
];

const card =
    'rounded-xl border border-[#e7e1d8] bg-gradient-to-br from-[#fbf9f6] to-[#f1ece4]';
const sectionHeading =
    'font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light tracking-[0.02em] uppercase';
const sectionLead =
    'max-w-150 text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground';
const peso = new Intl.NumberFormat('en-PH');

export default function Rewards() {
    return (
        <>
            <Head title="Regray Rewards" />
            <section className="flex flex-col items-center gap-6 px-5 pt-[clamp(3.5rem,7vw,6rem)] pb-[clamp(3rem,6vw,5rem)] text-center">
                <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                    Regray Rewards
                </p>
                <h1 className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light tracking-[-0.01em] text-balance">
                    A lifetime membership for your design journey
                </h1>
                <div className="max-w-170 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-relaxed text-pretty">
                    <p>
                        Earn points on every purchase, unlock exclusive benefits
                        as your membership grows, and get more value across
                        Regray brands. Your points never expire.
                    </p>
                    <JoinButtons className="mt-8" />
                </div>
            </section>

            <section
                aria-label="How it works"
                className="mx-auto grid max-w-5xl grid-cols-1 gap-10 px-5 pb-[clamp(3.5rem,7vw,6rem)] text-center md:grid-cols-3"
            >
                {[
                    [
                        'Earn',
                        'Every ₱25 you spend earns a point, credited once your project is fully paid. Higher tiers earn more.',
                    ],
                    [
                        'Grow',
                        'Your membership upgrades on its own as your lifetime purchases grow, and never resets.',
                    ],
                    [
                        'Redeem',
                        'Each point is worth ₱0.25 towards product, delivery and installation credits, furniture and more.',
                    ],
                ].map(([title, text]) => (
                    <div
                        key={title}
                        className="flex flex-col gap-3 border-t border-foreground pt-5"
                    >
                        <h2 className="font-display text-[clamp(1.1875rem,1.4vw,1.3125rem)]">
                            {title}
                        </h2>
                        <p className="text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                            {text}
                        </p>
                    </div>
                ))}
            </section>

            <section
                aria-labelledby="rewards-tiers"
                className="mx-auto max-w-6xl px-4 pb-[clamp(4rem,8vw,7rem)] sm:px-8"
            >
                <SectionTitle id="rewards-tiers" title="Membership tiers">
                    Your tier follows your lifetime purchases, and sets how much
                    you earn back in points.
                </SectionTitle>
                <ul className="grid grid-cols-2 gap-3 md:grid-cols-4">
                    {tiers.map((tier) => (
                        <li
                            key={tier.name}
                            className={`${card} flex flex-col gap-2 p-4`}
                        >
                            <span
                                className="mb-1 h-11 w-16 rounded-md shadow-inner"
                                aria-hidden
                                style={{ background: tier.swatch }}
                            />
                            <span className="font-semibold">{tier.name}</span>
                            <span className="text-sm text-muted-foreground">
                                {tier.range}
                            </span>
                            <span className="mt-auto pt-1">
                                <span className="text-xl font-semibold">
                                    {tier.rate}
                                </span>{' '}
                                <span className="text-sm">rewards</span>
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            <section
                aria-labelledby="rewards-benefits"
                className="mx-auto max-w-6xl px-4 pb-[clamp(4rem,8vw,7rem)] sm:px-8"
            >
                <SectionTitle id="rewards-benefits" title="Membership benefits">
                    Every member earns rewards and gets member-exclusive
                    promotions. More benefits unlock as you move up.
                </SectionTitle>
                <div className="flex flex-col gap-6">
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                        {benefits.map((benefit) => (
                            <li
                                key={benefit.name}
                                className={`${card} flex min-h-32 flex-col gap-3 p-4`}
                            >
                                <span className="flex items-center justify-between">
                                    <benefit.icon
                                        className="size-6 stroke-[1.4]"
                                        aria-hidden
                                    />
                                </span>
                                <span className="mt-auto flex flex-col gap-1">
                                    <span className="leading-snug font-semibold">
                                        {benefit.name}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {forWhom[benefit.from]}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                    <div
                        role="region"
                        aria-label="Membership benefits by tier"
                        tabIndex={0}
                        className={`${card} overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-foreground`}
                    >
                        <table className="w-full min-w-120 text-left text-[0.9375rem]">
                            <caption className="sr-only">
                                Membership benefits by tier
                            </caption>
                            <thead>
                                <tr className="border-b border-[#e7e1d8]">
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-semibold"
                                    >
                                        Benefits
                                    </th>
                                    {tiers.map((tier) => (
                                        <th
                                            key={tier.name}
                                            scope="col"
                                            className="px-3 py-3 text-center font-semibold"
                                        >
                                            {tier.name}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {benefits.map((benefit) => (
                                    <tr
                                        key={benefit.name}
                                        className="border-b border-[#e7e1d8] last:border-0"
                                    >
                                        <th
                                            scope="row"
                                            className="px-4 py-3 font-normal"
                                        >
                                            {benefit.name}
                                        </th>
                                        {tiers.map((tier, level) => (
                                            <td
                                                key={tier.name}
                                                className="px-3 py-3 text-center"
                                            >
                                                {benefit.rates ? (
                                                    tier.rate
                                                ) : level >= benefit.from ? (
                                                    <Check
                                                        className="mx-auto size-4"
                                                        aria-label="Included"
                                                    />
                                                ) : (
                                                    <span
                                                        className="text-muted-foreground"
                                                        aria-label="Not included"
                                                    >
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section
                aria-labelledby="rewards-redeem"
                className="mx-auto grid max-w-6xl grid-cols-1 gap-x-10 gap-y-8 px-4 pb-[clamp(4rem,8vw,7rem)] sm:px-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]"
            >
                <div>
                    <SectionTitle
                        id="rewards-redeem"
                        title="Redeemable rewards"
                    >
                        Use your points towards your next project.
                    </SectionTitle>
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        {redeemable.map((item) => (
                            <li
                                key={item.name}
                                className={`${card} flex flex-col gap-6 p-4`}
                            >
                                <span className="flex size-11 items-center justify-center rounded-full bg-background shadow-xs">
                                    <item.icon
                                        className="size-5 stroke-[1.4]"
                                        aria-hidden
                                    />
                                </span>
                                <span className="leading-snug font-semibold">
                                    {item.name}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
                <div>
                    <SectionTitle id="rewards-value" title="Points value" />
                    <div className={`${card} overflow-hidden`}>
                        <table className="w-full text-left text-[0.9375rem]">
                            <caption className="sr-only">
                                Points redemption value
                            </caption>
                            <thead>
                                <tr className="border-b border-[#e7e1d8]">
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-semibold"
                                    >
                                        Points
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right font-semibold"
                                    >
                                        Redemption value
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {pointValues.map((points) => (
                                    <tr
                                        key={points}
                                        className="border-b border-[#e7e1d8] last:border-0"
                                    >
                                        <td className="px-4 py-2.5">
                                            {peso.format(points)}
                                        </td>
                                        <td className="px-4 py-2.5 text-right">
                                            ₱{peso.format(points / 4)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section
                aria-labelledby="rewards-terms"
                className="mx-auto max-w-3xl px-4 pb-[clamp(4rem,8vw,7rem)] sm:px-8"
            >
                <SectionTitle id="rewards-terms" title="Terms & conditions" />
                <ul className="flex flex-col gap-2.5 text-[0.9375rem] leading-relaxed">
                    {terms.map((term) => (
                        <li key={term} className="flex gap-3">
                            <Gift
                                className="mt-1 size-4 shrink-0 text-[#9a7640]"
                                aria-hidden
                            />
                            <span>{term}</span>
                        </li>
                    ))}
                </ul>
            </section>

            <section
                aria-labelledby="rewards-join"
                className="flex flex-col items-center gap-6 px-5 pb-[clamp(5rem,9vw,8rem)] text-center"
            >
                <h2
                    id="rewards-join"
                    className="font-display text-[clamp(1.625rem,2.2vw,2.125rem)] font-light"
                >
                    Lifetime membership. Non-expiring points. Rewards across
                    brands.
                </h2>
                <JoinButtons className="mt-2" />
            </section>
        </>
    );
}

function SectionTitle({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-4 pb-[clamp(2rem,4vw,3.5rem)] text-center">
            <h2 id={id} className={sectionHeading}>
                {title}
            </h2>
            {children && <p className={sectionLead}>{children}</p>}
        </div>
    );
}

/** "Sign up to join" and "Log in to see your points", or the account for a member. */
function JoinButtons({ className }: { className: string }) {
    const { auth } = usePage().props;

    return (
        <div className={`flex flex-wrap justify-center gap-4 ${className}`}>
            {auth.user ? (
                <Link
                    href={dashboard()}
                    className="inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80"
                >
                    See your points
                </Link>
            ) : (
                <>
                    <Link
                        href={register()}
                        className="inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80"
                    >
                        Sign up to join
                    </Link>
                    <Link
                        href={login()}
                        className="inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background"
                    >
                        Log in to see your points
                    </Link>
                </>
            )}
        </div>
    );
}
