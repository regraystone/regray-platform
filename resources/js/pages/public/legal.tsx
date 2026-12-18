import { Head, Link } from '@inertiajs/react';
import { LegalBlockView } from '@/components/public/legal-body';
import { parseLegal } from '@/lib/legal-markdown';
import legal from '@/routes/legal';

type LegalDocument = {
    type: 'terms' | 'privacy' | 'refund';
    title: string;
    version: number;
    updated_at: string;
    body: string;
};

const pages = [
    { type: 'terms', label: 'Terms & Conditions', href: legal.terms() },
    { type: 'privacy', label: 'Privacy Policy', href: legal.privacy() },
    { type: 'refund', label: 'Return & Refund Policy', href: legal.refund() },
] as const;

export default function LegalPage({ document }: { document: LegalDocument }) {
    const { intro, sections } = parseLegal(document.body);

    return (
        <>
            <Head title={document.title} />
            <section className="flex flex-col items-center gap-6 px-5 pt-[clamp(3.5rem,7vw,6rem)] pb-[clamp(3rem,6vw,5rem)] text-center">
                <p className="text-[0.9375rem] font-semibold tracking-[0.04em] text-muted-foreground uppercase">
                    Last updated {document.updated_at}
                </p>
                <h1 className="font-display text-[clamp(2rem,3.4vw,3.25rem)] leading-[1.1] font-light tracking-[-0.01em] text-balance">
                    {document.title}
                </h1>
                {intro.length > 0 && (
                    <div className="flex max-w-170 flex-col gap-4 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-relaxed text-pretty text-muted-foreground">
                        {intro.map((item, index) => (
                            <LegalBlockView
                                key={index}
                                block={item}
                                className=""
                            />
                        ))}
                    </div>
                )}
            </section>
            <nav
                aria-label="Legal pages"
                className="flex flex-wrap justify-center gap-x-6 gap-y-3 border-y border-border px-4 py-5 sm:px-8"
            >
                {pages.map((page) => (
                    <Link
                        key={page.type}
                        href={page.href}
                        aria-current={
                            page.type === document.type ? 'page' : undefined
                        }
                        className="text-base font-medium underline-offset-4 hover:underline aria-[current=page]:underline"
                    >
                        {page.label}
                    </Link>
                ))}
            </nav>
            <article className="mx-auto flex max-w-180 flex-col gap-[clamp(2rem,4vw,2.75rem)] px-4 pt-[clamp(2.5rem,5vw,4rem)] pb-[clamp(5rem,9vw,8rem)] sm:px-8">
                {sections.map((section, index) => (
                    <section
                        key={section.title}
                        aria-labelledby={`legal-section-${index}`}
                        className="flex flex-col gap-3"
                    >
                        <h2
                            id={`legal-section-${index}`}
                            className="font-display text-[clamp(1.25rem,1.7vw,1.5rem)] font-light"
                        >
                            {section.title}
                        </h2>
                        {section.blocks.map((item, blockIndex) => (
                            <LegalBlockView key={blockIndex} block={item} />
                        ))}
                    </section>
                ))}
            </article>
        </>
    );
}
