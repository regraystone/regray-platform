import { Head, Link } from '@inertiajs/react';
import { Wordmark } from '@/components/public/wordmark';
import { contact, home } from '@/routes';

const tiles = [
    { digit: '4', image: '/images/site/not-found-4a.jpg', mirrored: true },
    { digit: '0', image: '/images/site/not-found-0.jpg', mirrored: false },
    { digit: '4', image: '/images/site/not-found-4b.jpg', mirrored: false },
];

/** Shown, on its own, for any address the website does not have. */
export default function NotFound() {
    return (
        <>
            <Head title="Page not found" />
            <main className="flex min-h-screen flex-col gap-[clamp(1.75rem,3vw,2.5rem)] bg-background p-4 pb-8 text-foreground sm:p-8 sm:pb-10">
                <div
                    aria-hidden={true}
                    className="grid min-h-65 flex-1 grid-cols-3 gap-2 sm:gap-4"
                >
                    {tiles.map((tile, index) => (
                        <div
                            key={index}
                            className="relative flex items-center justify-center overflow-hidden rounded-md bg-[#2a2622]"
                        >
                            <img
                                alt=""
                                className={`absolute inset-0 size-full object-cover brightness-[.8] ${tile.mirrored ? '-scale-x-100' : ''}`}
                                src={tile.image}
                            />
                            <span className="relative font-display text-[min(36vw,30rem)] leading-none font-medium text-white sm:text-[min(31vw,52vh)]">
                                {tile.digit}
                            </span>
                        </div>
                    ))}
                </div>
                <div className="grid grid-cols-1 items-end gap-x-4 gap-y-8 lg:grid-cols-3">
                    <div className="flex flex-col gap-4 lg:col-span-2">
                        <Link
                            href={home()}
                            className="relative mb-2 flex items-center gap-2 self-start text-[0.8125rem]"
                            aria-label="Regray Design Group home"
                        >
                            <Wordmark />
                        </Link>
                        <h1 className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light tracking-[-0.01em] text-balance">
                            We can’t find this page.
                        </h1>
                        <p className="max-w-150 text-[clamp(1.0625rem,1.3vw,1.1875rem)] leading-relaxed text-pretty text-[oklch(0.45_0_0)]">
                            The link may be old, or the address may have a typo.
                            Start again from the home page, or tell our team
                            what you were looking for.
                        </p>
                    </div>
                    <div className="flex flex-col gap-3 sm:flex-row lg:flex-col">
                        <Link
                            href={home()}
                            className="inline-flex min-h-13 items-center justify-center rounded-md bg-foreground px-7 py-3.5 text-center text-base font-semibold text-background transition-colors hover:bg-foreground/80"
                        >
                            Go to the home page
                        </Link>
                        <Link
                            href={contact()}
                            className="inline-flex min-h-13 items-center justify-center rounded-md border border-foreground px-7 py-3.5 text-center text-base font-semibold transition-colors hover:bg-foreground hover:text-background"
                        >
                            Contact our team
                        </Link>
                    </div>
                </div>
            </main>
        </>
    );
}
