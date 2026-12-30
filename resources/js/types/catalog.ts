import type { Option, Paging } from '@/types/marketing';
import type { InventoryRow, StockHistory } from '@/types/supply';

export type { Option, Paging };

/** A photo already saved, by the id of its file. */
export type SavedImage = { id: number; url: string };

export type OfferedOption = Option & { off?: boolean };

/** One field of a simple list's window, as the server describes it. */
export type ListField = {
    name: string;
    label: string;
    type:
        | 'text'
        | 'textarea'
        | 'number'
        | 'select'
        | 'multiselect'
        | 'check'
        | 'image'
        | 'suggestions';
    /** How much of the window it takes. Left out, all of it. */
    width?: 'half' | 'third';
    required?: boolean;
    hint?: string;
    max?: number;
    step?: string;
    /** An `off` one is only shown where it is picked already. */
    options?: OfferedOption[];
    /** Its tick boxes stand in two columns. */
    split?: boolean;
    /** Another list of the catalog it is picked from. */
    link?: { label: string; list: string };
    /** Shown only while another field has one of these values. */
    showWhen?: { field: string; in: string[] };
    /** Never changed in the window. */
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
    /** The date it was archived, or null. */
    archived: string | null;
    archived_by: string | null;
    /** The line under its name in its view, and what the view says. */
    about: string;
    facts: [string, string][];
    /** Why it cannot be archived, or null. */
    busy: string | null;
    archive_text: string;
    off_text: string;
    off_button: string;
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
    /** Whether an item can be switched off. One that is off can always be switched on. */
    can_switch_off: boolean;
    is_wide: boolean;
    has_image: boolean;
    words: Record<
        | 'all'
        | 'on'
        | 'off'
        | 'switch_on'
        | 'switch_off'
        | 'ask_off'
        | 'archive',
        string
    >;
    statuses: Option[];
    sorts: Option[];
    filters: { key: string; label: string; all: string; options: Option[] }[];
    restore_text: string;
};

export type BrandValues = {
    name: string;
    tagline: string;
    website_url: string;
    description: string;
    facts: { label: string; value: string }[];
    makes: string[];
    socials: { platform: string; url: string }[];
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
    /** The date it was archived, or null. */
    archived: string | null;
    archived_by: string | null;
    /** What uses it, so it cannot be archived, or null. */
    busy: string | null;
    products: string;
    products_count: number;
    values: BrandValues;
};

export type VariantRow = {
    id: number | null;
    size_id: string;
    thickness_id: string;
    price: string;
    unit: string;
};

export type ProductValues = {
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
    /** Of a piece of furniture. A stone has a price on each size row. */
    price: string;
    unit: string;
};

/** What every row of the admin's inventory has. */
type StockedItem = {
    id: number;
    name: string;
    kind_label: string;
    /** Its type, such as Marble. */
    detail: string | null;
    origin: string | null;
    brand: string | null;
    thumbnail: string | null;
    /** The cover first. */
    photos: SavedImage[];
    /** Ready to show, or null without one. */
    price: string | null;
    /** Each size with its price, and since when. */
    prices: [string, string][];
    price_history: StockHistory[];
    active: boolean;
    /** "3 slabs", or "None". */
    stock_label: string;
    /** What uses it, so it cannot be archived, or null. */
    busy: string | null;
    /** The day it was archived, or null. */
    archived: string | null;
    archived_by: string | null;
    /** Its pieces as Supply sees them, or null with no stock or for someone who does not manage it. */
    stock: InventoryRow | null;
};

export type ProductRow = StockedItem & {
    kind: 'stone' | 'furniture';
    values: ProductValues;
};

export type MaterialRow = StockedItem & { kind: 'supply'; values: null };

export type ProductChoices = {
    brands: OfferedOption[];
    sizes: OfferedOption[];
    thicknesses: OfferedOption[];
    stone_types: OfferedOption[];
    furniture_types: OfferedOption[];
    shapes: OfferedOption[];
    base_designs: OfferedOption[];
    units: Option[];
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
    price: string;
    unit: string;
    sort_order: string;
};

export type ServiceRow = {
    id: number;
    name: string;
    type: string;
    image: string | null;
    /** "4 questions". */
    asks: string;
    /** What uses it, so it cannot be archived, or null. */
    busy: string | null;
    /** Ready to show, or null without one. */
    price: string | null;
    active: boolean;
    /** The day it was archived, or null. */
    archived: string | null;
    archived_by: string | null;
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
};

export type ProjectCard = {
    id: number;
    name: string;
    slug: string;
    cover: string;
    /** The cover first. */
    photos: SavedImage[];
    categories: string;
    products: string;
    published: boolean;
    /** The date it was archived, or null. */
    archived: string | null;
    archived_by: string | null;
    values: ProjectValues;
};
