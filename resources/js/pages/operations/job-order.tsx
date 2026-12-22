import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import {
    FileText,
    MessageSquareText,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { FileField } from '@/components/staff/file-field';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    ActionBar,
    Badge,
    EmptyRow,
    FieldError,
    labelClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { jobOrders } from '@/routes/operations';
import { show, store } from '@/routes/operations/job-orders';
import { destroy } from '@/routes/operations/job-orders/file';
import type { PrivateFile } from '@/types/marketing';
import type { JobOrderPage, JobOrderProject } from '@/types/operations';

type Props = {
    job_order: JobOrderPage;
    inquiry_url: string;
};

type Form = {
    notes: Record<number, string>;
    file: File | null;
};

const textareaClass =
    'block w-full resize-y border border-neutral-300 px-3 py-2 text-base outline-none placeholder:text-quiet focus:border-neutral-950 focus:ring-1 focus:ring-neutral-950 lg:text-sm';

/** The job order of one checked order, which the Operations Coordinator makes and submits. */
export default function JobOrderScreen({
    job_order: order,
    inquiry_url,
}: Props) {
    const { reference, state, blocker } = order;
    const number = order.job_order?.number;
    // A job order that is out changes only when a revision changed the order.
    const canEdit = state === 'new' || state === 'draft' || state === 'update';
    const canSubmit = canEdit && !blocker;
    const isUpdate = state === 'update';

    const form = useForm<Form>({
        notes: Object.fromEntries(
            order.projects.flatMap((project) =>
                project.lines.map((line) => [line.id, line.note ?? '']),
            ),
        ),
        file: null,
    });
    const { data, setData, errors } = form;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Job orders', href: jobOrders() },
                { title: number ?? reference, href: show(reference) },
            ],
        });
    }, [number, reference]);

    const save = (submit: boolean) => {
        form.transform((form) => ({ ...form, submit }));
        form.submit(store(reference), {
            preserveScroll: true,
            onSuccess: () => form.reset('file'),
        });
    };

    const submitLabel = isUpdate ? 'Submit update' : 'Submit job order';
    const title =
        number === undefined ? 'New job order' : `Job order ${number}`;

    return (
        <>
            <Head title={title} />
            <PageHead
                title={title}
                badge={<Badge {...order.status} />}
                plain
                action={
                    <Link
                        href={inquiry_url}
                        className={staffButton({ variant: 'outline' })}
                    >
                        Open inquiry
                    </Link>
                }
            >
                {reference}, {order.title}, for {order.client}.
                {order.approved && ` ${order.approved}`}
            </PageHead>
            <Link
                href={inquiry_url}
                className="mt-2 inline-block text-sm font-semibold underline underline-offset-4 lg:hidden"
            >
                Open inquiry
            </Link>

            <div
                className={cn(
                    'flex flex-col gap-3 lg:mb-6',
                    (order.note || isUpdate) && 'mt-4 lg:mt-0',
                )}
            >
                {order.note && (
                    <p className="flex items-start gap-3 rounded-md border border-sky-100 bg-sky-50 px-4 py-3.5 text-sm text-sky-900 lg:px-5">
                        <MessageSquareText
                            aria-hidden={true}
                            className="mt-0.5 size-5 shrink-0"
                        />
                        <span className="whitespace-pre-line">
                            <strong>Note from the Records Coordinator.</strong>{' '}
                            {order.note}
                        </span>
                    </p>
                )}
                {isUpdate && (
                    <div className="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:px-5">
                        <TriangleAlert
                            aria-hidden={true}
                            className="mt-0.5 size-5 shrink-0"
                        />
                        <div>
                            <p className="font-semibold">
                                {order.client} approved {order.revision}, which
                                changed what to prepare.
                            </p>
                            <ul className="mt-1 list-disc pl-5">
                                {order.changes.map((change) => (
                                    <li key={change}>{change}</li>
                                ))}
                            </ul>
                            <p className="mt-1">
                                Upload the job order with these changes, then
                                submit the update.
                            </p>
                        </div>
                    </div>
                )}
            </div>

            <div className="mt-6 grid gap-6 pb-36 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start lg:pb-0">
                <div className="flex min-w-0 flex-col gap-6">
                    {order.projects.length === 0 ? (
                        <div className="rounded-md border border-neutral-200">
                            <EmptyRow>
                                The approved quotation has no items.
                            </EmptyRow>
                        </div>
                    ) : (
                        order.projects.map((project) => (
                            <ProjectCard
                                key={project.key}
                                project={project}
                                canEdit={canEdit}
                                notes={data.notes}
                                errors={errors as Record<string, string>}
                                onNote={(id, note) =>
                                    setData('notes', {
                                        ...data.notes,
                                        [id]: note,
                                    })
                                }
                            />
                        ))
                    )}
                </div>

                <div className="flex flex-col gap-6">
                    <Panel
                        boxed
                        title="Job order file"
                        bodyClassName="flex flex-col gap-3 p-5"
                    >
                        {order.job_order?.file && (
                            <div className="flex items-center gap-3 rounded-md border border-neutral-200 p-3">
                                <FileText
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <a
                                    href={order.job_order.file.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="min-w-0 flex-1"
                                >
                                    <span className="block truncate text-sm font-semibold underline-offset-4 hover:underline">
                                        {order.job_order.file.name}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {order.job_order.file.size}, uploaded{' '}
                                        {order.job_order.file.added}
                                    </span>
                                </a>
                                {state === 'draft' && (
                                    <button
                                        type="button"
                                        aria-label={`Remove ${order.job_order.file.name}`}
                                        onClick={() =>
                                            router.delete(destroy(reference), {
                                                preserveScroll: true,
                                            })
                                        }
                                        className="grid size-10 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                                    >
                                        <Trash2
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                    </button>
                                )}
                            </div>
                        )}
                        {canEdit && (
                            <FileField
                                label={
                                    order.job_order?.file
                                        ? 'Replace file'
                                        : 'Upload file'
                                }
                                file={data.file}
                                onChange={(file) => setData('file', file)}
                                error={errors.file}
                            />
                        )}
                        <p className="text-[13px] text-quiet">
                            Internal only. The client does not see the job
                            order.
                        </p>
                    </Panel>

                    <Panel boxed title="Site" bodyClassName="px-5 py-2">
                        <dl className="divide-y divide-dashed divide-neutral-200 text-sm">
                            <Row label="Address">
                                {order.site.address ?? 'Picked up'}
                            </Row>
                            {order.site.landmark && (
                                <Row label="Landmark">
                                    {order.site.landmark}
                                </Row>
                            )}
                            {order.site.contact && (
                                <Row label="Contact">{order.site.contact}</Row>
                            )}
                            <Row label="How they get it">
                                {order.site.method}
                            </Row>
                            {order.site.target_date && (
                                <Row label="Target date">
                                    {order.site.target_date}
                                </Row>
                            )}
                            {order.site.preorder && (
                                <Row label="Preorder arrives">
                                    {order.site.preorder}
                                </Row>
                            )}
                        </dl>
                    </Panel>

                    <Drawings drawings={order.drawings} />

                    <section
                        aria-labelledby="submit"
                        className="flex flex-col gap-3 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900"
                    >
                        <h2 id="submit" className="sr-only">
                            {canEdit ? submitLabel : 'Submitted'}
                        </h2>
                        {canEdit ? (
                            <>
                                <p className="text-sm">
                                    {isUpdate
                                        ? `The update replaces the job order for ${order.revision}. The status stays the same.`
                                        : `Submitting moves the inquiry to ${order.next.status}, for ${order.next.who}.`}
                                </p>
                                <div className="hidden flex-col gap-3 lg:flex">
                                    <StaffButton
                                        disabled={!canSubmit || form.processing}
                                        onClick={() => save(true)}
                                    >
                                        {submitLabel}
                                    </StaffButton>
                                    {!isUpdate && (
                                        <StaffButton
                                            variant="outline"
                                            disabled={form.processing}
                                            onClick={() => save(false)}
                                        >
                                            Save draft
                                        </StaffButton>
                                    )}
                                </div>
                                {blocker && (
                                    <p className="text-[13px] font-semibold text-amber-800">
                                        {blocker}
                                    </p>
                                )}
                            </>
                        ) : (
                            <p className="text-sm">
                                {order.job_order?.by} submitted it on{' '}
                                {order.job_order?.issued}. It changes again only
                                if the client approves a revision that changes
                                the order.
                            </p>
                        )}
                    </section>
                </div>
            </div>

            {canEdit && (
                <ActionBar>
                    <StaffButton
                        size="bar"
                        disabled={!canSubmit || form.processing}
                        onClick={() => save(true)}
                    >
                        {submitLabel}
                    </StaffButton>
                    {!isUpdate && (
                        <StaffButton
                            size="bar"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => save(false)}
                        >
                            Save draft
                        </StaffButton>
                    )}
                </ActionBar>
            )}
        </>
    );
}

