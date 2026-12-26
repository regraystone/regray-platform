import type { Option, StatusBadge } from '@/types/marketing';
import type { JobOrderFile } from '@/types/operations';

/** An order in the Material release list. */
export type ReleaseRow = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    target_date: string | null;
    job_order: string | null;
    state: StatusBadge;
    url: string;
    action: string;
};

export type PreorderBrief = {
    id: number;
    expected: string | null;
    expected_value: string | null;
    late: boolean;
    ordered: boolean;
};

/** Stock that could go to a line: a slab, or a row of other stone. */
export type StockOption = {
    id: number;
    label: string;
    size: string | null;
    finish: string | null;
    location: string | null;
    /** Already held for this order. */
    held: boolean;
    available: number;
};

export type ReleasedStock = {
    stock_item_id: number;
    label: string;
    amount: string | null;
    location: string | null;
    by: string | null;
    when: string | null;
    max: number;
};

export type ReleaseLine = {
    item_id: number;
    name: string;
    details: string;
    kind: 'slab' | 'quantity' | 'furniture';
    need: string;
    unit: string;
    left: number;
    state: StatusBadge;
    released: ReleasedStock[];
    options: StockOption[];
    preorders: PreorderBrief[];
};

export type ReleaseSupply = {
    id: number;
    name: string;
    need: string;
    released: string;
    left: number;
    /** Out, but no longer on the materials list. */
    extra: number;
    out: number;
    in_stock: number;
    added_by: string;
    added: string;
};

export type ReleaseOrder = {
    reference: string;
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

export type StockMovementRow = {
    id: number;
    type: string;
    stock: string;
    quantity: string;
    reason: string | null;
    reference: string | null;
    by: string | null;
    when: string;
};

export type StockRow = {
    id: number;
    code: string | null;
    name: string;
    product_id: number;
    type: string | null;
    size: string | null;
    finish: string | null;
    location: string | null;
    unit: string | null;
    photo: string | null;
    is_slab: boolean;
    state: StatusBadge;
    available: number;
    reserved: number;
    released: number;
    damaged: number;
    low_level: number | null;
    held_for: string | null;
    movements: StockMovementRow[];
};

export type SlabChoice = Option & {
    variants: (Option & { width: string; length: string; thickness: string })[];
};

export type StockChoices = {
    slab: SlabChoice[];
    other: Option[];
    supply: Option[];
    finishes: Option[];
    units: Option[];
    locations: string[];
};

export type PreorderRow = PreorderBrief & {
    name: string;
    product: string;
    details: string;
    kind: 'slab' | 'quantity' | 'furniture';
    reference: string;
    project: string;
    client: string;
    arrived: string | null;
    ordered_on: string | null;
    width: string;
    length: string;
    thickness: string;
    url: string;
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
        location: string | null;
    }[];
    supplies: {
        id: number;
        name: string;
        project: string | null;
        max: number;
    }[];
};
