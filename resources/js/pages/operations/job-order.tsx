import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    FileText,
    ImageIcon,
    MessageSquareText,
    TriangleAlert,
    Upload,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import {
    decisionBox,
    decisionGrid,
    decisionSide,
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
    FieldError,
    inputClass,
    labelClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { jobOrders } from '@/routes/operations';
import { show, store } from '@/routes/operations/job-orders';
import { destroy } from '@/routes/operations/job-orders/file';
import type { WaitingItem } from '@/types/marketing';
import type {
    JobOrderFile,
    JobOrderPage,
    JobOrderProject,
} from '@/types/operations';

type Props = {
    waiting: WaitingItem[];
    job_order: JobOrderPage | null;
    inquiry_url: string | null;
};

type Form = {
    notes: Record<number, string>;
    file: File | null;
};

/** The checked orders that the Operations Coordinator makes job orders for, one at a time. */
export default function JobOrderScreen({
    waiting,
    job_order: order,
    inquiry_url,
}: Props) {
    const name = order?.job_order?.number ?? order?.reference;
    const url = order ? show(order.reference).url : undefined;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Job orders', href: jobOrders() },
                ...(name && url ? [{ title: name, href: url }] : []),
            ],
        });
    }, [name, url]);

    return (
        <>
            <Head title={name ? `Job order ${name}` : 'Job orders'} />
            <PageHead
                title="Job orders"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting items={waiting} url={url} label="Next order" />
                }
                keepAction
            >
                <span className="max-lg:hidden">
                    An order appears here once the Records Coordinator approves
                    it.
                </span>
            </PageHead>

            {order && inquiry_url ? (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={url} />
                    <Order
                        // New notes and a new file for each order, and after a revision.
                        key={`${order.reference} ${order.revision}`}
                        order={order}
                        inquiry_url={inquiry_url}
                    />
                </div>
            ) : (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>No orders wait for a job order.</EmptyRow>
                </div>
            )}

            <NextInLine
                items={waiting}
                url={url}
                className={order ? 'mt-5 mb-14' : undefined}
            />
        </>
    );
}

