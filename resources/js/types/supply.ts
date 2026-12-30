import type { Option, StatusBadge } from '@/types/marketing';
import type { JobOrderFile } from '@/types/operations';

export type PreorderBrief = {
    id: number;
    expected: string | null;
    expected_value: string | null;
    late: boolean;
    /** "2 slabs". */
    quantity: string;
    /** How many slabs have not arrived. Always 1 for stone counted by its unit. */
    count: number;
    /** The size the client asked for, which the arrival form starts with. */
    width: string;
    length: string;
    thickness: string;
};

/** Stock that could go to a line: a stone, a returned piece, or a row of other stone. */
export type StockOption = {
    id: number;
    label: string;
    size: string | null;
    finish: string | null;
    /** Already held for this order. */
    held: boolean;
    available: number;
};

export type ReleasedStock = {
    stock_item_id: number;
    label: string;
    amount: string | null;
    by: string | null;
    when: string | null;
    max: number;
};

export type ReleaseLine = {
    item_id: number;
    name: string;
    details: string;
    photo: string | null;
    kind: 'slab' | 'quantity' | 'furniture';
    /** A returned piece of furniture. There is only one, so nothing replaces it. */
    returned: boolean;
    need: string;
    unit: string;
    left: number;
    /** Released, but the order needs less now. It can come back. */
    extra: number;
    /** In stock for no order, so it can replace one that breaks. */
    spare: number;
    /** Released, held or on preorder beyond what the order needs. Below 0 when some is missing. */
    surplus: number;
    state: StatusBadge;
    released: ReleasedStock[];
    options: StockOption[];
    preorders: PreorderBrief[];
};

export type ReleaseSupply = {
    id: number;
    product_id: number;
    name: string;
    need: string;
    released: string;
    left: number;
    /** Out, but no longer on the materials list. */
    extra: number;
    out: number;
    /** For every project together. */
    in_stock: number;
    /** What is missing once the other supplies the stock covers went out. */
    short: number;
    state: StatusBadge;
    /** "Released by Mario Pascual, Dec 13, 2:00 PM". */
    released_by: string | null;
    added_by: string;
    added: string;
};

export type ReleaseOrder = {
    reference: string;
    /** What it waits for: Release, Preorder, Supplies, Take back, Returns or Released, or why it stopped: On hold, For refund or Cancelled. */
    kind: StatusBadge;
    /** "INQ-1046, materials to release". */
    heading: string;
    /** "61 days to target". */
    days: string | null;
    /** The box with the main button. */
    box: {
        title: string;
        figure: string;
        note: string;
        rows: [string, string][];
        facts: [string, string][];
    };
    /** Something in stock can go out now. */
    can_release: boolean;
    /** A preorder's arrival or date can be recorded. */
    can_arrive: boolean;
    /** Released stone can be marked damaged. */
    can_correct: boolean;
    /** Tools and leftovers can come back, also after the work is done. */
    can_take_back: boolean;
    title: string;
    client: string;
    status: StatusBadge;
    target_date: string | null;
    job_order: { number: string; file: JobOrderFile | null } | null;
    blocker: string | null;
    outstanding: string[];
    can_confirm: boolean;
    progress: { done: number; total: number };
    projects: {
        id: number;
        name: string;
        service: string;
        lines: ReleaseLine[];
        supplies: ReleaseSupply[];
    }[];
};

export type StockPhoto = { id: number; url: string };

/** One thing that happened: "Released, 2", "For Kitchen island, INQ-1048." */
export type StockHistory = {
    id: string;
    title: string;
    text: string | null;
    by: string | null;
    when: string;
    /** The same moment, to sort by. */
    at: number;
};

/** One stone or piece of furniture. A material, and stone counted before each had its own number, is one piece with an amount. */
export type StockPiece = {
    id: number;
    label: string;
    code: string | null;
    state: StatusBadge;
    /** The main one first. */
    photos: StockPhoto[];
    size: string | null;
    finish: string | null;
    finished: boolean;
    /** What the Edit details window starts with. */
    finish_id: string;
    width: string;
    length: string;
    thickness: string;
    unit: string | null;
    available: number;
    reserved: number;
    /** Available and held: what should be on the shelf. */
    on_hand: number;
    released: number;
    damaged: number;
    low_level: number | null;
    held_for: string | null;
    /** One that is released, or damaged, cannot be counted. */
    can_count: boolean;
    /** Some of it is in the inventory. */
    can_damage: boolean;
    can_edit: boolean;
    history: StockHistory[];
};

/** What a new stone needs. */
export type StoneDetails = {
    name: string;
    stone_type_id: string;
    brand_id: string;
    origin: string;
};

export type FurnitureEdit = {
    name: string;
    furniture_type_id: string;
    /** Its name, as the type may be off the list by now. */
    furniture_type: string;
    inquiry_id: string;
    condition: string;
    condition_note: string;
    width: string;
    length: string;
    height: string;
    description: string;
};

/** A row of the inventory. Stones of the same size and finish share one. */
export type InventoryRow = {
    key: string;
    kind_label: string;
    product_id: number;
    name: string;
    /** "ARA-0001 to ARA-0003". */
    code: string | null;
    photo: string | null;
    details: string;
    in_stock: string;
    states: StatusBadge[];
    on_website: boolean;
    facts: [string, string][];
    description: string | null;
    pieces: StockPiece[];
    history: StockHistory[];
    /** What its stone type can be finished as. */
    finishes: Option[];
} & (
    | { kind: 'stone' | 'material'; edit: null }
    | { kind: 'furniture'; edit: FurnitureEdit | null }
);

export type StoneChoice = Option & {
    type: string;
    next_label: string;
    next_code: string;
    finishes: Option[];
};

/** The sizes and thicknesses on the Administrator's lists, as "3.2x1.6" in metres and "20" in millimetres. */
export type SlabChoices = { sizes: Option[]; thicknesses: Option[] };

export type InventoryChoices = SlabChoices & {
    stones: StoneChoice[];
    stone_types: (Option & { finishes: Option[] })[];
    brands: Option[];
    furniture_types: Option[];
    returned_from: Option[];
    materials: Option[];
};

export type ReturnOrder = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    waiting: boolean;
    refund_paid: boolean;
    reason: string | null;
    stone: {
        key: string;
        inquiry_item_id: number;
        stock_item_id: number;
        name: string;
        project: string | null;
        released: string | null;
        is_slab: boolean;
        max: number;
        unit: string | null;
    }[];
    supplies: {
        id: number;
        name: string;
        project: string | null;
        max: number;
    }[];
};
