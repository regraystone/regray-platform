/**
 * "REGRAY Design Group", the website's wordmark. Its size follows the font
 * size of where it sits.
 */
export function Wordmark() {
    return (
        <span
            aria-hidden={true}
            className="flex items-baseline gap-[0.55em] font-display leading-none whitespace-nowrap"
        >
            <span className="mr-[-0.12em] text-[1.36em] font-medium tracking-[0.12em]">
                REGRAY
            </span>{' '}
            <span className="text-[1.36em] font-light tracking-[0.005em]">
                Design Group
            </span>
        </span>
    );
}