/** One order: what to prepare, the notes, the file and submitting it. */
function Order({
    order,
    inquiry_url,
}: {
    order: JobOrderPage;
    inquiry_url: string;
}) {
    const { reference, state, blocker, site } = order;
    const number = order.job_order?.number;
    const saved = order.job_order?.file ?? null;
    // A job order that is out changes only when a revision changed the order.
    const isUpdate = state === 'update';
    const canEdit = state !== 'issued';
    const [isAsking, setIsAsking] = useState(false);

    const form = useForm<Form>({
        notes: Object.fromEntries(
            order.projects.flatMap((project) =>
                project.lines.map((line) => [line.id, line.note ?? '']),
            ),
        ),
        file: null,
    });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;

    // An update needs a new file. A draft may have one already.
    const fileName = data.file?.name ?? (isUpdate ? undefined : saved?.name);
    const problem =
        blocker ??
        (fileName
            ? null
            : isUpdate
              ? 'Upload the job order with what changed.'
              : 'Upload the job order file first.');
    const isReady = canEdit && !problem && !processing;
    const submitLabel = isUpdate ? 'Submit update' : 'Submit job order';
    const lines = order.projects.flatMap((project) => project.lines);
    const preorders = lines.filter((line) => line.stock.note).length;
    const materials = `${lines.length}${preorders > 0 ? `, with ${preorders} preorder${preorders === 1 ? '' : 's'}` : ''}`;
    const target = site.target_date ?? 'No target date';

    const hasUnsaved =
        canEdit &&
        (data.file !== null ||
            lines.some(
                (line) =>
                    (data.notes[line.id] ?? '').trim() !== (line.note ?? ''),
            ));

    const save = (submit: boolean) => {
        form.transform((form) => ({ ...form, submit }));
        form.submit(store(reference), {
            preserveScroll: submit ? 'errors' : true,
            onSuccess: () => form.reset('file'),
            // The page shows what is wrong, behind the window.
            onFinish: () => setIsAsking(false),
        });
    };

    const saveDraft = !isUpdate && (
        <StaffButton
            size="bar"
            variant="outline"
            disabled={processing}
            onClick={() => save(false)}
        >
            Save draft
        </StaffButton>
    );

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5 max-lg:contents">
                <section
                    aria-labelledby="order-title"
                    className="flex flex-col items-start justify-between gap-4 border-b border-neutral-200 pb-5 max-lg:order-1 lg:flex-row"
                >
                    <div className="min-w-0 flex-1">
                        <Badge {...order.badge} />
                        <h2
                            id="order-title"
                            className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] lg:text-[22px]"
                        >
                            {reference}, {order.title}
                        </h2>
                        <p className="mt-0.5 text-sm text-quiet">
                            For {order.client}
                            {number
                                ? ` · ${number}`
                                : order.approved_by &&
                                  ` · order approved by ${order.approved_by}`}
                            {order.waiting && ` · waiting ${order.waiting}`}
                        </p>
                    </div>
                    <Link
                        href={inquiry_url}
                        className={staffButton({
                            variant: 'outline',
                            size: 'tap',
                            className: 'shrink-0',
                        })}
                    >
                        <FileText aria-hidden={true} className="size-4" />
                        View inquiry
                    </Link>
                </section>

                {order.note && (
                    <p className="flex items-start gap-3 rounded-md border border-sky-100 bg-sky-50 px-4 py-3 text-sm text-sky-900 max-lg:order-2">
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
                {order.changes.length > 0 && (
                    <div className="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 max-lg:order-2">
                        <TriangleAlert
                            aria-hidden={true}
                            className="mt-0.5 size-5 shrink-0"
                        />
                        <div>
                            <p className="font-semibold">
                                {order.client} approved {order.revision}, which
                                changed what to prepare.
                            </p>
                            <ul className="my-1 list-disc pl-5">
                                {order.changes.map((change) => (
                                    <li key={change}>{change}</li>
                                ))}
                            </ul>
                            <p>
                                Upload the job order with these changes, then{' '}
                                {isUpdate ? 'submit the update' : 'submit it'}.
                            </p>
                        </div>
                    </div>
                )}

                {order.projects.length === 0 ? (
                    <div className="rounded-md border border-neutral-200 max-lg:order-3">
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
                            errors={errors}
                            onNote={(id, note) =>
                                setData('notes', { ...data.notes, [id]: note })
                            }
                        />
                    ))
                )}

                <OrderFiles files={order.files} />
            </div>

            <div
                className={cn(
                    decisionSide,
                    'flex flex-col gap-5 max-lg:contents lg:-m-px lg:p-px',
                )}
            >
                <section
                    aria-labelledby="your-job-order"
                    className={cn(
                        decisionBox,
                        canEdit ? 'max-lg:hidden' : 'max-lg:order-2',
                    )}
                >
                    <div>
                        <h2 id="your-job-order" className={labelClass}>
                            {isUpdate
                                ? 'Your update'
                                : canEdit
                                  ? 'Your job order'
                                  : 'Job order submitted'}
                        </h2>
                        <p className="mt-2.5 font-display text-[30px] leading-[1.1] font-semibold tracking-[-0.04em]">
                            {target}
                        </p>
                        <p className="mt-0.5 text-[13px] text-quiet">
                            {site.target_date
                                ? `Target date, ${site.method.charAt(0).toLowerCase()}${site.method.slice(1)}`
                                : site.method}
                        </p>
                    </div>
                    <Rows
                        rows={
                            isUpdate
                                ? [
                                      ['Job order', number ?? ''],
                                      ['Revision', order.revision ?? ''],
                                      ['Changes', String(order.changes.length)],
                                  ]
                                : [
                                      [
                                          'Projects',
                                          String(order.projects.length),
                                      ],
                                      ['Materials', materials],
                                      ...(canEdit
                                          ? ([
                                                [
                                                    'Job order file',
                                                    fileName
                                                        ? 'Added'
                                                        : 'Not added yet',
                                                ],
                                                [
                                                    'Goes next to',
                                                    order.next.who.replace(
                                                        /^the /,
                                                        '',
                                                    ),
                                                ],
                                            ] as [string, string][])
                                          : []),
                                  ]
                        }
                        className="rounded-md bg-neutral-100 px-3.5 py-2"
                    />
                    {canEdit ? (
                        <>
                            <div className="flex flex-col gap-2">
                                <StaffButton
                                    size="bar"
                                    disabled={!isReady}
                                    onClick={() => setIsAsking(true)}
                                >
                                    {submitLabel}
                                </StaffButton>
                                {saveDraft}
                            </div>
                            <p
                                className={cn(
                                    '-mt-1 text-[13px]',
                                    problem
                                        ? 'font-semibold text-amber-800'
                                        : 'text-quiet',
                                )}
                            >
                                {problem ??
                                    (isUpdate
                                        ? 'The update replaces the job order. The status stays the same.'
                                        : 'It asks you to confirm in a window first.')}
                            </p>
                        </>
                    ) : (
                        <p className="text-sm">
                            {order.job_order?.by} submitted it on{' '}
                            {order.job_order?.issued}. It changes again only if
                            the client approves a revision that changes the
                            order.
                        </p>
                    )}
                </section>

                <Panel
                    boxed
                    title="Job order file"
                    className="max-lg:order-4"
                    bodyClassName="flex flex-col gap-3 p-4 lg:px-5 lg:pb-5"
                >
                    {saved && (
                        <SavedFile
                            file={saved}
                            onRemove={
                                state === 'draft'
                                    ? () =>
                                          router.delete(destroy(reference), {
                                              preserveScroll: true,
                                          })
                                    : undefined
                            }
                        />
                    )}
                    {canEdit && (!saved || isUpdate || data.file) && (
                        <div
                            className={cn(
                                !data.file &&
                                    'flex flex-col items-center gap-1.5 rounded-md border border-dashed border-neutral-400 px-4 py-6 text-center',
                            )}
                        >
                            {!data.file && (
                                <>
                                    <Upload
                                        aria-hidden={true}
                                        className="size-5"
                                    />
                                    <p className="text-sm font-bold">
                                        Upload the job order file
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        Materials, sizes, finishes, cutting
                                        details and site notes
                                    </p>
                                </>
                            )}
                            <FileField
                                label="Choose file"
                                file={data.file}
                                onChange={(file) => setData('file', file)}
                                error={errors.file}
                                className={data.file ? undefined : 'mt-1.5'}
                            />
                        </div>
                    )}
                    <p className="text-[13px] text-quiet">
                        Internal only. The client does not see the job order.
                    </p>
                </Panel>

                <Panel
                    boxed
                    title="Site"
                    className="max-lg:order-5"
                    bodyClassName="px-4 py-2 lg:px-5"
                >
                    <Rows
                        rows={(
                            [
                                ['Address', site.address ?? 'Picked up'],
                                ['Landmark', site.landmark],
                                ['Contact', site.contact],
                                ['How they get it', site.method],
                                ['Target date', site.target_date],
                                ['Preorder arrives', site.preorder],
                            ] as [string, string | null][]
                        ).filter((row): row is [string, string] => !!row[1])}
                    />
                </Panel>
            </div>

            <LeaveWarning when={hasUnsaved} />

            <LeaveDialog open={isAsking} onOpenChange={setIsAsking}>
                <DialogContent className={cn(dialogClass, sheetClass)}>
                    <DialogTitle className={dialogTitleClass}>
                        {isUpdate
                            ? `Submit the update of ${number}?`
                            : `Submit the job order for ${reference}?`}
                    </DialogTitle>
                    <DialogDescription className="text-sm text-neutral-700">
                        After this, the job order changes only if the client
                        approves a revision.
                    </DialogDescription>
                    <Rows
                        rows={[
                            ['Job order file', fileName ?? ''],
                            ['Projects', String(order.projects.length)],
                            ['Materials', materials],
                            ['Target date', target],
                        ]}
                        className="rounded-md bg-neutral-100 px-3.5 py-1.5 [&_dd]:min-w-0 [&_dd]:break-words"
                    />
                    <p className="flex gap-2.5 text-sm">
                        <ArrowRight
                            aria-hidden={true}
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {isUpdate ? (
                            <span>
                                The update replaces the job order for{' '}
                                {order.revision}. The status stays the same.
                            </span>
                        ) : (
                            <span>
                                The inquiry moves to{' '}
                                <strong>{order.next.status}</strong>, for{' '}
                                {order.next.who}.
                            </span>
                        )}
                    </p>
                    <DialogButtons
                        confirm={submitLabel}
                        disabled={!isReady}
                        onConfirm={() => save(true)}
                        onCancel={() => setIsAsking(false)}
                    />
                </DialogContent>
            </LeaveDialog>

            {canEdit && (
                <ActionBar>
                    {problem && (
                        <p className="text-[13px] font-semibold text-amber-800">
                            {problem}
                        </p>
                    )}
                    <StaffButton
                        size="bar"
                        disabled={!isReady}
                        onClick={() => setIsAsking(true)}
                    >
                        {submitLabel}
                    </StaffButton>
                    {saveDraft}
                </ActionBar>
            )}
        </>
    );
}

