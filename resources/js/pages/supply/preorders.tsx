import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Paging } from '@/components/staff/paging';
import {
    ArrivalDialog,
    DateDialog,
    FormDialog,
} from '@/components/staff/supply-dialogs';
import {
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
    TabCount,
    tabClass,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { preorders as preordersPage } from '@/routes/supply';
import { ordered, reorder } from '@/routes/supply/preorders';
import type { Paging as PagingData } from '@/types/marketing';
import type { PreorderRow } from '@/types/supply';

type Props = {
    filters: { tab: string };
    tabs: { value: string; label: string; count: number }[];
    paging: PagingData;
    preorders: PreorderRow[];
    locations: string[];
};

const link = (tab: string) =>
    preordersPage({ query: tab === 'coming' ? {} : { tab } });

const empty: Record<string, string> = {
    order: 'No finished furniture waits to be ordered.',
    coming: 'Nothing is on the way.',
    arrived: 'Nothing has arrived yet.',
};

/** Stone and finished furniture on the way for a client. */
export default function Preorders({
    filters,
    tabs,
    paging,
    preorders,
    locations,
}: Props) {
    const [arriving, setArriving] = useState<PreorderRow | null>(null);
    const [dating, setDating] = useState<PreorderRow | null>(null);
    const [damaged, setDamaged] = useState<PreorderRow | null>(null);

    const actions = (row: PreorderRow) => {
        if (row.arrived) {
            return row.kind === 'furniture' ? (
                <StaffButton
                    variant="outline"
                    size="tap"
                    onClick={() => setDamaged(row)}
                >
                    It is damaged
                </StaffButton>
            ) : null;
        }

        return (
            <>
                {row.ordered ? (
                    <StaffButton size="tap" onClick={() => setArriving(row)}>
                        Arrived
                    </StaffButton>
                ) : (
                    <StaffButton
                        size="tap"
                        onClick={() =>
                            router.post(
                                ordered(row.id).url,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Mark as ordered
                    </StaffButton>
                )}
                <StaffButton
                    variant="outline"
                    size="tap"
                    onClick={() => setDating(row)}
                >
                    New date
                </StaffButton>
            </>
        );
    };

    const expected = (row: PreorderRow) =>
        row.arrived ? (
            `Arrived ${row.arrived}`
        ) : (
            <span className="flex flex-wrap items-center gap-1.5">
                {row.expected ?? 'No date yet'}
                {row.late && <Badge label="Late" tone="rose" />}
            </span>
        );

    return (
        <>
            <Head title="Preorders" />
            <PageHead title="Preorders">
                Stones and finished furniture on the way for a client. A stone
                goes into the inventory when it arrives, held for its order.
                Finished furniture goes straight to its project.
            </PageHead>

            <nav
                aria-label="Preorders"
                className="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mb-6 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.value}
                        href={link(tab.value)}
                        preserveScroll
                        aria-current={
                            tab.value === filters.tab ? 'page' : undefined
                        }
                        className={tabClass(tab.value === filters.tab)}
                    >
                        {tab.label}
                        <TabCount count={tab.count} />
                    </Link>
                ))}
            </nav>

            <div
                id="preorders"
                className="scroll-mt-20 rounded-md border border-neutral-200"
            >
                {preorders.length === 0 ? (
                    <EmptyRow>{empty[filters.tab] ?? empty.coming}</EmptyRow>
                ) : (
                    <>
                        <table className="hidden w-full table-fixed border-collapse lg:table">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[30%] pl-5')}
                                    >
                                        Item
                                    </th>
                                    <th scope="col" className={thClass}>
                                        For
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[16%]')}
                                    >
                                        Expected
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'w-[26%]')}
                                    >
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {preorders.map((row) => (
                                    <tr key={row.id}>
                                        <td className="py-3 pr-3 pl-5">
                                            <p className="truncate font-semibold">
                                                {row.name}
                                            </p>
                                            <p className="truncate text-[13px] text-quiet">
                                                {row.details ||
                                                    (row.kind === 'furniture'
                                                        ? 'Finished furniture'
                                                        : 'Stone')}
                                            </p>
                                        </td>
                                        <td className="p-3 text-sm">
                                            <Link
                                                href={row.url}
                                                className="font-semibold underline-offset-4 hover:underline"
                                            >
                                                {row.reference}
                                            </Link>
                                            , {row.project}
                                            <span className="block text-[13px] text-quiet">
                                                {row.client}
                                            </span>
                                        </td>
                                        <td className="p-3 text-sm">
                                            {expected(row)}
                                        </td>
                                        <td className="py-3 pr-5 pl-3">
                                            <span className="flex flex-wrap justify-end gap-2">
                                                {actions(row)}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="divide-y divide-neutral-200 lg:hidden">
                            {preorders.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex flex-col gap-2 p-4 text-sm"
                                >
                                    <span className="font-semibold">
                                        {row.name}
                                    </span>
                                    <span className="text-[13px] text-quiet">
                                        {row.reference}, {row.project},{' '}
                                        {row.client}
                                    </span>
                                    <span>{expected(row)}</span>
                                    <span className="flex flex-wrap gap-2">
                                        {actions(row)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            <div className="lg:mt-1 lg:[&>nav]:px-0">
                <Paging paging={paging} list="preorders" />
            </div>

            {arriving && (
                <ArrivalDialog
                    key={arriving.id}
                    preorder={arriving}
                    locations={locations}
                    onOpenChange={(open) => !open && setArriving(null)}
                />
            )}
            {dating && (
                <DateDialog
                    key={dating.id}
                    preorder={dating}
                    name={dating.name}
                    onOpenChange={(open) => !open && setDating(null)}
                />
            )}
            {damaged && (
                <ReorderDialog
                    key={damaged.id}
                    row={damaged}
                    onOpenChange={(open) => !open && setDamaged(null)}
                />
            )}
        </>
    );
}

Preorders.layout = {
    breadcrumbs: [{ title: 'Preorders', href: preordersPage() }],
};

/** Finished furniture that arrived damaged is ordered again from its brand. */
function ReorderDialog({
    row,
    onOpenChange,
}: {
    row: PreorderRow;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({ reason: '' });

    return (
        <FormDialog
            open
            onOpenChange={onOpenChange}
            title={`${row.product} is damaged`}
            description="It goes back to To order, so you order it again from its brand."
            confirm="Order it again"
            processing={form.processing}
            onSubmit={() =>
                form.submit(reorder(row.id), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
        >
            <Field
                id="reorder-reason"
                label="What is damaged"
                error={form.errors.reason}
            >
                <textarea
                    id="reorder-reason"
                    required
                    rows={3}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={cn(inputClass, 'h-auto py-2.5')}
                />
            </Field>
        </FormDialog>
    );
}
