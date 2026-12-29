import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import { FileText, Paperclip } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    decisionBox,
    decisionGrid,
    DialogButtons,
    NextInLine,
    NextWaiting,
    Rows,
    sheetClass,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { FileField } from '@/components/staff/file-field';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    ActionBar,
    Badge,
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    FieldError,
    inputClass,
    labelClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { approvals } from '@/routes/records';
import { store } from '@/routes/records/approvals';
import type { WaitingItem } from '@/types/marketing';
import type { OpenAnswer } from '@/types/records';

type Recorded = {
    key: string;
    date: string;
    what: string;
    client: string;
    proof: { name: string; url: string } | null;
};

type Props = {
    waiting: WaitingItem[];
    open: OpenAnswer | null;
    recorded: Recorded[];
    now: { date: string; time: string };
};

/** Where a yes given outside the app, by a client with no account, is recorded with its proof. */
export default function Approvals({ waiting, open, recorded, now }: Props) {
    const reference = open?.reference;
    const url = open?.url;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Record approval', href: approvals() },
                ...(reference && url ? [{ title: reference, href: url }] : []),
            ],
        });
    }, [reference, url]);

    return (
        <>
            <Head title="Record approval" />
            <PageHead
                title="Record approval"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting
                        items={waiting}
                        url={url}
                        label="Next approval"
                    />
                }
                keepAction
            >
                <span className="max-lg:hidden">
                    For a client who said yes by phone or on paper. You record
                    their decision, and you need proof.
                </span>
            </PageHead>

            {open ? (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={url} />
                    <Answer
                        // A new form for each answer.
                        key={open.key}
                        answer={open}
                        now={now}
                        next={
                            <NextInLine
                                items={waiting}
                                url={url}
                                className="max-lg:order-5"
                            />
                        }
                        recorded={<RecordedBefore recorded={recorded} />}
                    />
                </div>
            ) : (
                <div className="flex flex-col gap-6">
                    <div className="rounded-md border border-neutral-200">
                        <EmptyRow>
                            Nothing waits to be recorded. A quotation or site
                            visit of a client with no account appears here while
                            it waits for their answer.
                        </EmptyRow>
                    </div>
                    <RecordedBefore recorded={recorded} />
                </div>
            )}
        </>
    );
}

