import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { BackupDialog, BackupNotice } from '@/components/staff/backup-dialog';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { RefundDecision } from '@/components/staff/refund-decision';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { approvals } from '@/routes/owner';
import { decide } from '@/routes/owner/approvals';
import type { Option } from '@/types/marketing';
import type {
    ApprovalCard,
    ApprovalDetail,
    Backup,
    RefundDetail,
} from '@/types/owner';

type Props = {
    waiting: ApprovalCard[];
    /** The one that is open: a quotation, or a refund. */
    quotation: ApprovalDetail | null;
    refund: RefundDetail | null;
    names_backup: boolean;
    backup: Backup | null;
    today: string;
    colleagues: Option[];
};

export default function Approvals({
    waiting,
    quotation,
    refund,
    names_backup,
    backup,
    today,
    colleagues,
}: Props) {
    const open = quotation ?? refund;
    const url = open?.url;
    const title = open && `${open.reference}${refund ? ' refund' : ''}`;
    const others = waiting.filter((card) => card.url !== url);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Approvals', href: approvals() },
                ...(title && url ? [{ title, href: url }] : []),
            ],
        });
    }, [title, url]);

    const nameBackup = (className?: string) =>
        names_backup && (
            <BackupDialog
                // Starts over once the backup changes.
                key={backup ? `${backup.id}-${backup.from}-${backup.to}` : 'no'}
                backup={backup}
                colleagues={colleagues}
                today={today}
                className={className}
            />
        );

    return (
        <>
            <Head title="Approvals" />
            <PageHead
                title="Approvals"
                badge={
                    waiting.length > 0 && (
                        <span className="lg:hidden">
                            <Badge
                                label={`${waiting.length} waiting`}
                                tone="amber"
                            />
                        </span>
                    )
                }
                action={nameBackup()}
            >
                Quotations and refunds go on only after you,{' '}
                {names_backup ? 'your backup' : 'the owner'} or the
                Administrator approves them.
            </PageHead>

            {backup && <BackupNotice backup={backup} className="lg:mb-8" />}

            {open === null ? (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        Nothing waits for you. New quotations and refund
                        requests from Sales show here.
                    </EmptyRow>
                </div>
            ) : (
                <div className="flex flex-col gap-6 lg:grid lg:grid-cols-[minmax(0,1fr)_304px] lg:items-start xl:grid-cols-[240px_minmax(0,1fr)_304px]">
                    <nav
                        aria-label="Waiting for you"
                        className="hidden lg:col-span-2 lg:flex lg:gap-3 lg:overflow-x-auto lg:p-px xl:col-span-1 xl:flex-col xl:overflow-visible xl:p-0"
                    >
                        {waiting.map((card) => (
                            <WaitingCard
                                key={card.url}
                                card={card}
                                active={card.url === url}
                            />
                        ))}
                    </nav>
                    {quotation && (
                        <Decision
                            // A version Sales sends again starts with an empty reason.
                            key={`${quotation.id}-${quotation.version}`}
                            quotation={quotation}
                        />
                    )}
                    {refund && (
                        <RefundDecision key={refund.url} refund={refund} />
                    )}
                </div>
            )}

            {others.length > 0 && (
                <Panel title="Next in line" className="lg:hidden">
                    <ul className="divide-y divide-neutral-200">
                        {others.map((card) => (
                            <li key={card.url}>
                                <Link
                                    href={card.url}
                                    className="flex items-center justify-between gap-3 px-4 py-3"
                                >
                                    <span className="min-w-0">
                                        <span className="block font-semibold">
                                            {card.heading}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {card.client}, waiting{' '}
                                            {card.waiting}
                                        </span>
                                    </span>
                                    <span className="font-semibold">
                                        {card.total}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            {names_backup && (
                <div className="lg:hidden">{nameBackup('w-full')}</div>
            )}
        </>
    );
}

function WaitingCard({
    card,
    active,
}: {
    card: ApprovalCard;
    active: boolean;
}) {
    return (
        <Link
            href={card.url}
            aria-current={active ? 'true' : undefined}
            className={cn(
                'block shrink-0 rounded-md border p-4 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 lg:max-xl:w-60',
                active
                    ? 'border-neutral-900 ring-1 ring-neutral-900'
                    : 'border-neutral-300 hover:bg-neutral-50',
            )}
        >
            <span className="flex items-center justify-between gap-2">
                <Badge
                    label={card.kind}
                    tone={card.kind === 'Refund' ? 'amber' : 'violet'}
                />
                <span className="text-[13px] text-quiet">{card.waiting}</span>
            </span>
            <span className="mt-2 block font-semibold">{card.heading}</span>
            <span className="block text-[13px] text-quiet">
                {[card.client, card.by && `by ${card.by}`]
                    .filter(Boolean)
                    .join(', ')}
            </span>
            <span className="mt-2 block text-base font-semibold">
                {card.total}
            </span>
        </Link>
    );
}

/** One quotation: what is in it, and the owner's answer. */
function Decision({ quotation }: { quotation: ApprovalDetail }) {
    const { name, letter, drawings } = quotation;
    const reason = useRef<HTMLTextAreaElement>(null);
    const form = useForm({
        decision: '',
        reason: '',
        version: quotation.version,
    });

    const send = (decision: 'approved' | 'returned') => {
        form.transform((data) => ({ ...data, decision }));
        form.submit(decide(quotation.id), {
            onError: () => reason.current?.focus(),
        });
    };
    const giveBack = () => {
        if (form.data.reason.trim() === '') {
            form.setError('reason', 'Write what Sales has to change.');
            reason.current?.focus();

            return;
        }

        send('returned');
    };

    const viewLetter = (className?: string) =>
        letter && (
            <a
                href={letter.url}
                target="_blank"
                rel="noopener noreferrer"
                className={cn(
                    staffButton({ variant: 'outline', size: 'tap' }),
                    className,
                )}
            >
                <FileText aria-hidden={true} className="size-4" />
                View letter
            </a>
        );

    return (
        <>
            <div className="flex min-w-0 flex-col gap-6">
                <header className="lg:hidden">
                    <div className="flex items-center justify-between gap-3">
                        <Badge label={quotation.kind} tone="violet" />
                        <p className="text-[13px] text-quiet">
                            Waiting {quotation.waiting}
                        </p>
                    </div>
                    <h2 className="mt-2 text-xl font-semibold">
                        {quotation.heading}
                    </h2>
                    <p>
                        For {quotation.client}
                        {quotation.by && `, by ${quotation.by}`}
                    </p>
                </header>

                {quotation.before && (
                    <Panel
                        title={`What changed from ${quotation.before}`}
                        aside={
                            <span className="hidden lg:block">
                                {viewLetter()}
                            </span>
                        }
                    >
                        <Changes quotation={quotation} />
                    </Panel>
                )}

                <Panel
                    title="Projects in this quotation"
                    aside={
                        !quotation.before && (
                            <span className="hidden lg:block">
                                {viewLetter()}
                            </span>
                        )
                    }
                >
                    {quotation.is_upload && (
                        <p className="border-b border-neutral-200 px-4 py-3 text-quiet lg:px-5">
                            Sales uploaded a finished quotation. Its prices are
                            in the letter.
                        </p>
                    )}
                    <ul className="max-lg:divide-y max-lg:divide-neutral-200 lg:py-2">
                        {quotation.items.map((item, index) => (
                            <li
                                key={index}
                                className="flex items-center gap-3 px-4 py-3 lg:px-5 lg:py-2"
                            >
                                <ProjectPhoto
                                    src={item.photo}
                                    className="size-12"
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">
                                        {item.project}
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        {item.text}
                                    </p>
                                </div>
                                <div className="flex flex-col items-end gap-1.5 lg:flex-row lg:items-center lg:gap-6">
                                    {item.preorder && (
                                        <span className="max-lg:order-last">
                                            <Badge
                                                label="Preorder"
                                                tone="green"
                                            />
                                        </span>
                                    )}
                                    {item.amount && (
                                        <p className="text-right font-semibold lg:min-w-24">
                                            {item.amount}
                                        </p>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Panel>

                <Panel title="Note from Sales" bodyClassName="p-4 lg:p-5">
                    {quotation.revision_reason && (
                        <p className="mb-2 whitespace-pre-line">
                            <strong>Why it was revised:</strong>{' '}
                            {quotation.revision_reason}
                        </p>
                    )}
                    {quotation.note ? (
                        <p className="whitespace-pre-line">{quotation.note}</p>
                    ) : (
                        !quotation.revision_reason && <p>No note.</p>
                    )}
                    <p className="mt-2 text-[13px] text-quiet">
                        {[quotation.by, quotation.sent]
                            .filter(Boolean)
                            .join(', ')}
                        .{' '}
                        {drawings.length === 0
                            ? 'No drawings attached.'
                            : `${drawings.length} ${drawings.length === 1 ? 'drawing' : 'drawings'} attached.`}
                    </p>
                    {drawings.length > 0 && (
                        <div className="mt-3">
                            <FileLinks files={drawings} />
                        </div>
                    )}
                </Panel>
            </div>

            <section
                aria-labelledby="decision"
                className="flex flex-col gap-4 rounded-md border border-neutral-200 p-4 lg:border-neutral-900 lg:p-6 lg:ring-1 lg:ring-neutral-900"
            >
                <h2
                    id="decision"
                    className="text-lg font-semibold tracking-[-0.02em] lg:text-xl"
                >
                    Your decision
                </h2>
                <Details
                    rows={[
                        ...quotation.cost.map((row): [string, string] => [
                            row.label,
                            row.amount,
                        ]),
                        [
                            'Total',
                            <span key="total" className="text-base">
                                {quotation.total}
                            </span>,
                        ],
                    ]}
                />
                <div className="rounded-md bg-neutral-100 p-4">
                    <Details
                        rows={[
                            [quotation.initial.label, quotation.initial.amount],
                            ['Balance', quotation.balance],
                            [
                                'Valid for',
                                `${quotation.valid_days} ${quotation.valid_days === 1 ? 'day' : 'days'}`,
                            ],
                        ]}
                    />
                </div>
                {quotation.effect && (
                    <div className="rounded-md border border-neutral-200 p-4">
                        <h3 className="mb-3 text-sm font-semibold">
                            The client already paid
                        </h3>
                        <Details
                            rows={[
                                ['Paid so far', quotation.effect.paid],
                                [
                                    quotation.effect.label,
                                    quotation.effect.amount,
                                ],
                                ['New balance', quotation.effect.balance],
                            ]}
                        />
                    </div>
                )}
                {viewLetter('lg:hidden')}
                <StaffButton
                    disabled={form.processing}
                    onClick={() => send('approved')}
                    className="max-lg:hidden"
                >
                    Approve {name}
                </StaffButton>
                <Field
                    id="reason"
                    label="Reason, if you return it"
                    error={form.errors.reason}
                >
                    <textarea
                        ref={reason}
                        id="reason"
                        rows={3}
                        maxLength={1000}
                        value={form.data.reason}
                        onChange={(event) => {
                            form.clearErrors('reason');
                            form.setData('reason', event.target.value);
                        }}
                        aria-invalid={!!form.errors.reason}
                        className={cn(inputClass, 'scroll-mt-24')}
                    />
                </Field>
                <StaffButton
                    variant="outline"
                    disabled={form.processing}
                    onClick={giveBack}
                >
                    Return to Sales
                </StaffButton>
                <p className="text-[13px] text-quiet">
                    Approving sends {name} to the client and sets the inquiry to
                    Quoted.
                </p>
            </section>

            <ActionBar>
                <p className="flex items-center justify-between">
                    <span>Total</span>
                    <strong className="text-base font-semibold">
                        {quotation.total}
                    </strong>
                </p>
                <div className="flex gap-2">
                    <StaffButton
                        size="bar"
                        className="flex-1"
                        disabled={form.processing}
                        onClick={() => send('approved')}
                    >
                        Approve {name}
                    </StaffButton>
                    <StaffButton
                        variant="outline"
                        size="bar"
                        className="w-auto"
                        disabled={form.processing}
                        onClick={giveBack}
                    >
                        Return
                    </StaffButton>
                </div>
            </ActionBar>
        </>
    );
}

/** The revision before beside this one: a table, or a list on a phone. */
function Changes({ quotation }: { quotation: ApprovalDetail }) {
    return (
        <>
            <table className="hidden w-full border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'pl-5')}>
                            <span className="sr-only">What changed</span>
                        </th>
                        {[quotation.before, quotation.name, 'Change'].map(
                            (title) => (
                                <th
                                    key={title}
                                    scope="col"
                                    className={cn(
                                        thClass,
                                        'text-right last:pr-5',
                                    )}
                                >
                                    {title}
                                </th>
                            ),
                        )}
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {quotation.changes.map((row, index) => (
                        <tr
                            key={index}
                            className={cn(
                                row.label === 'Total' && 'font-semibold',
                            )}
                        >
                            <th
                                scope="row"
                                className="py-3 pr-3 pl-5 text-left font-[inherit]"
                            >
                                {row.label}
                            </th>
                            <td className="p-3 text-right">{row.old}</td>
                            <td className="p-3 text-right font-semibold">
                                {row.new}
                            </td>
                            <td className="py-3 pr-5 pl-3 text-right">
                                {row.change}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-neutral-200 lg:hidden">
                {quotation.changes.map((row, index) => (
                    <li key={index} className="px-4 py-3">
                        <p className="flex justify-between gap-3 font-semibold">
                            <span className="min-w-0">{row.label}</span>
                            <span className="shrink-0">{row.change}</span>
                        </p>
                        <p className="mt-0.5 text-sm">
                            <span className="text-quiet">{row.old}</span>{' '}
                            <span aria-hidden={true}>→</span>
                            <span className="sr-only">now</span> {row.new}
                        </p>
                    </li>
                ))}
            </ul>
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Approvals', href: approvals() }],
};
