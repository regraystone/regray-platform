import { brands, list, services } from '@/routes/admin/catalog';

const groups = {
    brands: { title: 'Catalog', href: brands().url },
    products: { title: 'Specifications', href: list('stone-types').url },
    services: { title: 'Inquiry form', href: services().url },
};

/** The breadcrumbs of a page, under its group of the menu. */
export const catalogCrumbs = (
    title: string,
    href: string,
    section: keyof typeof groups = 'brands',
) => [groups[section], { title, href }];
