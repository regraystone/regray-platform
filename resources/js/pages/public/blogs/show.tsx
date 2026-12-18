import { Head, Link } from '@inertiajs/react';
import {
    BackIcon,
    backLinkClass,
    ProjectStory,
} from '@/components/public/project-story';
import blogs from '@/routes/blogs';
import type { ProjectCard, ProjectDetails } from '@/types/public';

export default function BlogShow({
    post,
    more,
}: {
    post: ProjectDetails;
    more: ProjectCard[];
}) {
    return (
        <>
            <Head title={post.title}>
                <meta name="description" content={post.excerpt.slice(0, 160)} />
                <meta property="og:image" content={post.cover} />
            </Head>
            <article className="px-4 py-6 sm:px-8 lg:py-8">
                <ProjectStory
                    project={post}
                    title={post.title}
                    storyHeading="The story"
                    category={{ label: 'Category', value: post.category ?? '' }}
                    back={
                        <Link href={blogs.index()} className={backLinkClass}>
                            <BackIcon />
                            Blogs
                        </Link>
                    }
                />
            </article>
            {more.length > 0 && (
                <section
                    aria-labelledby="more-posts"
                    className="mt-[clamp(2rem,4vw,3rem)] border-t border-border px-4 pt-[clamp(2.5rem,5vw,4rem)] pb-[clamp(5rem,9vw,8rem)] sm:px-8"
                >
                    <h2
                        id="more-posts"
                        className="pb-[clamp(1.75rem,3vw,2.75rem)] font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light tracking-[0.02em] uppercase"
                    >
                        More posts
                    </h2>
                    <ul className="grid grid-cols-1 gap-x-[clamp(1.5rem,2.5vw,2.5rem)] gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                        {more.map((item) => (
                            <li key={item.slug}>
                                <Link
                                    href={item.post_url}
                                    className="group flex h-full flex-col gap-5"
                                >
                                    <div className="aspect-3/2 overflow-hidden rounded-md bg-[#d8d4cd]">
                                        <img
                                            alt=""
                                            loading="lazy"
                                            className="size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.02] motion-reduce:transition-none"
                                            src={item.cover}
                                        />
                                    </div>
                                    <div className="flex flex-1 flex-col gap-3">
                                        <p className="text-[0.875rem] tracking-[0.04em] text-muted-foreground uppercase">
                                            {[item.category, item.year]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        <h3 className="font-display text-[clamp(1.25rem,1.5vw,1.4375rem)] leading-snug font-light text-pretty underline-offset-4 group-hover:underline">
                                            {item.title}
                                        </h3>
                                        <p className="line-clamp-3 text-[1.0625rem] leading-relaxed text-pretty text-muted-foreground">
                                            {item.excerpt}
                                        </p>
                                        <span className="mt-auto self-start border-b border-current pb-1 text-base font-medium">
                                            Read more
                                        </span>
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
