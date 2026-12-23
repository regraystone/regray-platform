import { Plus, Trash2 } from 'lucide-react';
import { Details } from '@/components/staff/details';
import {
    FieldError,
    inputClass,
    Panel,
    staffButton,
} from '@/components/staff/ui';
import { pesos } from '@/lib/quotation-totals';
import { cn } from '@/lib/utils';
import type { PaymentStep } from '@/types/quotation';

/** Steps in a schedule, as App\Http\Requests\Sales\QuotationRequest allows. */
const MOST_STEPS = 6;

const row =
    'grid grid-cols-[28px_minmax(0,1fr)_44px] items-center gap-2.5 lg:grid-cols-[28px_minmax(0,1fr)_176px_140px_44px]';

/** "20" or "12.5": the share of the total a step comes to. */
const shareOf = (amount: number, total: number): string =>
    total === 0 ? '0' : String(Math.round((amount * 10000) / total) / 100);

/** The order the client pays a quotation in. The last step is what is left. */
export function PaymentSchedule({
    steps,
    amounts,
    total,
    errors,
    onChange,
}: {
    steps: PaymentStep[];
    /** What each step comes to, in centavos. */
    amounts: number[];
    total: number;
    errors: Record<string, string | undefined>;
    onChange: (steps: PaymentStep[]) => void;
}) {
    const last = steps.length - 1;
    const change = (at: number, changes: Partial<PaymentStep>) =>
        onChange(
            steps.map((step, index) =>
                index === at ? { ...step, ...changes } : step,
            ),
        );

    return (
        <Panel title="Payment schedule" bodyClassName="flex flex-col">
            <div className="flex flex-col gap-3 p-4 lg:px-5">
                <p className="text-neutral-600">
                    The client pays in this order. The first step is the initial
                    payment, and work starts once it is paid. The last step is
                    always what is left.
                </p>
                <div className={cn(row, 'items-end max-lg:hidden')}>
                    <span />
                    <span className="text-[11px] font-bold tracking-[.14em] text-quiet uppercase">
                        Step name
                    </span>
                    <span className="text-[11px] font-bold tracking-[.14em] text-quiet uppercase">
                        Set as
                    </span>
                    <span className="text-[11px] font-bold tracking-[.14em] text-quiet uppercase">
                        Value
                    </span>
                    <span />
                </div>
                {steps.map((step, index) => {
                    const number = index + 1;
                    const isLast = index === last;
                    const valueError = errors[`payment_steps.${index}.value`];
                    const nameError = errors[`payment_steps.${index}.name`];

                    return (
                        <div key={index} className="flex flex-col gap-1">
                            <div className={row}>
                                <b className="font-display text-base">
                                    {number}
                                </b>
                                <input
                                    aria-label={`Step ${number} name`}
                                    value={step.name}
                                    maxLength={60}
                                    onChange={(event) =>
                                        change(index, {
                                            name: event.target.value,
                                        })
                                    }
                                    aria-invalid={!!nameError}
                                    className={cn(inputClass, 'rounded-md')}
                                />
                                {isLast ? (
                                    <>
                                        <span className="text-[13px] text-neutral-600 max-lg:col-start-2">
                                            What is left
                                        </span>
                                        <span className="pl-3 font-semibold max-lg:col-start-2">
                                            {shareOf(
                                                amounts[index] ?? 0,
                                                total,
                                            )}
                                            %
                                        </span>
                                    </>
                                ) : (
                                    <>
                                        <div
                                            role="group"
                                            aria-label={`Step ${number} set as`}
                                            className="flex overflow-hidden rounded-md border border-neutral-300 max-lg:col-start-2"
                                        >
                                            {(
                                                [
                                                    ['percent', 'Percent'],
                                                    ['amount', 'Amount'],
                                                ] as const
                                            ).map(([type, label]) => (
                                                <button
                                                    key={type}
                                                    type="button"
                                                    aria-pressed={
                                                        step.value_type === type
                                                    }
                                                    onClick={() =>
                                                        change(index, {
                                                            value_type: type,
                                                            value:
                                                                step.value_type ===
                                                                type
                                                                    ? step.value
                                                                    : '',
                                                        })
                                                    }
                                                    className={cn(
                                                        'min-h-[42px] flex-1 px-2.5 text-xs font-bold tracking-[.06em] uppercase',
                                                        step.value_type === type
                                                            ? 'bg-neutral-900 text-neutral-50'
                                                            : 'bg-white text-neutral-950',
                                                    )}
                                                >
                                                    {label}
                                                </button>
                                            ))}
                                        </div>
                                        <div className="relative max-lg:col-start-2">
                                            <input
                                                aria-label={`Step ${number} value`}
                                                type="number"
                                                inputMode="decimal"
                                                min="0"
                                                step="0.01"
                                                value={step.value}
                                                onChange={(event) =>
                                                    change(index, {
                                                        value: event.target
                                                            .value,
                                                    })
                                                }
                                                aria-invalid={!!valueError}
                                                className={cn(
                                                    inputClass,
                                                    'rounded-md',
                                                    step.value_type ===
                                                        'percent'
                                                        ? 'pr-8'
                                                        : 'pl-7',
                                                )}
                                            />
                                            <span
                                                aria-hidden={true}
                                                className={cn(
                                                    'pointer-events-none absolute top-1/2 -translate-y-1/2 text-quiet',
                                                    step.value_type ===
                                                        'percent'
                                                        ? 'right-3'
                                                        : 'left-3',
                                                )}
                                            >
                                                {step.value_type === 'percent'
                                                    ? '%'
                                                    : '₱'}
                                            </span>
                                        </div>
                                    </>
                                )}
                                {index === 0 ? (
                                    <span className="max-lg:hidden" />
                                ) : (
                                    <button
                                        type="button"
                                        aria-label={`Remove step ${number}`}
                                        onClick={() =>
                                            onChange(
                                                steps.filter(
                                                    (_, at) => at !== index,
                                                ),
                                            )
                                        }
                                        className="grid size-11 place-items-center text-neutral-600 max-lg:col-start-3 max-lg:row-start-1"
                                    >
                                        <Trash2
                                            aria-hidden={true}
                                            className="size-[18px]"
                                        />
                                    </button>
                                )}
                            </div>
                            <div className="pl-[38px]">
                                <FieldError message={nameError} />
                                <FieldError message={valueError} />
                            </div>
                        </div>
                    );
                })}
                {steps.length < MOST_STEPS && (
                    <div>
                        <button
                            type="button"
                            onClick={() =>
                                onChange([
                                    ...steps.slice(0, last),
                                    {
                                        name: '',
                                        value_type: 'percent',
                                        value: '',
                                    },
                                    steps[last],
                                ])
                            }
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                            })}
                        >
                            <Plus aria-hidden={true} /> Add step
                        </button>
                    </div>
                )}
                <FieldError message={errors.payment_steps} />
                <p className="text-[13px] text-quiet">
                    Set for this quotation only. Full payment: keep one step at
                    100%.
                </p>
            </div>
            <div className="px-4 pt-1 pb-4 lg:px-5">
                <Details
                    rows={[
                        ...steps.map((step, index): [string, string] => [
                            `${index + 1}. ${step.name || 'Step'}`,
                            pesos(amounts[index] ?? 0),
                        ]),
                        ['Total', pesos(total)],
                    ]}
                />
            </div>
        </Panel>
    );
}
