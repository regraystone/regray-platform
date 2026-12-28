import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    AmountField,
    Choice,
    FormDialog,
    Next,
    Question,
    ReasonField,
    Subject,
} from '@/components/staff/supply-window';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { count, damaged } from '@/routes/supply/inventory';
import { archive } from '@/routes/supply/inventory/furniture';
import { update as updateSupply } from '@/routes/supply/supplies';
import type { InventoryRow, StockPiece } from '@/types/supply';

export type StockActionName = 'count' | 'damaged' | 'level' | 'archive';

/** A count, damage, a low-stock level or archiving, for one piece. */
export function StockAction({
    row,
    piece,
    action,
    onOpenChange,
}: {
    row: InventoryRow;
    piece: StockPiece;
    action: StockActionName;
    onOpenChange: (open: boolean) => void;
}) {
    // One stone or piece of furniture, not an amount.
    const isOne = row.kind !== 'material' && piece.unit === null;
    const form = useForm({
        counted: String(piece.on_hand),
        quantity: isOne ? '1' : '',
        reason: '',
        low_stock_level:
            piece.low_level === null ? '' : String(piece.low_level),
    });
    const amount = (value: number) =>
        piece.unit ? `${value} ${piece.unit}` : `${value}`;
    const done = {
        preserveScroll: true,
        onSuccess: unlessBlocked(() => onOpenChange(false)),
    };
    const reason = (label: string, placeholder: string) => (
        <ReasonField
            label={label}
            placeholder={placeholder}
            value={form.data.reason}
            onChange={(value) => form.setData('reason', value)}
            error={form.errors.reason}
        />
    );
    const subject = (facts: [string, ReactNode][]) => (
        <Subject
            photo={
                row.kind === 'material'
                    ? undefined
                    : (piece.photos[0]?.url ?? row.photo)
            }
            name={row.kind === 'stone' ? piece.label : row.name}
            text={
                row.kind === 'material'
                    ? null
                    : [piece.code, piece.size, piece.finish]
                          .filter(Boolean)
                          .join(', ')
            }
            facts={facts}
        />
    );
    const levels: [string, ReactNode][] = [
        ['Available', amount(piece.available)],
        ['Held for orders', amount(piece.reserved)],
    ];

    if (action === 'archive') {
        return (
            <FormDialog
                onOpenChange={onOpenChange}
                title={`Archive ${row.name}?`}
                description={`${piece.code ?? row.name} leaves the inventory and can no longer be sold.`}
                confirm="Archive"
                danger
                processing={form.processing}
                onSubmit={() => form.submit(archive(piece.id), done)}
            >
                <Next>Its history is kept.</Next>
            </FormDialog>
        );
    }

    if (action === 'level') {
        return (
            <FormDialog
                onOpenChange={onOpenChange}
                title="Low-stock level"
                description="When to warn you that it is running out."
                confirm="Save level"
                processing={form.processing}
                onSubmit={() => {
                    form.transform((data) => ({
                        low_stock_level: data.low_stock_level,
                    }));
                    form.submit(updateSupply(row.product_id), done);
                }}
            >
                {subject(levels)}
                <AmountField
                    id="stock-level"
                    label="Warn at"
                    hint="Leave it empty for no warning."
                    required={false}
                    value={form.data.low_stock_level}
                    onChange={(value) => form.setData('low_stock_level', value)}
                    error={form.errors.low_stock_level}
                />
                <Next>
                    Supply Operations is notified when what is available drops
                    to this level.
                </Next>
            </FormDialog>
        );
    }

    if (action === 'damaged') {
        return (
            <FormDialog
                onOpenChange={onOpenChange}
                title="Mark damaged"
                description="It broke in the warehouse."
                confirm="Mark damaged"
                danger
                processing={form.processing}
                onSubmit={() => {
                    form.transform((data) => ({
                        quantity: data.quantity,
                        reason: data.reason,
                    }));
                    form.submit(damaged(piece.id), done);
                }}
            >
                {subject(isOne ? [] : levels)}
                {!isOne && (
                    <AmountField
                        id="stock-quantity"
                        label="How much broke"
                        unit={piece.unit}
                        value={form.data.quantity}
                        onChange={(value) => form.setData('quantity', value)}
                        error={form.errors.quantity}
                    />
                )}
                {reason('What happened', 'It fell while it was moved.')}
                <Next>
                    It stays in the records but is not for sale.
                    {piece.reserved > 0 &&
                        ' It is held for an order, so another one is held when there is one. With none, Sales is told.'}
                </Next>
            </FormDialog>
        );
    }

    const difference =
        Math.round((Number(form.data.counted) - piece.on_hand) * 100) / 100;
    const isCounted =
        form.data.counted.trim() !== '' && Number.isFinite(difference);

    return (
        <FormDialog
            onOpenChange={onOpenChange}
            title="Record a count"
            description={
                isOne
                    ? row.kind === 'stone'
                        ? 'Is the slab in the warehouse?'
                        : 'Is it in the warehouse?'
                    : 'Count all of it, with what is held for orders.'
            }
            confirm="Save count"
            disabled={isCounted && difference === 0}
            summary={
                isOne || !isCounted
                    ? undefined
                    : difference === 0
                      ? 'Matches the records'
                      : `${amount(Math.abs(difference))} ${difference > 0 ? 'more' : 'less'} than the records`
            }
            processing={form.processing}
            onSubmit={() => {
                form.transform((data) => ({
                    counted: data.counted,
                    reason: data.reason,
                }));
                form.submit(count(piece.id), done);
            }}
        >
            {subject(
                isOne
                    ? []
                    : [...levels, ['In the records', amount(piece.on_hand)]],
            )}
            {isOne ? (
                <Question label="What you found" error={form.errors.counted}>
                    <Choice
                        type="radio"
                        name="counted"
                        checked={form.data.counted === '1'}
                        onChange={() => form.setData('counted', '1')}
                        title="It is here"
                        text={
                            piece.on_hand > 0
                                ? 'As the records say.'
                                : 'It goes back in stock.'
                        }
                    />
                    <Choice
                        type="radio"
                        name="counted"
                        checked={form.data.counted === '0'}
                        onChange={() => form.setData('counted', '0')}
                        title="It is missing"
                        text={
                            piece.on_hand > 0
                                ? 'It is taken out of stock.'
                                : 'As the records say.'
                        }
                    />
                </Question>
            ) : (
                <AmountField
                    id="stock-counted"
                    label="Counted"
                    unit={piece.unit}
                    value={form.data.counted}
                    onChange={(value) => form.setData('counted', value)}
                    error={form.errors.counted}
                />
            )}
            {reason(
                'Why it is different',
                isOne ? 'It was not with the others.' : 'Found 2 more bags.',
            )}
            {piece.reserved > 0 && (
                <Next>
                    If stock held for an order is missing, other stock is held
                    when there is some. With none, Sales is told.
                </Next>
            )}
        </FormDialog>
    );
}
