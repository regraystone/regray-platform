import { Link } from '@inertiajs/react';
import { SaveButton } from '@/components/public/save-button';
import type { ProductCard as Product } from '@/types/public';

/** A stone or a piece of furniture: its photo, name and type, with a save heart. */
export function ProductCard({
    product,
    saveable = true,
}: {
    product: Product;
    saveable?: boolean;
}) {
    return (
        <article className="group flex flex-col">
            <div className="relative aspect-square w-full overflow-hidden bg-muted">
                <Link
                    href={product.url}
                    tabIndex={-1}
                    aria-hidden
                    className="block size-full"
                >
                    {product.image && (
                        <img
                            alt=""
                            loading="lazy"
                            className="absolute inset-0 size-full object-cover transition-transform duration-300 group-hover:scale-105"
                            src={product.image}
                        />
                    )}
                </Link>
                {saveable && (
                    <div className="absolute top-3 right-3 z-10 hidden items-center gap-1 rounded-md bg-black/60 p-1 text-white opacity-0 backdrop-blur-sm transition-opacity duration-200 group-focus-within:opacity-100 group-hover:opacity-100 lg:flex [&:not(:has(a))]:hidden">
                        <SaveButton
                            name={product.name}
                            iconClassName="text-white"
                        />
                    </div>
                )}
            </div>
            <div className="flex items-start justify-between gap-2 pt-3">
                <Link href={product.url} className="min-w-0 flex-1">
                    <span
                        className="line-clamp-2 text-base leading-snug font-medium break-words text-foreground uppercase"
                        title={product.name}
                    >
                        {product.name}
                    </span>
                    {product.category && (
                        <span className="mt-0.5 block text-sm break-words text-secondary-foreground">
                            {product.category}
                        </span>
                    )}
                </Link>
                {saveable && (
                    <div className="-mt-2 flex shrink-0 items-center lg:hidden">
                        <SaveButton
                            name={product.name}
                            iconClassName="text-secondary-foreground"
                        />
                    </div>
                )}
            </div>
        </article>
    );
}