/** Asks before a link or a closed tab loses what was not saved. */
function LeaveWarning({ when }: { when: boolean }) {
    const [goingTo, setGoingTo] = useState<URL | null>(null);
    const isLeaving = useRef(false);

    useEffect(() => {
        if (!when) {
            return;
        }

        const stopListening = router.on('before', ({ detail: { visit } }) => {
            // Saving, and the page refreshing itself, keep what was typed.
            if (
                isLeaving.current ||
                visit.method !== 'get' ||
                visit.prefetch ||
                visit.preserveState === true
            ) {
                return;
            }

            setGoingTo(visit.url);

            return false;
        });
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => {
            stopListening();
            window.removeEventListener('beforeunload', warn);
        };
    }, [when]);

    return (
        <LeaveDialog
            open={goingTo !== null}
            onOpenChange={(open) => !open && setGoingTo(null)}
        >
            <DialogContent className={cn(dialogClass, sheetClass)}>
                <DialogTitle className={dialogTitleClass}>
                    Leave without saving?
                </DialogTitle>
                <DialogDescription className="text-sm text-neutral-700">
                    The notes or file you added to this job order are not saved.
                    They will be lost.
                </DialogDescription>
                <DialogButtons
                    confirm="Leave without saving"
                    disabled={false}
                    onConfirm={() => {
                        if (goingTo) {
                            isLeaving.current = true;
                            router.visit(goingTo, {
                                // It may not have opened.
                                onFinish: () => (isLeaving.current = false),
                            });
                            setGoingTo(null);
                        }
                    }}
                    onCancel={() => setGoingTo(null)}
                />
            </DialogContent>
        </LeaveDialog>
    );
}