/** A project, the lines to prepare for it, and their cutting notes. */
function ProjectCard({
    project,
    canEdit,
    notes,
    errors,
    onNote,
}: {
    project: JobOrderProject;
    canEdit: boolean;
    notes: Record<number, string>;
    errors: Record<string, string>;
    onNote: (id: number, note: string) => void;
}) {
    const single = project.lines.length === 1;

    return (
        <section
            aria-label={project.name}
            className="rounded-md border border-neutral-200"
        >
            <header className="flex items-center gap-3 border-b border-neutral-200 bg-neutral-50 px-4 py-3 lg:bg-white lg:px-5 lg:py-4">
                <ProjectPhoto src={project.photo} className="size-10" />
                <div className="min-w-0">
                    <h2 className="truncate font-semibold lg:text-lg">
                        {project.name}
                    </h2>
                    {project.service && (
                        <p className="truncate text-[13px] text-quiet">
                            {project.service}
                        </p>
                    )}
                </div>
            </header>

            <table className="hidden w-full table-fixed border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[34%] pl-5')}>
                            Material
                        </th>
                        <th scope="col" className={thClass}>
                            Details
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'w-[16%] text-right')}
                        >
                            Qty
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[22%] pr-5')}>
                            Stock
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {project.lines.map((line) => (
                        <tr key={line.id}>
                            <td className="py-3 pr-3 pl-5 font-semibold">
                                {line.name}
                            </td>
                            <td className="p-3 text-quiet">
                                {line.details ?? '—'}
                            </td>
                            <td className="p-3 text-right">{line.quantity}</td>
                            <td className="py-3 pr-5 pl-3">
                                <Badge
                                    label={line.stock.label}
                                    tone={line.stock.tone}
                                />
                                {line.stock.note && (
                                    <span className="mt-1 block text-[13px] text-quiet">
                                        {line.stock.note}
                                    </span>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <ul className="divide-y divide-neutral-200 lg:hidden">
                {project.lines.map((line) => (
                    <li
                        key={line.id}
                        className="flex items-start justify-between gap-3 p-4"
                    >
                        <div className="min-w-0">
                            <p className="font-semibold">{line.name}</p>
                            <p className="text-[13px] text-quiet">
                                {[line.details, line.quantity]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                            {line.stock.note && (
                                <p className="text-[13px] text-quiet">
                                    {line.stock.note}
                                </p>
                            )}
                        </div>
                        <Badge
                            label={line.stock.label}
                            tone={line.stock.tone}
                        />
                    </li>
                ))}
            </ul>

            <div className="flex flex-col gap-4 border-t border-neutral-200 p-4 lg:px-5">
                {project.lines.map((line) => {
                    const id = `note-${line.id}`;
                    const label = single
                        ? 'Cutting and site notes'
                        : `Cutting notes, ${line.name}`;

                    return (
                        <div key={line.id} className="flex flex-col gap-1.5">
                            <label htmlFor={id} className={labelClass}>
                                {label}
                            </label>
                            {canEdit ? (
                                <>
                                    <textarea
                                        id={id}
                                        rows={3}
                                        maxLength={1000}
                                        value={notes[line.id] ?? ''}
                                        placeholder="Optional"
                                        onChange={(event) =>
                                            onNote(line.id, event.target.value)
                                        }
                                        className={textareaClass}
                                    />
                                    <FieldError
                                        message={errors[`notes.${line.id}`]}
                                    />
                                </>
                            ) : (
                                <p
                                    id={id}
                                    className="text-sm whitespace-pre-line"
                                >
                                    {line.note ?? 'No notes.'}
                                </p>
                            )}
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

function Drawings({ drawings }: { drawings: PrivateFile[] }) {
    return (
        <Panel boxed title="Approved drawings" bodyClassName="p-2">
            {drawings.length === 0 ? (
                <p className="p-3 text-sm text-quiet">
                    The approved quotation has no drawings.
                </p>
            ) : (
                <ul>
                    {drawings.map((drawing) => (
                        <li key={drawing.id}>
                            <a
                                href={drawing.url}
                                target="_blank"
                                rel="noreferrer"
                                className="flex items-center gap-3 rounded-md p-3 hover:bg-neutral-50"
                            >
                                <FileText
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-semibold">
                                        {drawing.name}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {drawing.size}
                                    </span>
                                </span>
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex justify-between gap-4 py-3">
            <dt className="shrink-0 text-quiet">{label}</dt>
            <dd className="text-right font-semibold">{children}</dd>
        </div>
    );
}
