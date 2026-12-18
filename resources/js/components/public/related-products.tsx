import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { ProductCard } from '@/types/public';

/** "More marble": four more of the same type, and a link to all of them. */
export function RelatedProducts({
    id,
    title,
    allUrl,
    products,
    aspect = 'aspect-4/5',
}: {
    id: string;
    title: string;
    allUrl: string | null;
    products: ProductCard[];
    aspect?: string;
}) {
    if (products.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby={id}
            className="border-t border-border pt-10 pb-[clamp(3rem,6vw,5rem)]"
        >
            <div className="mb-7 flex items-baseline justify-between gap-4">
                <h2
                    id={id}
                    className="text-[clamp(1.375rem,1.8vw,1.75rem)] font-light tracking-[0.02em] uppercase"
                >
                    {title}
                </h2>
                {allUrl && (
                    <Link
                        href={allUrl}
                        className="border-b border-current pb-1 text-[0.8125rem] tracking-[0.04em] whitespace-nowrap uppercase transition-opacity hover:opacity-70"
                    >
                        View all
                    </Link>
                )}
            </div>
            <ul className="grid grid-cols-2 gap-x-3.5 gap-y-8 md:gap-x-5 lg:grid-cols-4">
                {products.map((product) => (
                    <li key={product.slug}>
                        <Link
                            href={product.url}
                            className="group flex flex-col gap-3"
                        >
                            <div
                                className={cn(
                                    'overflow-hidden bg-muted',
                                    aspect,
                                )}
                            >
                                {product.image && (
                                    <img
                                        alt=""
                                        loading="lazy"
                                        className="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none"
                                        src={product.image}
                                    />
                                )}
                            </div>
                            <span className="flex items-baseline justify-between gap-3">
                                <span className="font-display text-[0.9375rem] tracking-[0.04em] uppercase">
                                    {product.name}
                                </span>
                                <span className="truncate text-xs text-secondary-foreground">
                                    {product.category}
                                </span>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