/** The file on the job order. Only a draft can lose it. */
function SavedFile({
    file,
    onRemove,
}: {
    file: JobOrderFile;
    onRemove?: () => void;
}) {
    return (
        <div className="flex items-center gap-3 rounded-md border border-neutral-200 py-1.5 pr-1.5 pl-3.5">
            <FileText aria-hidden={true} className="size-[18px] shrink-0" />
            <a
                href={file.url}
                target="_blank"
                rel="noreferrer"
                className="min-w-0 flex-1 py-1"
            >
                <span className="block truncate text-sm font-semibold underline-offset-4 hover:underline">
                    {file.name}
                </span>
                <span className="block text-[13px] text-quiet">
                    {file.size}, added {file.added}
                </span>
            </a>
            {onRemove && (
                <button
                    type="button"
                    aria-label={`Remove ${file.name}`}
                    onClick={onRemove}
                    className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                >
                    <X aria-hidden={true} className="size-4" />
                </button>
            )}
        </div>
    );
}

/** A project, the lines to prepare for it, and the notes of each. */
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
    return (
        <section
            aria-label={project.name}
            className="divide-y divide-neutral-200 rounded-md border border-neutral-200 max-lg:order-3"
        >
            <header className="flex items-center gap-3 px-4 py-3.5 lg:px-5">
                <ProjectPhoto src={project.photo} className="size-12" />
                <div className="min-w-0">
                    <h3 className="truncate font-sans text-base font-semibold">
                        {project.name}
                    </h3>
                    {project.service && (
                        <p className="truncate text-[13px] text-quiet">
                            {project.service}
                        </p>
                    )}
                </div>
            </header>
            {project.lines.map((line) => {
                const id = `note-${line.id}`;
                const label =
                    project.lines.length === 1
                        ? 'Cutting and site notes'
                        : `Cutting and site notes, ${line.name}`;

                return (
                    <div key={line.id} className="divide-y divide-neutral-200">
                        <div className="flex items-start justify-between gap-4 px-4 py-3.5 lg:px-5">
                            <div className="min-w-0">
                                <p className="text-sm font-semibold">
                                    {line.name}
                                </p>
                                <p className="text-[13px] text-quiet">
                                    {[line.details, line.quantity]
                                        .filter(Boolean)
                                        .join(', ')}
                                </p>
                            </div>
                            <div className="shrink-0 text-right">
                                <Badge
                                    label={line.stock.label}
                                    tone={line.stock.tone}
                                />
                                {line.stock.note && (
                                    <span className="mt-1 block text-[13px] text-quiet">
                                        {line.stock.note}
                                    </span>
                                )}
                            </div>
                        </div>
                        <div className="flex flex-col gap-1.5 px-4 pt-3.5 pb-4 lg:px-5">
                            {canEdit ? (
                                <>
                                    <label htmlFor={id} className={labelClass}>
                                        {label}
                                    </label>
                                    <textarea
                                        id={id}
                                        rows={3}
                                        maxLength={1000}
                                        value={notes[line.id] ?? ''}
                                        placeholder="Optional"
                                        onChange={(event) =>
                                            onNote(line.id, event.target.value)
                                        }
                                        className={cn(inputClass, 'resize-y')}
                                    />
                                    <FieldError
                                        message={errors[`notes.${line.id}`]}
                                    />
                                </>
                            ) : (
                                <>
                                    <p className={labelClass}>{label}</p>
                                    <p className="text-sm whitespace-pre-line">
                                        {line.note ?? 'No notes.'}
                                    </p>
                                </>
                            )}
                        </div>
                    </div>
                );
            })}
        </section>
    );
}

/** What the job order is made from: the approved quotation and what the client sent. */
function OrderFiles({ files }: { files: JobOrderPage['files'] }) {
    return (
        <Panel
            boxed
            title="Files for this order"
            className="max-lg:order-6"
            aside={`${files.length} ${files.length === 1 ? 'file' : 'files'}`}
        >
            {files.length === 0 ? (
                <EmptyRow>This order has no files.</EmptyRow>
            ) : (
                <ul className="divide-y divide-neutral-200">
                    {files.map((file) => {
                        const Icon = file.is_image ? ImageIcon : FileText;

                        return (
                            <li
                                key={file.id}
                                className="flex items-center gap-3.5 px-4 py-3 lg:px-5"
                            >
                                <Icon
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-semibold">
                                        {file.name}
                                    </p>
                                    <p className="text-[13px] text-quiet">
                                        {file.about}, {file.size}
                                    </p>
                                </div>
                                <a
                                    href={file.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-label={`Open ${file.name}`}
                                    className="shrink-0 py-3 text-sm font-semibold underline underline-offset-4"
                                >
                                    Open
                                </a>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Panel>
    );
}

JobOrderScreen.layout = {
    breadcrumbs: [{ title: 'Job orders', href: jobOrders() }],
};
