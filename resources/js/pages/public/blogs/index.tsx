import { Head, Link } from '@inertiajs/react';
import type { ProjectCard } from '@/types/public';

export default function BlogsIndex({ posts }: { posts: ProjectCard[] }) {
    return (
        <>
            <Head title="Blogs" />
            <section
                aria-labelledby="news-title"
                className="flex flex-col gap-4 px-4 pt-[clamp(3.5rem,7vw,6rem)] pb-[clamp(2.5rem,5vw,4rem)] sm:px-8"
            >
                <h1
                    id="news-title"
                    className="font-display text-[clamp(2.25rem,4vw,3.5rem)] leading-none font-light tracking-[0.02em] uppercase"
                >
                    Blogs
                </h1>
                <p className="max-w-150 text-[clamp(1.0625rem,1.3vw,1.1875rem)] leading-relaxed text-muted-foreground">
                    Homes and spaces we have recently finished across the
                    Philippines.
                </p>
            </section>
            <section
                aria-label="Recently finished"
                className="border-t border-border px-4 pt-[clamp(2.5rem,5vw,4rem)] pb-[clamp(5rem,9vw,8rem)] sm:px-8"
            >
                {posts.length === 0 ? (
                    <p className="text-lg text-muted-foreground">
                        Our first posts are on their way.
                    </p>
                ) : (
                    <ul className="grid grid-cols-1 gap-x-[clamp(1.5rem,3vw,3rem)] gap-y-[clamp(3rem,6vw,5rem)] sm:grid-cols-2">
                        {posts.map((post) => (
                            <li key={post.slug}>
                                <Link
                                    href={post.post_url}
                                    className="group flex flex-col gap-5"
                                >
                                    <div className="aspect-3/2 overflow-hidden rounded-md bg-[#d8d4cd]">
                                        <img
                                            src={post.cover}
                                            alt=""
                                            loading="lazy"
                                            className="size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.02] motion-reduce:transition-none"
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <p className="text-[0.875rem] tracking-[0.04em] text-muted-foreground uppercase">
                                            {post.year} · {post.location}
                                        </p>
                                        <h2 className="font-display text-[clamp(1.25rem,1.7vw,1.5rem)] leading-snug font-light text-pretty underline-offset-4 group-hover:underline">
                                            {post.name}
                                        </h2>
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}
