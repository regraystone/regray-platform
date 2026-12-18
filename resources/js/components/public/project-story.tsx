import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { PhotoCarousel } from '@/components/public/photo-carousel';
import { ProductCard } from '@/components/public/product-card';
import type { ProjectDetails } from '@/types/public';

/**
 * A finished project: its cover beside its details and story, its photos,
 * and the stones it was made with. The project page and the blog post
 * both show it.
 */
export function ProjectStory({
    project,
    title,
    back,
    storyHeading,
    category,
}: {
    project: ProjectDetails;
    title: string;
    back: ReactNode;
    storyHeading: string;
    category: { label: string; value: string };
}) {
    const details = [
        category,
        { label: 'Location', value: project.location },
        {
            label: 'Materials',
            value: project.stones.map((stone) => stone.name).join(', '),
        },
        { label: 'Year', value: String(project.year) },
    ].filter((detail) => detail.value !== '');

    return (
        <>
            <section className="lg:grid lg:grid-cols-2 lg:gap-x-12">
                <div>
                    {back}
                    <h1 className="mt-4 text-center text-3xl leading-tight font-light tracking-tight uppercase md:text-left md:text-4xl lg:text-5xl">
                        {title}
                    </h1>
                </div>
                <img
                    alt={project.name}
                    fetchPriority="high"
                    className="mt-6 aspect-[4/5] w-full rounded-md object-cover lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0 lg:aspect-[6/7]"
                    src={project.cover}
                />
                <div className="mt-8 flex flex-col md:max-w-2xl lg:col-start-1 lg:row-start-2 lg:mt-0 lg:self-end">
                    <dl className="order-2 mt-8 grid grid-cols-2 gap-x-6 gap-y-5 lg:order-1 lg:mt-0">
                        {details.map((detail) => (
                            <div key={detail.label}>
                                <dt className="text-xs font-bold text-secondary-foreground">
                                    {detail.label}
                                </dt>
                                <dd className="mt-1.5 text-sm text-foreground">
                                    {detail.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <div className="order-1 lg:order-2 lg:mt-8">
                        <h2 className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase">
                            {storyHeading}
                        </h2>
                        <p className="mt-3 text-sm leading-relaxed whitespace-pre-line text-foreground">
                            {project.excerpt}
                        </p>
                    </div>
                </div>
            </section>
            {project.images.length > 0 && (
                <section className="mt-8 lg:mt-16">
                    <PhotoCarousel
                        name={project.name}
                        images={project.images}
                    />
                </section>
            )}
            {project.stones.length > 0 && (
                <section
                    aria-labelledby="stones-used"
                    className="mt-12 border-t border-border pt-10 lg:mt-16"
                >
                    <h2
                        id="stones-used"
                        className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase"
                    >
                        Stones used
                    </h2>
                    <p className="mt-3 text-sm leading-relaxed text-foreground">
                        The stones this project was made with. Open one to see
                        its sizes, finishes and photos.
                    </p>
                    <ul className="mt-6 grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-4 lg:grid-cols-4 lg:gap-5">
                        {project.stones.map((stone) => (
                            <li key={stone.slug}>
                                <ProductCard product={stone} saveable={false} />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}

/** The plain "← Blogs" link above the title. */
export const backLinkClass =
    'inline-flex h-9 items-center justify-center gap-2 py-3 text-sm font-bold tracking-[0.08em] text-foreground uppercase transition-opacity hover:opacity-85 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

export function BackIcon() {
    return <ArrowLeft className="size-4" aria-hidden />;
}