/** One answer: what the proof has to match, and the window that records it. */
function Answer({
    answer,
    now,
    next,
    recorded,
}: {
    answer: OpenAnswer;
    now: Props['now'];
    /** On a phone, above what was recorded before. */
    next: ReactNode;
    recorded: ReactNode;
}) {
    const { auth } = usePage().props;
    const { project, total } = answer;
    const [isAsking, setIsAsking] = useState(false);
    const form = useForm<{
        item: string;
        date: string;
        time: string;
        proof: File | null;
        checks: string[];
        decision: 'approved' | 'another_date';
        reason: string;
    }>({
        item: answer.key,
        date: now.date,
        time: now.time,
        proof: null,
        checks: [],
        decision: 'approved',
        reason: '',
    });
    const { data, setData, errors } = form;
    const another = data.decision === 'another_date' ? answer.another : null;
    const words = another ?? answer;
    const action = answer.another ? 'Record their answer' : 'Record approval';
    const isReady =
        !!data.proof &&
        data.checks.length === answer.checks.length &&
        (!another || !!data.reason.trim());
    const at = when(data.date, data.time);

    const letter = answer.letter && (
        <a
            href={answer.letter}
            target="_blank"
            rel="noopener noreferrer"
            className={staffButton({
                variant: 'outline',
                size: 'tap',
                className: 'shrink-0',
            })}
        >
            <FileText aria-hidden={true} className="size-4" />
            View quotation
        </a>
    );

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5 max-lg:contents">
                <section
                    aria-labelledby="answer-title"
                    className="flex flex-col items-start justify-between gap-4 border-b border-neutral-200 pb-5 max-lg:order-1 lg:flex-row"
                >
                    <div className="min-w-0 flex-1">
                        <Badge label={answer.kind} tone="violet" />
                        <h2
                            id="answer-title"
                            className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] lg:text-[22px]"
                        >
                            {answer.title}
                        </h2>
                        <p className="mt-0.5 text-sm text-quiet">
                            For {answer.client}
                            {answer.by && ` · by ${answer.by}`}
                            {answer.sent && (
                                <span className="max-lg:hidden">
                                    {' '}
                                    · {answer.sent}
                                </span>
                            )}
                            {answer.waiting && ` · waiting ${answer.waiting}`}
                        </p>
                    </div>
                    {letter}
                </section>

                <Panel
                    boxed
                    title={project.count === 1 ? 'Project' : 'Projects'}
                    aside={`${project.count} ${project.count === 1 ? 'project' : 'projects'}`}
                    className="max-lg:order-3"
                    bodyClassName="flex items-center gap-3.5 px-4 py-3.5 lg:px-5"
                >
                    <ProjectPhoto src={project.photo} className="size-12" />
                    <div className="min-w-0 flex-1">
                        <p className="font-semibold">{project.title}</p>
                        <p className="text-[13px] text-quiet">
                            {!project.has_account &&
                                'This client has no account. '}
                            {project.sales && `Sales: ${project.sales}.`}
                        </p>
                    </div>
                    <Badge {...project.status} />
                </Panel>

                {answer.files.length > 0 && (
                    <Panel
                        boxed
                        title="Compare the proof with"
                        aside={`${answer.files.length} ${answer.files.length === 1 ? 'file' : 'files'}`}
                        className="max-lg:order-4"
                        bodyClassName="p-4 lg:px-5"
                    >
                        <ul className="flex flex-wrap gap-2">
                            {answer.files.map((file) => (
                                <li key={file.id} className="max-w-full">
                                    <a
                                        href={file.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="flex min-h-11 items-center gap-2 rounded-md border border-neutral-300 px-3 text-sm hover:bg-neutral-100"
                                    >
                                        <FileText
                                            aria-hidden={true}
                                            className="size-4 shrink-0"
                                        />
                                        <span className="truncate">
                                            {file.name}
                                        </span>
                                        <span className="shrink-0 text-quiet">
                                            {file.size}
                                        </span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}

                {next}
                {recorded}
            </div>

            <section
                aria-labelledby="their-decision"
                className={cn(decisionBox, 'max-lg:order-2')}
            >
                <div className="max-lg:hidden">
                    <h2 id="their-decision" className={labelClass}>
                        Their decision
                    </h2>
                    <p className="mt-2.5 font-display text-[30px] leading-[1.1] font-semibold tracking-[-0.04em]">
                        {total.value}
                    </p>
                    <p className="mt-0.5 text-[13px] text-quiet">
                        {total.label}
                    </p>
                </div>
                <Rows
                    rows={answer.rows}
                    className="lg:rounded-md lg:bg-neutral-100 lg:px-3.5 lg:py-2"
                />
                <Rows
                    rows={[[total.label, total.value]]}
                    className="-mt-3 lg:hidden"
                />
                <StaffButton
                    size="bar"
                    className="max-lg:hidden"
                    onClick={() => setIsAsking(true)}
                >
                    {action}
                </StaffButton>
                <p className="text-[13px] text-quiet lg:-mt-1">
                    It asks for the date, the proof and your confirmation in a
                    window.
                </p>
            </section>

            <Dialog open={isAsking} onOpenChange={setIsAsking}>
                <DialogContent
                    className={cn(
                        dialogClass,
                        sheetClass,
                        'grid-cols-[minmax(0,1fr)]',
                    )}
                >
                    <DialogTitle className={dialogTitleClass}>
                        {words.question}
                    </DialogTitle>
                    <DialogDescription className="text-sm text-neutral-700">
                        {words.after}
                    </DialogDescription>
                    <FieldError message={errors.item} />
                    {answer.another && (
                        <fieldset>
                            <legend className={labelClass}>Their answer</legend>
                            <div className="mt-1.5 flex flex-col gap-1">
                                {(
                                    [
                                        ['approved', 'They approve the dates'],
                                        [
                                            'another_date',
                                            'They want another date',
                                        ],
                                    ] as const
                                ).map(([value, label]) => (
                                    <label
                                        key={value}
                                        className="flex min-h-11 cursor-pointer items-center gap-3 text-sm"
                                    >
                                        <input
                                            type="radio"
                                            name="decision"
                                            checked={data.decision === value}
                                            onChange={() =>
                                                setData('decision', value)
                                            }
                                            className="size-5 accent-neutral-900"
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    {another && (
                        <Field
                            id="reason"
                            label="Which dates suit them better"
                            error={errors.reason}
                        >
                            <textarea
                                id="reason"
                                required
                                rows={3}
                                maxLength={500}
                                value={data.reason}
                                onChange={(event) =>
                                    setData('reason', event.target.value)
                                }
                                aria-invalid={!!errors.reason}
                                className={inputClass}
                            />
                        </Field>
                    )}
                    <div className="grid grid-cols-2 gap-4">
                        <Field
                            id="date"
                            label={
                                answer.another
                                    ? 'Date they answered'
                                    : 'Date they said yes'
                            }
                            error={errors.date}
                        >
                            <input
                                id="date"
                                type="date"
                                required
                                min={answer.since ?? undefined}
                                max={now.date}
                                value={data.date}
                                onChange={(event) =>
                                    setData('date', event.target.value)
                                }
                                aria-invalid={!!errors.date}
                                className={inputClass}
                            />
                        </Field>
                        <Field id="time" label="Time" error={errors.time}>
                            <input
                                id="time"
                                type="time"
                                required
                                value={data.time}
                                onChange={(event) =>
                                    setData('time', event.target.value)
                                }
                                aria-invalid={!!errors.time}
                                className={inputClass}
                            />
                        </Field>
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <p className={labelClass}>Proof</p>
                        <FileField
                            label="Add the proof"
                            file={data.proof}
                            error={errors.proof}
                            onChange={(file) => {
                                form.clearErrors('proof');
                                setData('proof', file);
                            }}
                        />
                        <p className="text-[13px] text-quiet">
                            A signed copy, a photo of it, or for a phone call a
                            text or email from the client that repeats the
                            decision.
                        </p>
                    </div>

                    <fieldset>
                        <legend className="sr-only">What you compared</legend>
                        <ul className="divide-y divide-dashed divide-neutral-200 border-y border-dashed border-neutral-200">
                            {answer.checks.map((line, index) => {
                                const key = String(index);

                                return (
                                    <li
                                        key={key}
                                        className="flex items-start gap-3 py-3"
                                    >
                                        <input
                                            id={`compare-${key}`}
                                            type="checkbox"
                                            checked={data.checks.includes(key)}
                                            onChange={(event) =>
                                                setData(
                                                    'checks',
                                                    event.target.checked
                                                        ? [...data.checks, key]
                                                        : data.checks.filter(
                                                              (one) =>
                                                                  one !== key,
                                                          ),
                                                )
                                            }
                                            className="mt-0.5 size-5 shrink-0 cursor-pointer accent-neutral-900"
                                        />
                                        <label
                                            htmlFor={`compare-${key}`}
                                            className="cursor-pointer text-sm"
                                        >
                                            <span className="block font-semibold">
                                                {line.title}
                                            </span>
                                            <span className="block text-[13px] text-quiet">
                                                {line.detail}
                                            </span>
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                        <FieldError message={errors.checks} />
                    </fieldset>

                    <div className="rounded-md bg-neutral-100 px-3.5 py-3 text-sm">
                        <p className={labelClass}>What the history will show</p>
                        <p className="mt-1.5 break-words">
                            {words.history}
                            {at && `, ${at}`}. Recorded by {auth.user.name},
                            with the proof
                            {data.proof ? ` ${data.proof.name}` : ''}.
                        </p>
                    </div>

                    <DialogButtons
                        confirm={action}
                        disabled={!isReady || form.processing}
                        onConfirm={() =>
                            form.submit(store(), {
                                preserveScroll: 'errors',
                                onSuccess: () => setIsAsking(false),
                            })
                        }
                        onCancel={() => setIsAsking(false)}
                    />
                </DialogContent>
            </Dialog>

            <ActionBar>
                <p className="flex items-center justify-between">
                    <span>
                        {total.label.startsWith('Total') ? 'Total' : 'Date'}
                    </span>
                    <strong className="text-base font-semibold">
                        {total.value}
                    </strong>
                </p>
                <StaffButton size="bar" onClick={() => setIsAsking(true)}>
                    {action}
                </StaffButton>
            </ActionBar>
        </>
    );
}

function RecordedBefore({ recorded }: { recorded: Recorded[] }) {
    return (
        <Panel boxed title="Recorded before" className="max-lg:order-6">
            {recorded.length === 0 ? (
                <EmptyRow>Nothing recorded yet.</EmptyRow>
            ) : (
                <>
                    <table className="hidden w-full table-fixed border-collapse lg:table">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[16%] pl-5')}
                                >
                                    Date
                                </th>
                                <th scope="col" className={thClass}>
                                    What
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[24%]')}
                                >
                                    Client
                                </th>
                                <th
                                    scope="col"
                                    className={cn(thClass, 'w-[26%] pr-5')}
                                >
                                    Proof
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {recorded.map((row) => (
                                <tr key={row.key}>
                                    <td className="py-3 pr-3 pl-5">
                                        {row.date}
                                    </td>
                                    <td className="p-3 font-semibold">
                                        {row.what}
                                    </td>
                                    <td className="p-3">{row.client}</td>
                                    <td className="py-3 pr-5 pl-3">
                                        <Proof proof={row.proof} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <ul className="divide-y divide-neutral-200 lg:hidden">
                        {recorded.map((row) => (
                            <li key={row.key} className="p-4">
                                <p className="font-semibold">{row.what}</p>
                                <p className="text-[13px] text-quiet">
                                    {row.client}, {row.date}
                                </p>
                                <div className="mt-1">
                                    <Proof proof={row.proof} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Panel>
    );
}

function Proof({ proof }: { proof: Recorded['proof'] }) {
    return proof ? (
        <a
            href={proof.url}
            target="_blank"
            rel="noreferrer"
            className="inline-flex min-h-11 max-w-full items-center gap-2 text-sm underline-offset-4 hover:underline lg:min-h-0"
        >
            <Paperclip aria-hidden={true} className="size-4 shrink-0" />
            <span className="truncate">{proof.name}</span>
        </a>
    ) : (
        <span className="text-quiet">None</span>
    );
}

/** "December 17 at 1:15 PM", as the history will say it. */
function when(date: string, time: string): string | null {
    const at = new Date(`${date}T${time}`);

    return Number.isNaN(at.getTime())
        ? null
        : `${at.toLocaleDateString('en-US', { month: 'long', day: 'numeric' })} at ${at.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}`;
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Record approval', href: approvals() }],
};
