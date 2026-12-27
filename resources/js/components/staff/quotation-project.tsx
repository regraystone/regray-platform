import { ChevronDown, Plus, X } from 'lucide-react';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { Select } from '@/components/staff/select';
import { FieldError, inputClass, StaffButton } from '@/components/staff/ui';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { amountOf, pesos } from '@/lib/quotation-totals';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/marketing';
import type {
    QuotationDetail,
    QuotationItemChoice,
    QuotationLine,
} from '@/types/quotation';

/** A line of the quotation, with its place in the whole list. */
export type PlacedLine = { line: QuotationLine & { key: string }; at: number };

/** Whether a line can be a preorder. Only one linked to an item that cannot is refused. */
export const canPreorder = (
    items: QuotationItemChoice[],
    line: Pick<QuotationLine, 'inquiry_item_id'>,
) =>
    items.find((item) => item.id === line.inquiry_item_id)?.can_preorder !==
    false;

/** The priced items of one project. */
export function QuotationProject({
    project,
    lines,
    units,
    errors,
    onChange,
    onAdd,
    onRemove,
}: {
    project: QuotationDetail['projects'][number];
    lines: PlacedLine[];
    units: Option[];
    errors: Record<string, string | undefined>;
    onChange: (key: string, changes: Partial<QuotationLine>) => void;
    /** With an item the client asked for, or an empty line. */
    onAdd: (item?: QuotationItemChoice) => void;
    onRemove: (key: string) => void;
}) {
    const missing = project.items.filter(
        (item) => !lines.some(({ line }) => line.inquiry_item_id === item.id),
    );
    const addContent = (
        <>
            <Plus aria-hidden={true} className="size-4" />
            Add item
            <span className="sr-only"> to {project.name}</span>
        </>
    );
    const subtotal = lines.reduce((sum, { line }) => sum + amountOf(line), 0);

    return (
        <details open className="group rounded-md border border-neutral-200">
            <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 lg:px-5 [&::-webkit-details-marker]:hidden">
                <ProjectPhoto src={project.photo} className="size-9" />
                <span className="min-w-0 flex-1">
                    <span className="block font-display text-base font-semibold">
                        {project.name}
                    </span>
                    <span className="block text-[13px] text-quiet">
                        {project.service}. {lines.length}{' '}
                        {lines.length === 1 ? 'item' : 'items'},{' '}
                        {pesos(subtotal)}
                    </span>
                </span>
                <ChevronDown
                    aria-hidden={true}
                    className="size-5 shrink-0 transition-transform group-open:rotate-180"
                />
            </summary>
            <div className="border-t border-neutral-200">
                <div
                    aria-hidden={true}
                    className="hidden grid-cols-[minmax(0,1fr)_190px_130px_120px_36px] gap-3 border-b border-neutral-200 px-5 py-2.5 text-[11px] font-bold tracking-[0.14em] uppercase lg:grid"
                >
                    <span>Item</span>
                    <span>Qty</span>
                    <span className="text-right">Unit price</span>
                    <span className="text-right">Amount</span>
                </div>
                <ul className="divide-y divide-neutral-200">
                    {lines.map(({ line, at }) => (
                        <Line
                            key={line.key}
                            line={line}
                            units={units}
                            canPreorder={canPreorder(project.items, line)}
                            error={(name) => errors[`items.${at}.${name}`]}
                            onChange={(changes) => onChange(line.key, changes)}
                            onRemove={() => onRemove(line.key)}
                        />
                    ))}
                </ul>
                <div className="flex items-center justify-between gap-4 border-t border-neutral-200 px-4 py-3 lg:px-5">
                    {missing.length === 0 ? (
                        <StaffButton
                            variant="outline"
                            size="small"
                            onClick={() => onAdd()}
                            className="max-lg:min-h-11"
                        >
                            {addContent}
                        </StaffButton>
                    ) : (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <StaffButton
                                    variant="outline"
                                    size="small"
                                    className="max-lg:min-h-11"
                                >
                                    {addContent}
                                </StaffButton>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                className="max-w-80 min-w-44 border-neutral-200 bg-white text-neutral-950 scheme-light [&_[role=menuitem]]:min-h-11 [&_[role=menuitem]]:cursor-pointer [&_[role=menuitem]]:px-3"
                            >
                                {missing.map((item) => (
                                    <DropdownMenuItem
                                        key={item.id}
                                        onSelect={() => onAdd(item)}
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-semibold break-words">
                                                {item.name}
                                            </span>
                                            {item.details && (
                                                <span className="block text-[13px] break-words text-quiet">
                                                    {item.details}
                                                </span>
                                            )}
                                        </span>
                                    </DropdownMenuItem>
                                ))}
                                <DropdownMenuItem onSelect={() => onAdd()}>
                                    Another item
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    <p className="font-semibold">
                        <span className="mr-4 max-lg:sr-only">Subtotal</span>
                        {pesos(subtotal)}
                    </p>
                </div>
            </div>
        </details>
    );
}

function Line({
    line,
    units,
    canPreorder: mayPreorder,
    error,
    onChange,
    onRemove,
}: {
    line: QuotationLine & { key: string };
    units: Option[];
    canPreorder: boolean;
    error: (name: string) => string | undefined;
    onChange: (changes: Partial<QuotationLine>) => void;
    onRemove: () => void;
}) {
    const label = line.name || 'the item';
    const messages = [
        ...new Set(
            [
                'name',
                'details',
                'quantity',
                'unit',
                'unit_price',
                'is_preorder',
                'expected_on',
            ]
                .map(error)
                .filter(Boolean),
        ),
    ];

    return (
        <li className="flex flex-col gap-2.5 px-4 py-4 lg:px-5">
            <div className="grid grid-cols-[minmax(0,1fr)_44px] gap-3 lg:grid-cols-[minmax(0,1fr)_190px_130px_120px_36px] lg:items-start">
                <div className="flex min-w-0 flex-col gap-1.5">
                    <input
                        aria-label="Item"
                        placeholder="Item"
                        required
                        maxLength={200}
                        value={line.name}
                        onChange={(event) =>
                            onChange({ name: event.target.value })
                        }
                        aria-invalid={!!error('name')}
                        className={cn(inputClass, 'font-semibold')}
                    />
                    <input
                        aria-label={`Details of ${label}`}
                        placeholder="Details, such as 20 mm, polished"
                        maxLength={300}
                        value={line.details}
                        onChange={(event) =>
                            onChange({ details: event.target.value })
                        }
                        className={cn(
                            inputClass,
                            'min-h-9 py-1 text-[13px] max-lg:min-h-11',
                        )}
                    />
                </div>
                <button
                    type="button"
                    aria-label={`Remove ${label}`}
                    onClick={onRemove}
                    className="grid size-11 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-100 focus-visible:ring-2 focus-visible:ring-neutral-950 lg:order-last lg:w-9"
                >
                    <X aria-hidden={true} className="size-4" />
                </button>
                <div className="col-span-2 grid grid-cols-[1fr_1fr] gap-3 lg:contents">
                    <div className="grid grid-cols-[1fr_84px] gap-1.5">
                        <input
                            type="number"
                            inputMode="decimal"
                            min="0.01"
                            step="0.01"
                            required
                            aria-label={`Quantity of ${label}`}
                            placeholder="Qty"
                            value={line.quantity}
                            onChange={(event) =>
                                onChange({ quantity: event.target.value })
                            }
                            aria-invalid={!!error('quantity')}
                            className={cn(inputClass, 'px-2 text-right')}
                        />
                        <Select
                            aria-label={`Unit of ${label}`}
                            value={line.unit}
                            onChange={(event) =>
                                onChange({ unit: event.target.value })
                            }
                            className="pr-8 pl-2"
                        >
                            {units.map((unit) => (
                                <option
                                    key={unit.value}
                                    value={unit.value}
                                    title={unit.label}
                                >
                                    {unit.value}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <input
                        type="number"
                        inputMode="decimal"
                        min="0"
                        step="0.01"
                        aria-label={`Unit price of ${label}, in pesos`}
                        placeholder="Unit price"
                        value={line.unit_price}
                        onChange={(event) =>
                            onChange({ unit_price: event.target.value })
                        }
                        aria-invalid={!!error('unit_price')}
                        className={cn(inputClass, 'text-right')}
                    />
                    <p className="flex min-h-11 items-center justify-end font-semibold max-lg:col-span-2 max-lg:min-h-0">
                        {pesos(amountOf(line))}
                    </p>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-x-5 gap-y-1">
                {mayPreorder && (
                    <label className="flex min-h-9 cursor-pointer items-center gap-2 text-[13px] max-lg:min-h-11">
                        <input
                            type="checkbox"
                            checked={line.is_preorder}
                            onChange={(event) =>
                                onChange({ is_preorder: event.target.checked })
                            }
                            aria-invalid={!!error('is_preorder')}
                            className="size-[18px] accent-neutral-900"
                        />
                        Preorder
                    </label>
                )}
                {mayPreorder && line.is_preorder && (
                    <label className="flex items-center gap-2 text-[13px]">
                        Expected on
                        <input
                            type="date"
                            value={line.expected_on}
                            onChange={(event) =>
                                onChange({ expected_on: event.target.value })
                            }
                            aria-invalid={!!error('expected_on')}
                            className={cn(
                                inputClass,
                                'min-h-9 w-auto py-1 text-[13px]',
                            )}
                        />
                    </label>
                )}
                {line.was && (
                    <p className="text-[13px] text-quiet">{line.was}</p>
                )}
            </div>
            {messages.map((message) => (
                <FieldError key={message} message={message} />
            ))}
        </li>
    );
}
