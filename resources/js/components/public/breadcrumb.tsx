import { Link } from '@inertiajs/react';

/** "Regray Stone / Marble / Cipollino Ondulato II", above a product. */
export function ProductBreadcrumb({
    trail,
    current,
}: {
    trail: { label: string; url: string }[];
    current: string;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 pb-5 text-[0.8125rem]">
            <nav aria-label="Breadcrumb">
                <ol className="flex flex-wrap items-center gap-2 text-secondary-foreground">
                    {trail.map((crumb) => (
                        <li
                            key={crumb.label}
                            className="flex items-center gap-2"
                        >
                            <Link
                                href={crumb.url}
                                className="transition-colors hover:text-foreground"
                            >
                                {crumb.label}
                            </Link>
                            <span aria-hidden>/</span>
                        </li>
                    ))}
                    <li aria-current="page" className="text-foreground">
                        {current}
                    </li>
                </ol>
            </nav>
        </div>
    );
}
