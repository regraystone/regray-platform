/** A brand page opened on one category of its collection. */
export function categoryUrl(brandUrl: string, category: string): string {
    return `${brandUrl}?${new URLSearchParams({ category })}#collection`;
}
