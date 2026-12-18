/** A brand, as the public website lists it. */
export type BrandCard = {
    slug: string;
    name: string;
    tagline: string | null;
    description: string | null;
    url: string;
    logo: string;
    cover: string | null;
};

/** A stone or a piece of furniture, as a card. */
export type ProductCard = {
    slug: string;
    name: string;
    kind: 'stone' | 'furniture';
    category: string | null;
    url: string;
    image: string | null;
};

/** A finished project, as a card. `url` opens its project page, `post_url` its blog post. */
export type ProjectCard = {
    slug: string;
    name: string;
    title: string;
    excerpt: string;
    location: string;
    year: number;
    category: string | null;
    cover: string;
    url: string;
    post_url: string;
};

/** Everything a project page and a blog post show. */
export type ProjectDetails = ProjectCard & {
    categories: string[];
    images: string[];
    stones: ProductCard[];
};
