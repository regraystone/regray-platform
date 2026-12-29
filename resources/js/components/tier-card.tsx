import { cn } from '@/lib/utils';

/** Each tier's metal, and the ink that reads on it. */
const finishes: Record<string, { background: string; ink: string }> = {
    Silver: {
        background:
            'linear-gradient(135deg, rgb(241, 240, 238) 0%, rgb(217, 215, 211) 45%, rgb(236, 234, 230) 60%, rgb(201, 198, 193) 100%)',
        ink: 'text-neutral-950',
    },
    Gold: {
        background:
            'linear-gradient(135deg, rgb(239, 226, 200) 0%, rgb(214, 185, 138) 45%, rgb(234, 215, 178) 62%, rgb(191, 154, 98) 100%)',
        ink: 'text-neutral-950',
    },
    Platinum: {
        background:
            'linear-gradient(135deg, rgb(227, 228, 230) 0%, rgb(169, 171, 176) 42%, rgb(210, 211, 214) 60%, rgb(141, 143, 149) 100%)',
        ink: 'text-neutral-950',
    },
    Black: {
        background:
            'linear-gradient(135deg, rgb(58, 56, 53) 0%, rgb(18, 17, 16) 45%, rgb(43, 41, 38) 62%, rgb(5, 5, 5) 100%)',
        ink: 'text-white',
    },
};

/**
 * A loyalty tier as its shiny membership card, wherever a tier shows. Small
 * sits in a table row or beside a line; large fills its column and can show
 * what the tier earns back. A tier with no metal of its own looks like Silver.
 */
export default function TierCard({
    tier,
    rate,
    size = 'small',
    className,
}: {
    tier: string;
    rate?: string;
    size?: 'small' | 'large';
    className?: string;
}) {
    const { background, ink } = finishes[tier] ?? finishes.Silver;

    if (size === 'small') {
        return (
            <span
                className={cn(
                    'inline-flex h-13 w-21 shrink-0 items-end rounded-md px-2 py-1.5 text-left text-[0.625rem] leading-none font-bold tracking-[0.04em] uppercase shadow-inner',
                    ink,
                    className,
                )}
                style={{ background }}
            >
                <span className="truncate">{tier}</span>
            </span>
        );
    }

    return (
        <span
            className={cn(
                'flex aspect-[1.586] w-full max-w-75 flex-col justify-between rounded-xl p-4 text-left shadow-inner',
                ink,
                className,
            )}
            style={{ background }}
        >
            <span className="text-[0.625rem] font-bold tracking-[0.14em] uppercase">
                Regray Rewards
            </span>
            <span className="flex items-baseline justify-between gap-2 font-display text-xl leading-tight">
                <span className="min-w-0 truncate">{tier}</span>
                {rate && <span>{rate}</span>}
            </span>
        </span>
    );
}
