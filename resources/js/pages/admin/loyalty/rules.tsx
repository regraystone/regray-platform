import { Head, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { TextField } from '@/components/admin/catalog/fields';
import { count, loyaltyCrumbs, pesos } from '@/components/admin/loyalty';
import type { PointsRules } from '@/components/admin/loyalty';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { Badge, PageHead, Panel, StaffButton } from '@/components/staff/ui';
import { rules as rulesPage } from '@/routes/admin/loyalty';
import { update } from '@/routes/admin/loyalty/rules';

type Props = { rules: PointsRules; first: { name: string; rate: number } };

export default function PointsRulesPage({ rules, first }: Props) {
    const [isEditing, setIsEditing] = useState(false);

    return (
        <>
            <Head title="Points rules" />
            <PageHead
                title="Points rules"
                keepAction
                action={
                    <StaffButton onClick={() => setIsEditing(true)}>
                        Change rules
                    </StaffButton>
                }
            >
                The same for every client. What each tier earns is on the Tiers
                page.
            </PageHead>

            <div className="flex flex-col gap-6 max-lg:mt-5">
                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        [
                            'A point is worth',
                            pesos(rules.value),
                            'Off the client’s next order',
                        ],
                        [
                            'Used from',
                            count(rules.minimum),
                            'Points. With fewer, they stay and add up',
                        ],
                        [
                            'Points expire',
                            'Never',
                            'And cannot be exchanged for cash',
                        ],
                    ].map(([title, value, text]) => (
                        <section
                            key={title}
                            className="flex flex-col gap-1.5 rounded-md border border-neutral-200 px-5 py-[18px]"
                        >
                            <h2 className="font-sans text-xs font-bold tracking-[0.05em] uppercase">
                                {title}
                            </h2>
                            <p className="font-display text-[34px] leading-[1.1] font-semibold tracking-[-0.04em]">
                                {value}
                            </p>
                            <p className="text-[13px] text-quiet">{text}</p>
                        </section>
                    ))}
                </div>

                <Panel
                    boxed
                    title={
                        <span className="font-display">When points change</span>
                    }
                    aside="The system does this by itself"
                >
                    <Lines
                        lines={[
                            [
                                'Earned',
                                'When the inquiry is completed and fully paid',
                                <Badge label="Adds" tone="green" />,
                            ],
                            [
                                'Used',
                                'By itself, when the client approves a quotation. It comes off the balance, never off the initial payment',
                                <Badge label="Takes away" tone="blue" />,
                            ],
                            [
                                'Returned',
                                'When an inquiry that used points is cancelled',
                                <Badge label="Adds" tone="green" />,
                            ],
                            [
                                'Removed',
                                'When an inquiry that earned points is refunded. A partial refund takes back the same share',
                                <Badge label="Takes away" tone="rose" />,
                            ],
                        ]}
                    />
                </Panel>
                <Panel
                    boxed
                    title={<span className="font-display">What counts</span>}
                    aside="The same for points and lifetime purchases"
                >
                    <Lines
                        lines={[
                            [
                                'The total before VAT',
                                'Delivery, installation and other fees are included',
                            ],
                            [
                                'Less the points used',
                                '₱428,200.00 with ₱8,200.00 paid in points counts as ₱420,000.00',
                            ],
                            [
                                'The tier before the inquiry',
                                'An inquiry that moves a client up a tier still earns at the old rate. The new rate starts with the next one',
                            ],
                            [
                                'Whole points only',
                                'A part of a point is dropped',
                            ],
                        ]}
                    />
                </Panel>
            </div>

            {isEditing && (
                <RulesForm
                    rules={rules}
                    first={first}
                    onClose={() => setIsEditing(false)}
                />
            )}
        </>
    );
}

PointsRulesPage.layout = loyaltyCrumbs('Points rules', rulesPage().url);

function Lines({ lines }: { lines: [string, string, ReactNode?][] }) {
    return (
        <ul className="divide-y divide-neutral-200 px-5 py-2 text-sm">
            {lines.map(([title, text, badge]) => (
                <li
                    key={title}
                    className="flex items-center justify-between gap-4 py-3"
                >
                    <span>
                        <span className="block font-semibold">{title}</span>
                        <span className="block text-[13px] text-quiet">
                            {text}
                        </span>
                    </span>
                    {badge && <span className="shrink-0">{badge}</span>}
                </li>
            ))}
        </ul>
    );
}

function RulesForm({ rules, first, onClose }: Props & { onClose: () => void }) {
    const form = useForm({
        value: String(rules.value),
        minimum: String(rules.minimum),
    });
    const [asks, setAsks] = useState(false);

    if (asks) {
        return (
            <FormDialog
                className="sm:max-w-[432px]"
                title="Save the new points rules?"
                back="Cancel"
                onBack={() => setAsks(false)}
                confirm="Save rules"
                processing={form.processing}
                onOpenChange={() => setAsks(false)}
                onSubmit={() =>
                    form.submit(update(), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                        onError: () => setAsks(false),
                    })
                }
            >
                <WhatHappens
                    items={[
                        'Quotations sent before this keep the value they show.',
                        'Points clients already have are worth the new amount from now on.',
                        'The Rewards page on the website shows the new figures.',
                        'The Terms state the old figures. Publish new Terms on the Legal pages, and every client agrees again.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            className="sm:max-w-[432px]"
            title="Change the points rules"
            back="Cancel"
            confirm="Save rules"
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() => setAsks(true)}
        >
            <TextField
                id="rules-value"
                label="A point is worth (₱)"
                type="number"
                step="0.01"
                required
                value={form.data.value}
                onChange={(value) => form.setData('value', value)}
                error={form.errors.value}
                hint={
                    Number(form.data.value) > 0
                        ? `${first.name} then earns one point for every ${perPoint(Number(form.data.value), first.rate)}.`
                        : undefined
                }
            />
            <TextField
                id="rules-minimum"
                label="Fewest points that can be used"
                type="number"
                step="1"
                required
                value={form.data.minimum}
                onChange={(minimum) => form.setData('minimum', minimum)}
                error={form.errors.minimum}
            />
        </FormDialog>
    );
}

/** What a client spends for one point: "₱25". */
function perPoint(value: number, rate: number) {
    return pesos((value * 100) / rate).replace(/\.00$/, '');
}
