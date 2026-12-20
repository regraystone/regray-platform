/**
 * What a quotation adds up to, in centavos, while Sales types. The server adds
 * it up the same way when it is saved: see app/Support/QuotationTotals.php.
 */

export type TotalsInput = {
    items: { quantity: string; unit_price: string }[];
    discount: string;
    fees: string[];
    vatRate: number;
    /** A finished file says its own total. */
    uploadedTotal: string | null;
    initial: { type: 'percent' | 'amount'; value: string };
};

export type Totals = {
    subtotal: number;
    discount: number;
    fees: number;
    vat: number;
    total: number;
    initial: number;
    balance: number;
};

const number = (value: string): number => Number(value) || 0;

export const centavos = (value: string): number =>
    Math.round(number(value) * 100);

export const amountOf = (item: {
    quantity: string;
    unit_price: string;
}): number => Math.round(number(item.quantity) * centavos(item.unit_price));

export function quotationTotals(input: TotalsInput): Totals {
    const isUpload = input.uploadedTotal !== null;
    const subtotal = isUpload
        ? 0
        : input.items.reduce((sum, item) => sum + amountOf(item), 0);
    const discount = Math.round((subtotal * number(input.discount)) / 100);
    const fees = isUpload
        ? 0
        : input.fees.reduce((sum, fee) => sum + centavos(fee), 0);
    const vat = Math.round(
        ((subtotal - discount + fees) * input.vatRate) / 100,
    );
    const total =
        input.uploadedTotal === null
            ? subtotal - discount + fees + vat
            : centavos(input.uploadedTotal);
    const initial = Math.min(
        total,
        input.initial.type === 'percent'
            ? Math.round((total * number(input.initial.value)) / 100)
            : centavos(input.initial.value),
    );

    return {
        subtotal,
        discount,
        fees,
        vat,
        total,
        initial,
        balance: total - initial,
    };
}

/** 65676240 centavos as "₱656,762.40". */
export const pesos = (amount: number): string =>
    `${amount < 0 ? '−' : ''}₱${(Math.abs(amount) / 100).toLocaleString(
        'en-US',
        {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        },
    )}`;
