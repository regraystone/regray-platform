import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FileText, Paperclip } from 'lucide-react';
import type { ReactNode } from 'react';
import { FileField } from '@/components/staff/file-field';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    EmptyRow,
    Field,
    inputClass,
    labelClass,
    PageHead,
    Panel,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { approvals } from '@/routes/records';
import { store } from '@/routes/records/approvals';
import type { StatusBadge } from '@/types/marketing';

type Waiting = { reference: string; client: string; what: string };

type Inquiry = {
    reference: string;
    title: string;
    client: string;
    status: StatusBadge;
    photo: string | null;
    sales: string | null;
};

type Option = {
    key: string;
    label: string;
    title: string;
    summary: { label: string; value: string; strong?: boolean }[];
    checks: { title: string; detail: string }[];
    after: string;
    history: string;
    files: { id: number; name: string; size: string; url: string }[];
    since: string | null;
};

type Recorded = {
    key: string;
    date: string;
    what: string;
    client: string;
    proof: { name: string; url: string } | null;
};

type Props = {
    waiting: Waiting[];
    inquiry: Inquiry | null;
    options: Option[];
    recorded: Recorded[];
    now: { date: string; time: string };
};

/** Where a yes given outside the app, by a client with no account, is recorded with its proof. */
export default function Approvals({
    waiting,
    inquiry,
    options,
    recorded,
    now,
}: Props) {
    return (
        <>
            <Head title="Record approval" />
            <PageHead title="Record approval">
                For a client who said yes by phone or on paper. You record their
                decision, and you need proof.
            </PageHead>

            {waiting.length > 1 && (
                <nav
                    aria-label="Waiting to be recorded"
                    className="-mx-4 mt-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mt-0 lg:mb-6 lg:flex-wrap lg:px-0"
                >
                    {waiting.map((row) => (
                        <Link
                            key={row.reference}
                            href={approvals({
                                query: { inquiry: row.reference },
                            })}
                            preserveScroll
                            aria-current={
                                row.reference === inquiry?.reference
                                    ? 'page'
                                    : undefined
                            }
                            className={cn(
                                'flex min-h-11 shrink-0 flex-col justify-center rounded-md border px-3.5 py-2 text-left text-sm',
                                row.reference === inquiry?.reference
                                    ? 'border-neutral-900 bg-neutral-900 text-neutral-50'
                                    : 'border-neutral-300 bg-white hover:bg-neutral-100',
                            )}
                        >
                            <span className="font-semibold">
                                {row.client}, {row.reference}
                            </span>
                            <span className="text-[13px] opacity-80">
                                {row.what}
                            </span>
                        </Link>
                    ))}
                </nav>
            )}

            {inquiry && options.length > 0 ? (
                <RecordForm
                    // A new form for each inquiry.
                    key={inquiry.reference}
                    inquiry={inquiry}
                    options={options}
                    now={now}
                    waiting={waiting.length}
                    recorded={<RecordedBefore recorded={recorded} />}
                />
            ) : (
                <div className="mt-6 flex flex-col gap-6 lg:mt-0">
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

function RecordForm({
    inquiry,
    options,
    now,
    waiting,
    recorded,
}: {
    inquiry: Inquiry;
    options: Option[];
    now: Props['now'];
    waiting: number;
    /** Under the form on a wide screen, and last on a phone. */
    recorded: ReactNode;
}) {
    const { auth } = usePage().props;
    const form = useForm<{
        item: string;
        date: string;
        time: string;
        proof: File | null;
        checks: string[];
    }>({
        item: options[0].key,
        date: now.date,
        time: now.time,
        proof: null,
        checks: [],
    });
    const { data, setData, errors } = form;
    const option = options.find((one) => one.key === data.item) ?? options[0];
    const isReady = !!data.proof && data.checks.length === option.checks.length;
    const at = when(data.date, data.time);

    const submit = () =>
        form.submit(store(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });

    return (
        <div className="mt-6 grid gap-6 pb-28 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start lg:pb-0">
            <div className="flex min-w-0 flex-col gap-6">
                <Panel
                    boxed
                    title={`${inquiry.client}, ${inquiry.reference}`}
                    bodyClassName="flex flex-col gap-5 p-4 lg:p-5"
                >
                    <div className="flex items-center gap-4">
                        {inquiry.photo ? (
                            <img
                                src={inquiry.photo}
                                alt=""
                                className="size-[72px] shrink-0 rounded-md object-cover"
                            />
                        ) : (
                            <span
                                aria-hidden={true}
                                className="size-[72px] shrink-0 rounded-md bg-neutral-100"
                            />
                        )}
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold">{inquiry.title}</p>
                            <p className="text-[13px] text-quiet">
                                This client has no account.
                                {inquiry.sales && ` Sales: ${inquiry.sales}.`}
                            </p>
                        </div>
                        <Badge {...inquiry.status} />
                    </div>

                    <Field
                        id="item"
                        label="What did they approve?"
                        error={errors.item}
                    >
                        <Select
                            id="item"
                            value={data.item}
                            onChange={(event) => {
                                setData((old) => ({
                                    ...old,
                                    item: event.target.value,
                                    checks: [],
                                }));
                            }}
                        >
                            {options.map((one) => (
                                <option key={one.key} value={one.key}>
                                    {one.label}
                                </option>
                            ))}
                        </Select>
                    </Field>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="date"
                            label="Date they said yes"
                            error={errors.date}
                        >
                            <input
                                id="date"
                                type="date"
                                required
                                min={option.since ?? undefined}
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

                    {option.files.length > 0 && (
                        <div className="flex flex-col gap-1.5">
                            <p className={labelClass}>Compare it with</p>
                            <ul className="flex flex-wrap gap-2">
                                {option.files.map((file) => (
                                    <li key={file.id}>
                                        <a
                                            href={file.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="flex min-h-11 items-center gap-2 rounded-md border border-neutral-300 px-3 text-sm hover:bg-neutral-100"
                                        >
                                            <FileText
                                                aria-hidden={true}
                                                className="size-4 shrink-0"
                                            />
                                            {file.name}
                                            <span className="text-quiet">
                                                {file.size}
                                            </span>
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <fieldset>
                        <legend className="sr-only">What you compared</legend>
                        <ul className="divide-y divide-dashed divide-neutral-200 border-y border-dashed border-neutral-200">
                            {option.checks.map((line, index) => {
                                const key = String(index);

                                return (
                                    <li
                                        key={`${option.key}-${key}`}
                                        className="flex items-start gap-3 py-3.5"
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
                                            className="cursor-pointer"
                                        >
                                            <span className="block text-[15px] font-semibold lg:text-sm">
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
                        {errors.checks && (
                            <p
                                role="alert"
                                className="mt-2 text-[13px] font-medium text-red-700"
                            >
                                {errors.checks}
                            </p>
                        )}
                    </fieldset>
                </Panel>

                <div className="hidden lg:block">{recorded}</div>
            </div>

            <div className="flex flex-col gap-6">
                <section
                    aria-labelledby="ready"
                    className="flex flex-col gap-4 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900 lg:p-6"
                >
                    <h2
                        id="ready"
                        className="text-xl font-semibold tracking-[-0.02em]"
                    >
                        {isReady ? 'Ready to record' : 'Record the approval'}
                    </h2>
                    <dl className="divide-y divide-dashed divide-neutral-200 text-sm">
                        {option.summary.map((row) => (
                            <div
                                key={row.label}
                                className="flex items-baseline justify-between gap-3 py-2.5"
                            >
                                <dt className="text-quiet">{row.label}</dt>
                                <dd
                                    className={cn(
                                        'text-right font-semibold',
                                        row.strong && 'text-base font-bold',
                                    )}
                                >
                                    {row.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <StaffButton
                        className="hidden lg:inline-flex"
                        disabled={!isReady || form.processing}
                        onClick={submit}
                    >
                        Record approval
                    </StaffButton>
                    <p className="text-[13px] text-quiet">
                        {isReady
                            ? option.after
                            : 'Attach the proof and tick both lines to continue.'}
                    </p>
                </section>

                <Panel
                    boxed
                    title="What the history will show"
                    bodyClassName="p-5 text-sm"
                >
                    {option.history}
                    {at && `, ${at}`}. Recorded by {auth.user.name}, with the
                    proof{data.proof ? ` ${data.proof.name}` : ''}.
                </Panel>

                <Panel
                    boxed
                    title={
                        waiting === 1
                            ? 'Only one waiting'
                            : `${waiting} waiting`
                    }
                    bodyClassName="p-5 text-sm"
                >
                    A quotation or site visit of a client with no account waits
                    here until you record their answer.
                </Panel>

                <div className="lg:hidden">{recorded}</div>
            </div>

            <ActionBar>
                <StaffButton
                    size="bar"
                    disabled={!isReady || form.processing}
                    onClick={submit}
                >
                    Record approval
                </StaffButton>
            </ActionBar>
        </div>
    );
}

function RecordedBefore({ recorded }: { recorded: Recorded[] }) {
    return (
        <Panel boxed title="Recorded before">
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
