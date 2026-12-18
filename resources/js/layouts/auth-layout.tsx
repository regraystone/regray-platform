import { Link } from '@inertiajs/react';
import type { CSSProperties, ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { home } from '@/routes';

/** The brands shown in turn beside the sign-in screens. */
const brands = [
    {
        name: 'Regray Stone',
        photo: '/images/site/company-profile.jpg',
        logo: '/images/site/sign-in/regray-stone-logo.png',
        logoHeight: 0.62,
    },
    {
        name: 'Cucine Lube',
        photo: '/images/site/sign-in/cucine.jpg',
        logo: '/images/site/sign-in/cucine-logo.png',
        logoHeight: 1.45,
    },
    {
        name: 'Ascale',
        photo: '/images/site/sign-in/ascale.jpg',
        logo: '/images/site/sign-in/ascale-logo.png',
        logoHeight: 0.62,
    },
    {
        name: 'Faer Ambienti',
        photo: '/images/site/sign-in/faer.jpg',
        logo: '/images/site/sign-in/faer-logo.png',
        logoHeight: 0.5,
    },
    {
        name: 'Res Italia',
        photo: '/images/site/sign-in/res-italia.jpg',
        logo: '/images/site/sign-in/res-italia-logo.png',
        logoHeight: 1.1,
    },
];

const turnEvery = 6000;

export default function AuthLayout({
    eyebrow,
    title = '',
    description,
    children,
}: {
    eyebrow?: string;
    title?: string;
    description?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="light flex min-h-svh flex-col bg-paper font-sans text-ink antialiased min-[900px]:flex-row">
            <BrandPanel />
            <main
                id="main"
                className="flex flex-[1_1_auto] flex-col justify-center bg-paper px-5 pt-12 pb-16 min-[900px]:flex-[1_1_46%] min-[900px]:px-[clamp(2rem,5vw,6rem)] min-[900px]:py-[clamp(3rem,6vw,6rem)]"
            >
                <div className="mx-auto flex w-full max-w-105 flex-col gap-9">
                    <header className="flex flex-col gap-3.5">
                        {eyebrow && (
                            <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-ink-soft uppercase">
                                {eyebrow}
                            </p>
                        )}
                        <h1 className="text-[clamp(2.125rem,3vw,2.875rem)] leading-[1.05] tracking-[-0.02em]">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-[1.0625rem] leading-relaxed text-pretty text-ink-soft">
                                {description}
                            </p>
                        )}
                    </header>
                    <div>{children}</div>
                </div>
            </main>
        </div>
    );
}

/**
 * A photo of each brand in turn, with the brand logos to pick one. It stops
 * turning once a logo is picked, and never turns for people who ask for
 * reduced motion.
 */
function BrandPanel() {
    const [current, setCurrent] = useState(0);
    const [picked, setPicked] = useState(false);

    useEffect(() => {
        if (
            picked ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        const timer = window.setInterval(
            () => setCurrent((index) => (index + 1) % brands.length),
            turnEvery,
        );

        return () => window.clearInterval(timer);
    }, [picked]);

    return (
        <aside
            aria-label="Regray and its brands"
            className="flex-none bg-paper p-3 min-[900px]:sticky min-[900px]:top-0 min-[900px]:h-svh min-[900px]:flex-[1_1_54%] min-[900px]:p-4"
        >
            <div className="relative flex min-h-64 flex-col justify-between gap-6 overflow-hidden rounded-md bg-night text-white min-[900px]:h-full">
                {brands.map((brand, index) => (
                    <img
                        key={brand.name}
                        alt=""
                        aria-hidden
                        loading={index === 0 ? undefined : 'lazy'}
                        className={`absolute inset-0 size-full object-cover transition-opacity duration-1400 ease-out motion-reduce:transition-none ${index === current ? 'opacity-100' : 'opacity-0'}`}
                        src={brand.photo}
                    />
                ))}
                <div
                    aria-hidden
                    className="absolute inset-0 bg-[linear-gradient(180deg,rgb(0_0_0/0.5)_0%,rgb(0_0_0/0)_26%,rgb(0_0_0/0)_42%,rgb(0_0_0/0.78)_100%)]"
                />
                <div className="relative flex items-center justify-between gap-4 p-5 min-[900px]:p-[clamp(1.75rem,3vw,2.75rem)] min-[900px]:pb-0">
                    <Link
                        href={home()}
                        className="relative flex w-fit items-center gap-2 text-[0.8125rem] text-white min-[420px]:text-base"
                        aria-label="Regray Design Group home"
                    >
                        <span
                            aria-hidden
                            className="flex items-baseline gap-[0.55em] font-display leading-none whitespace-nowrap"
                        >
                            <span className="mr-[-0.12em] text-[1.36em] font-medium tracking-[0.12em]">
                                REGRAY
                            </span>{' '}
                            <span className="text-[1.36em] font-light tracking-[0.005em]">
                                Design Group
                            </span>
                        </span>
                    </Link>
                    <Link
                        href={home()}
                        className="shrink-0 border-b border-white/70 pb-0.5 text-[0.9375rem] font-medium whitespace-nowrap transition-colors hover:border-white min-[420px]:text-base"
                    >
                        Back to site
                    </Link>
                </div>
                <div className="relative flex flex-col gap-7 p-3 [--logo-base:15px] min-[900px]:p-[clamp(1rem,2vw,1.5rem)] min-[900px]:[--logo-base:20px] min-[1200px]:[--logo-base:24px]">
                    <div className="hidden max-w-130 flex-col gap-3 px-[clamp(0.75rem,1.2vw,1.25rem)] min-[900px]:flex [@media(max-height:699px)]:hidden">
                        <p className="text-[0.9375rem] font-semibold tracking-[0.04em] uppercase">
                            Regray Stone & Furniture
                        </p>
                        <p className="font-display text-[clamp(1.75rem,2.6vw,2.5rem)] leading-[1.12] font-light text-balance">
                            Natural stone, kitchens and interiors for your home.
                        </p>
                    </div>
                    <div className="rounded-md bg-black/45 px-4 py-4 backdrop-blur-md min-[900px]:px-6 min-[900px]:py-5">
                        <ul
                            aria-label="Our brands"
                            className="flex flex-wrap items-center justify-center gap-x-6 gap-y-3 min-[900px]:flex-nowrap min-[900px]:justify-between min-[900px]:gap-x-5"
                        >
                            {brands.map((brand, index) => (
                                <li
                                    key={brand.name}
                                    className="min-w-0 flex-[0_1_auto]"
                                >
                                    <button
                                        type="button"
                                        title={brand.name}
                                        aria-label={`Show ${brand.name}`}
                                        aria-pressed={index === current}
                                        onClick={() => {
                                            setCurrent(index);
                                            setPicked(true);
                                        }}
                                        className={`flex h-[calc(var(--logo-base)*2)] w-full cursor-pointer items-center justify-center transition-opacity duration-500 hover:opacity-100 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white ${index === current ? 'opacity-100' : 'opacity-55'}`}
                                    >
                                        <img
                                            alt=""
                                            className="w-auto max-w-full object-contain"
                                            src={brand.logo}
                                            style={
                                                {
                                                    height: `calc(var(--logo-base) * ${brand.logoHeight})`,
                                                } as CSSProperties
                                            }
                                        />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </div>
        </aside>
    );
}
