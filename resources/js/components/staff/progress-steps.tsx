import { Check, ChevronDown, Clock, Lock, Minus } from 'lucide-react';
import { cn } from '@/lib/utils';

export type ProgressStep = {
    label: string;
    state: 'done' | 'current' | 'skipped' | 'locked';
    note: string;
};

const icons = { done: Check, current: Clock, skipped: Minus, locked: Lock };

const said = {
    done: 'done',
    current: 'now',
    skipped: 'not needed',
    locked: 'not started',
};

/** How far an inquiry is. On a phone it shows the step it is at, and opens to all of them. */
export function ProgressSteps({ steps }: { steps: ProgressStep[] }) {
    const at = steps.findIndex((step) => step.state === 'current');
    const current = steps[at];
    const reached = (step: ProgressStep) => step.state !== 'locked';

    const list = (className: string) => (
        <ol className={className}>
            {steps.map((step) => {
                const Icon = icons[step.state];

                return (
                    <li
                        key={step.label}
                        className="min-w-0 max-lg:py-2 lg:pt-0"
                    >
                        <span
                            aria-hidden={true}
                            className={cn(
                                'mb-2.5 hidden h-1 lg:block',
                                reached(step)
                                    ? 'bg-neutral-900'
                                    : 'bg-neutral-300',
                            )}
                        />
                        <p
                            className={cn(
                                'flex items-center gap-1.5 text-[13px]',
                                step.state === 'current'
                                    ? 'font-bold'
                                    : 'font-semibold',
                                !reached(step) && 'font-medium text-quiet',
                            )}
                        >
                            <Icon
                                aria-hidden={true}
                                className="size-3.5 shrink-0"
                            />
                            {step.label}
                            <span className="sr-only">
                                , {said[step.state]}
                            </span>
                        </p>
                        <p className="mt-1 text-xs text-quiet max-lg:pl-5">
                            {step.note}
                        </p>
                    </li>
                );
            })}
        </ol>
    );

    return (
        <section aria-label="Progress" className="lg:mb-6">
            {list('hidden grid-cols-8 gap-2 lg:grid')}
            <div className="lg:hidden">
                <div aria-hidden={true} className="flex gap-1">
                    {steps.map((step) => (
                        <span
                            key={step.label}
                            className={cn(
                                'h-[5px] flex-1 rounded-full',
                                reached(step)
                                    ? 'bg-neutral-900'
                                    : 'bg-neutral-300',
                            )}
                        />
                    ))}
                </div>
                <details className="group mt-1">
                    <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                        <span>
                            <span className="block font-semibold">
                                {current?.label ?? 'All steps'}
                            </span>
                            <span className="block text-[13px] text-quiet">
                                {current
                                    ? `Step ${at + 1} of ${steps.length}. ${current.note}`
                                    : 'See where it got to'}
                            </span>
                        </span>
                        <ChevronDown
                            aria-hidden={true}
                            className="size-5 shrink-0 transition-transform group-open:rotate-180"
                        />
                    </summary>
                    {list(
                        'mt-2 rounded-md border border-neutral-200 px-4 py-2',
                    )}
                </details>
            </div>
        </section>
    );
}
