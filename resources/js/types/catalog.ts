import type { Option, Paging } from '@/types/marketing';

export type { Option, Paging };

/** A picture already saved, which a gallery can keep. */
export type SavedImage = { id: number; url: string };

/** One field of a simple list's drawer, as the server describes it. */
export type ListField = {
    name: string;
    label: string;
    type:
        | 'text'
        | 'textarea'
        | 'number'
        | 'select'
        | 'multiselect'
        | 'switch'
        | 'slug'
        | 'image'
        | 'suggestions';
    group: string;
    required?: boolean;
    hint?: string;
    max?: number;
    step?: string;
    options?: Option[];
    /** Shown only while another field has one of these values. */
    showWhen?: { field: string; in: string[] };
    /** Never changed in the drawer. */
    locked?: boolean;
    default?: string;
};

export type Suggestion = { value: string; note: string };

export type ListValue = string | boolean | string[] | Suggestion[];

export type ListRow = {
    id: number;
    name: string;
    image: string | null;
    cells: string[];
    /** Null for a list without a switch. */
    active: boolean | null;
    values: Record<string, ListValue>;
    /** The fields this item cannot change. */
    fixed: string[];
};

export type CatalogListInfo = {
    key: string;
    section: 'products' | 'services';
    title: string;
    singular: string;
    subtitle: string;
    columns: string[];
    fields: ListField[];
    has_switch: boolean;
    /** Archiving removes an unused item, as it holds nothing else. */
    removes: boolean;
};

export type BrandValues = {
    name: string;
    tagline: string;
    website_url: string;
    description: string;
    facts: { label: string; value: string }[];
    makes: string[];
    socials: { platform: string; url: string }[];
    is_active: boolean;
    sort_order: string;
};

export type BrandCard = {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    logo: string;
    cover: string | null;
    active: boolean;
    products: string;
    values: BrandValues;
};

export type VariantRow = {
    id: number | null;
    size_id: string;
    thickness_id: string;
    /** Prices or stock point at it, so it stays even when taken off. */
    used: boolean;
};

export type ProductValues = {
    kind: string;
    name: string;
    brand_id: string;
    description: string;
    stone_type_id: string;
    origin: string;
    size_note: string;
    variants: VariantRow[];
    furniture_type_id: string;
    table_shape_option_id: string;
    table_base_design_option_id: string;
    is_active: boolean;
};

export type ProductRow = {
    id: number;
    name: string;
    slug: string;
    kind: 'stone' | 'furniture';
    brand: string | null;
    type: string | null;
    details: string;
    active: boolean;
    needs_check: boolean;
    thumbnail: string | null;
    gallery: SavedImage[];
    values: ProductValues;
};

export type ProductChoices = {
    brands: Option[];
    sizes: Option[];
    thicknesses: Option[];
    stone_types: Option[];
    furniture_types: Option[];
    shapes: Option[];
    base_designs: Option[];
};

export type ServiceValues = {
    name: string;
    service_type_id: string;
    description: string;
    features: string[];
    requires_stones: boolean;
    stone_types: string[];
    fulfillment: string;
    delivery_note: string;
    schedule_note: string;
    lead_days: string;
    asks_property_type: boolean;
    offers_backlit: boolean;
    is_application: boolean;
    has_applications: boolean;
    questions: { id: string; required: boolean }[];
    is_active: boolean;
    sort_order: string;
};

export type ServiceRow = {
    id: number;
    name: string;
    type: string;
    image: string | null;
    details: string;
    active: boolean;
    /** Visible, and its type is visible and it has a stone type when it needs one. */
    offered: boolean;
    values: ServiceValues;
};

export type QuestionOption = Option & { scope: string; answer: string };

export type ServiceChoices = {
    fulfillments: Option[];
    service_types: Option[];
    stone_types: Option[];
    questions: QuestionOption[];
};

export type ProjectValues = {
    name: string;
    location: string;
    completed_year: string;
    overview: string;
    products: string[];
    categories: string[];
    is_published: boolean;
};

export type ProjectCard = {
    id: number;
    name: string;
    slug: string;
    cover: string;
    gallery: SavedImage[];
    place: string;
    categories: string;
    published: boolean;
    values: ProjectValues;
};
