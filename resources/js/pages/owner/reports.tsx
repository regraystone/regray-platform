import { Head, router } from '@inertiajs/react';
import { Calendar, CircleCheck, Clock, FileText } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import {
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { reports } from '@/routes/owner';

type Bar = { label: string; count: number };

type Props = {
    from: string;
    to: string;
    today: string;
    range: string;
    quoted: { short: string; full: string; count: number };
    approved: { short: string; full: string; percent: number | null };
    /** "5 hours", or null when nothing was decided. */
    approval_time: string | null;
    leads: { total: number; sources: Bar[]; outcomes: Bar[]; reasons: Bar[] };
};

export default function Reports({
    from,
    to,
    today,
    range,
    quoted,
    approved,
    approval_time,
    leads,
}: Props) {
    const lost = leads.reasons.reduce((sum, reason) => sum + reason.count, 0);
    const dates = (className?: string) => (
        <RangeDialog
            key={`${from} ${to}`}
            from={from}
            to={to}
            today={today}
            range={range}
            className={className}
        />
    );

    return (
        <>
            <Head title="Reports" />
            <PageHead title="Reports" action={dates()}>
                Leads, quotations and approval time.
            </PageHead>
            <div className="lg:hidden">{dates('w-full')}</div>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4">
                <Figure
                    title="Quoted"
                    icon={FileText}
                    value={quoted.short}
                    full={quoted.full}
                >
                    {quoted.count}{' '}
                    {quoted.count === 1 ? 'quotation' : 'quotations'}
                </Figure>
                <Figure
                    title="Approved by clients"
                    icon={CircleCheck}
                    value={approved.short}
                    full={approved.full}
                >
                    {approved.percent === null
                        ? 'Nothing quoted yet'
                        : `${approved.percent}% of the quoted value`}
                </Figure>
                <Figure
                    title="Owner approval time"
                    icon={Clock}
                    value={approval_time ?? 'None yet'}
                    className="max-lg:col-span-2"
                >
                    {approval_time
                        ? 'Average per quotation'
                        : 'No quotation was decided on these dates'}
                </Figure>
            </div>

            <div className="grid gap-6 lg:mt-6 lg:grid-cols-2 lg:items-start">
                <Panel
                    title="Leads by source"
                    aside={`${leads.total} ${leads.total === 1 ? 'lead' : 'leads'}`}
                >
                    {leads.total === 0 ? (
                        <EmptyRow>No leads on these dates.</EmptyRow>
                    ) : (
                        <Bars bars={leads.sources} />
                    )}
                </Panel>
                <Panel title="What happened to the leads">
                    {leads.total === 0 ? (
                        <EmptyRow>No leads on these dates.</EmptyRow>
                    ) : (
                        <>
                            <Bars bars={leads.outcomes} />
                            {lost > 0 && (
                                <div className="mx-4 border-t border-neutral-200 pt-4 pb-3 lg:mx-5">
                                    <h3 className="text-sm font-semibold">
                                        Why {lost} {lost === 1 ? 'was' : 'were'}{' '}
                                        lost
                                    </h3>
                                    <dl className="divide-y divide-dashed divide-neutral-200">
                                        {leads.reasons.map((reason) => (
                                            <div
                                                key={reason.label}
                                                className="flex justify-between gap-4 py-2.5"
                                            >
                                                <dt className="min-w-0 text-[13px] break-words text-quiet">
                                                    {reason.label}
                                                </dt>
                                                <dd className="font-semibold">
                                                    {reason.count}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </div>
                            )}
                        </>
                    )}
                </Panel>
            </div>
        </>
    );
}

function Figure({
    title,
    icon: Icon,
    value,
    full,
    children,
    className = '',
}: {
    title: string;
    icon: LucideIcon;
    value: string;
    /** The exact amount, on hover. */
    full?: string;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <section
            className={`rounded-md border border-neutral-200 p-3.5 lg:p-5 ${className}`}
        >
            <div className="flex items-start justify-between gap-2">
                <h2 className="text-[13px] font-semibold lg:text-xs lg:font-bold lg:tracking-[0.05em] lg:uppercase">
                    {title}
                </h2>
                <Icon
                    aria-hidden={true}
                    className="hidden size-[18px] text-quiet lg:block"
                />
            </div>
            <p
                title={full}
                className="mt-1 font-display text-[22px] leading-8 font-semibold tracking-[-0.03em] lg:mt-2 lg:text-[26px]"
            >
                {value}
            </p>
            <p className="mt-1 text-[13px] text-quiet">{children}</p>
        </section>
    );
}

/** Each bar is as long as its share of the longest one. */
function Bars({ bars }: { bars: Bar[] }) {
    const most = Math.max(1, ...bars.map((bar) => bar.count));

    return (
        <ul className="flex flex-col gap-3 p-4 lg:p-5">
            {bars.map((bar) => (
                <li
                    key={bar.label}
                    className="grid grid-cols-[122px_1fr_32px] items-center lg:grid-cols-[144px_1fr_48px]"
                >
                    <span className="pr-2 text-sm">{bar.label}</span>
                    <span
                        aria-hidden={true}
                        className="h-[18px] rounded-r bg-neutral-900"
                        style={{ width: `${(bar.count / most) * 100}%` }}
                    />
                    <span className="text-right text-sm font-semibold">
                        {bar.count}
                    </span>
                </li>
            ))}
        </ul>
    );
}

function RangeDialog({
    from,
    to,
    today,
    range,
    className,
}: {
    from: string;
    to: string;
    today: string;
    range: string;
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const [first, setFirst] = useState(from);
    const [last, setLast] = useState(to);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <StaffButton variant="outline" className={className}>
                    <Calendar aria-hidden={true} className="size-4" />
                    {range}
                </StaffButton>
            </DialogTrigger>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    Choose the dates
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    Leads count on the day they came in, and quotations on the
                    day you approved them.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(
                            reports({ query: { from: first, to: last } }).url,
                            {},
                            { preserveScroll: true },
                        );
                    }}
                    className="flex flex-col gap-4"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="report-from" label="From">
                            <input
                                id="report-from"
                                type="date"
                                required
                                max={last || today}
                                value={first}
                                onChange={(event) =>
                                    setFirst(event.target.value)
                                }
                                className={inputClass}
                            />
                        </Field>
                        <Field id="report-to" label="To">
                            <input
                                id="report-to"
                                type="date"
                                required
                                min={first}
                                max={today}
                                value={last}
                                onChange={(event) =>
                                    setLast(event.target.value)
                                }
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton type="submit">Show</StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Reports.layout = {
    breadcrumbs: [{ title: 'Reports', href: reports() }],
};
