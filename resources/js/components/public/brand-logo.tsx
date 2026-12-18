import type { CSSProperties } from 'react';
import { cn } from '@/lib/utils';

/**
 * Each brand's logo has its own proportions, so the design gives each one
 * its own height. Multiply by the `--logo` CSS variable to scale them all.
 */
const logoHeights: Record<string, number> = {
    'regray-stone': 26,
    cucine: 84,
    ascale: 30,
    faer: 18,
    'res-italia': 56,
};

/** A brand's white logo, sized as the design sizes it. */
export function BrandLogo({
    slug,
    name,
    src,
    className,
}: {
    slug: string;
    name: string;
    src: string;
    className?: string;
}) {
    return (
        <img
            alt={name}
            src={src}
            className={cn('max-w-full object-contain', className)}
            style={
                {
                    height: `calc(${logoHeights[slug] ?? 40}px * var(--logo, 1))`,
                } as CSSProperties
            }
        />
    );
}
