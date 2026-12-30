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
import TierCard from '@/components/tier-card';
import { dashboard, login, register } from '@/routes';

type Props = {
    /** What a point is worth, in pesos. */
    pointValue: number;
    /** Lowest first. */
    tiers: { name: string; from: number; rate: string }[];
    /** Each with the place of its first tier. */
    benefits: { name: string; from: number }[];
};

/** The icons of the benefits Regray started with. Another one shows a gift. */
const icons: Record<string, LucideIcon> = {
    'Member-exclusive promotions': Sparkles,
    'Complimentary storage': Warehouse,
    'Cross-brand discounts': ArrowLeftRight,
    'Extended price validity': CalendarClock,
    'Lifetime maintenance discounts': Wrench,
    'Complimentary maintenance': ShieldCheck,
    'Free additional 2-year warranty': ShieldPlus,
};

const redeemable: { name: string; icon: LucideIcon }[] = [
    { name: 'Product credits', icon: Package },
    { name: 'Product discounts', icon: Tag },
    { name: 'Delivery credits', icon: Truck },
    { name: 'Installation credits', icon: Hammer },
    { name: 'Furniture and home accessories', icon: Sofa },
];

const pointValues = [1_000, 10_000, 50_000, 100_000, 500_000, 1_000_000];

const terms = [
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

/** "₱25", or "₱0.25" with its centavos. */
const pesos = (value: number) =>
    `₱${value.toLocaleString('en-PH', { minimumFractionDigits: Number.isInteger(value) ? 0 : 2, maximumFractionDigits: 2 })}`;

/** "₱1M", or in full when it is not a round number. */
const short = (value: number) =>
    value >= 1_000_000 && value % 100_000 === 0
        ? `₱${value / 1_000_000}M`
        : pesos(value);

/** "Silver earns 1%, Gold 1.5% and Black 3%" */
const listed = (items: string[]) =>
    items.length < 2
        ? items.join('')
        : `${items.slice(0, -1).join(', ')} and ${items.at(-1)}`;

export default function Rewards({
    pointValue,
    tiers: current,
    benefits: listedBenefits,
}: Props) {
    const tiers = current.map((tier, index) => {
        const next = current[index + 1];

        return {
            name: tier.name,
            rate: `${tier.rate}%`,
            range: !next
                ? `${short(tier.from)} and above`
                : index === 0
                  ? `Below ${short(next.from)} lifetime purchases`
                  : `${short(tier.from)} to below ${short(next.from)}`,
        };
    });
    // The first row shows each tier's rate instead of a tick.
    const benefits = [
        { name: 'Loyalty rewards', icon: BadgePercent, from: 0, rates: true },
        ...listedBenefits.map((benefit) => ({
            ...benefit,
            icon: icons[benefit.name] ?? Gift,
            rates: false,
        })),
    ];
    const forWhom = (from: number) =>
        from === 0
            ? 'For all members'
            : from === tiers.length - 1
              ? `For ${tiers[from].name} members`
              : `From ${tiers[from].name} and above`;
    // What the first tier spends for one point.
    const perPoint = pesos((pointValue * 100) / Number(current[0].rate));
    const allTerms = [
        `Every ${perPoint} spent earns 1 base point, and your membership tier multiplies it: ${listed(tiers.map((tier, index) => `${tier.name} ${index === 0 ? 'earns ' : ''}${tier.rate}`))} back in points.`,
        `1 point is worth ${pesos(pointValue)} when you redeem it.`,
        ...terms,
    ];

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
                        `Every ${perPoint} you spend earns a point, credited once your project is fully paid. Higher tiers earn more.`,
                    ],
                    [
                        'Grow',
                        'Your membership upgrades on its own as your lifetime purchases grow, and never resets.',
                    ],
                    [
                        'Redeem',
                        `Each point is worth ${pesos(pointValue)} towards product, delivery and installation credits, furniture and more.`,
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
                        <li key={tier.name} className="flex flex-col gap-2.5">
                            <TierCard
                                tier={tier.name}
                                rate={tier.rate}
                                size="large"
                                className="max-w-none"
                            />
                            <span className="text-sm text-muted-foreground">
                                {tier.range}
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
                                        {forWhom(benefit.from)}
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
                                            {pesos(points * pointValue)}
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
                    {allTerms.map((term) => (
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
