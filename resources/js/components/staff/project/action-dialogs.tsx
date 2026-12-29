import { useForm } from '@inertiajs/react';
import { Upload, X } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import {
    DialogButtons,
    Rows,
    sheetClass,
} from '@/components/staff/decision-parts';
import { Select } from '@/components/staff/select';
import {
    Badge,
    dialogClass,
    dialogTitleClass,
    Field,
    FieldError,
    inputClass,
    stickyBottom,
    stickyTop,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { MB, useUploadLimits } from '@/hooks/use-upload-limits';
import { cn } from '@/lib/utils';
import { shortDay } from '@/lib/working-days';
import { change } from '@/routes/project/installers';
import {
    complete,
    finish,
    start,
    status,
    undoFinish,
    undoStart,
} from '@/routes/project/projects';
import type {
    Booking,
    ProgressData,
    ProgressProject,
    ScheduleInstaller,
} from '@/types/project';

const greyRows = 'rounded-md bg-neutral-100 px-3.5 py-2';

/** A window of this page: its title, what it does, and its two buttons. Render it only while it is open, so it starts fresh. */
export function ActionDialog({
    title,
    description,
    confirm,
    cancel,
    disabled,
    onConfirm,
    onClose,
    className,
    children,
}: {
    title: string;
    description: ReactNode;
    confirm: string;
    cancel?: string;
    disabled: boolean;
    onConfirm: () => void;
    onClose: () => void;
    className?: string;
    children: ReactNode;
}) {
    return (
        <LeaveDialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className={cn(dialogClass, sheetClass, className)}>
                <DialogTitle
                    className={cn(
                        dialogTitleClass,
                        stickyTop,
                        'max-sm:-top-5 max-sm:-mt-5 max-sm:pt-5',
                    )}
                >
                    {title}
                </DialogTitle>
                <DialogDescription className="text-sm break-words text-neutral-700">
                    {description}
                </DialogDescription>
                {children}
                <div className={stickyBottom}>
                    <DialogButtons
                        confirm={confirm}
                        cancel={cancel}
                        disabled={disabled}
                        onConfirm={onConfirm}
                        onCancel={onClose}
                    />
                </div>
            </DialogContent>
        </LeaveDialog>
    );
}

/** Asks the Installation Coordinator to put someone else on the order. */
export function AskInstallerDialog({
    reference,
    installer,
    booking,
    onClose,
}: {
    reference: string;
    installer: ScheduleInstaller;
    booking: Booking;
    onClose: () => void;
}) {
    const form = useForm({ reason: '' });

    return (
        <ActionDialog
            title={`Ask to reassign ${installer.name}?`}
            description={`The Installation Coordinator puts someone else on ${reference}. ${installer.name.split(' ')[0]} is booked on ${booking.reference} from ${shortDay(booking.from)} to ${shortDay(booking.to)}.`}
            confirm="Send the request"
            disabled={form.processing || form.data.reason.trim() === ''}
            onConfirm={() =>
                form.submit(
                    change({ inquiry: reference, assignment: installer.id }),
                    { preserveScroll: true, onSuccess: unlessBlocked(onClose) },
                )
            }
            onClose={onClose}
        >
            <Field id="ask-reason" label="Why" error={form.errors.reason}>
                <textarea
                    id="ask-reason"
                    rows={3}
                    required
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={inputClass}
                />
            </Field>
        </ActionDialog>
    );
}

/** Moves the order to another status. Delayed and On hold need a reason. */
export function StatusDialog({
    progress,
    onSaved,
    onClose,
}: {
    progress: ProgressData;
    onSaved: (status: string) => void;
    onClose: () => void;
}) {
    const { reference, choices, back_to } = progress;
    const form = useForm({ status: back_to ?? '', reason: '' });
    const choice = choices.find((one) => one.value === form.data.status);
    const isRequired = choice?.needs_reason ?? false;

    return (
        <ActionDialog
            title={`Update the status of ${reference}`}
            description="The client, Sales and the owner see the new status."
            confirm="Save status"
            disabled={
                form.processing ||
                !choice ||
                (isRequired && form.data.reason.trim() === '')
            }
            onConfirm={() =>
                form.submit(status(reference), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(() => onSaved(form.data.status)),
                })
            }
            onClose={onClose}
        >
            <p className="flex items-center gap-2 text-sm">
                Status now <Badge {...progress.status} />
            </p>
            <Field
                id="new-status"
                label="New status"
                error={form.errors.status}
            >
                <Select
                    id="new-status"
                    required
                    value={form.data.status}
                    onChange={(event) =>
                        form.setData('status', event.target.value)
                    }
                    aria-invalid={!!form.errors.status}
                >
                    <option value="" disabled>
                        Choose a status
                    </option>
                    {choices.map((one) => (
                        <option key={one.value} value={one.value}>
                            {one.label}
                            {one.value === back_to && ' (back to where it was)'}
                        </option>
                    ))}
                </Select>
            </Field>
            <Field
                id="status-reason"
                label={
                    isRequired
                        ? `Why it is ${choice?.label.toLowerCase()}`
                        : 'Note for the team'
                }
                optional={!isRequired}
                error={form.errors.reason}
                hint={isRequired ? 'Required. Only staff see it.' : undefined}
            >
                <textarea
                    id="status-reason"
                    rows={3}
                    required={isRequired}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={inputClass}
                />
            </Field>
        </ActionDialog>
    );
}

export function StartDialog({
    progress,
    project,
    planned,
    installer,
    onClose,
}: {
    progress: ProgressData;
    project: ProgressProject;
    /** "Dec 28 to Jan 5" */
    planned: string | null;
    /** Null when nobody installs it. */
    installer: string | null;
    onClose: () => void;
}) {
    const { reference, status: now } = progress;
    const form = useForm({});
    const rows: [string, string][] = [
        ...(planned ? [['Planned', planned] as [string, string]] : []),
        ...(installer ? [['Installer', installer] as [string, string]] : []),
    ];

    return (
        <ActionDialog
            title={`Mark ${project.name} as started?`}
            description={`It shows as In progress from today. The order stays ${now.label} until you update its status.`}
            confirm="Mark as started"
            disabled={form.processing}
            onConfirm={() =>
                form.submit(
                    start({ inquiry: reference, project: project.id }),
                    {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                    },
                )
            }
            onClose={onClose}
        >
            {rows.length > 0 && <Rows rows={rows} className={greyRows} />}
        </ActionDialog>
    );
}

/** Marks a project as finished, with photos of the work. */
export function FinishDialog({
    progress,
    project,
    onClose,
}: {
    progress: ProgressData;
    project: ProgressProject;
    onClose: () => void;
}) {
    const id = useId();
    const limits = useUploadLimits();
    const form = useForm<{ photos: File[] }>({ photos: [] });
    const { photos } = form.data;
    const [problem, setProblem] = useState<string | null>(null);
    const errors = form.errors as Record<string, string | undefined>;
    const error =
        problem ??
        errors.photos ??
        Object.entries(errors).find(([key]) => key.startsWith('photos.'))?.[1];

    const add = (files: File[]) => {
        const next = [...photos, ...files];
        const wrong =
            next.length > limits.files
                ? `Add up to ${limits.files} photos.`
                : files.some((file) => !/\.(png|jpe?g)$/i.test(file.name))
                  ? 'Add JPG or PNG photos.'
                  : files.some((file) => file.size > limits.file_mb * MB)
                    ? `Each photo can be up to ${limits.file_mb} MB.`
                    : next.reduce((sum, file) => sum + file.size, 0) >
                        limits.total_mb * MB
                      ? `The photos can be up to ${limits.total_mb} MB together. Take some off, or add smaller ones.`
                      : null;
        setProblem(wrong);

        if (!wrong) {
            form.clearErrors();
            form.setData('photos', next);
        }
    };

    return (
        <ActionDialog
            title={`Mark ${project.name} as finished?`}
            description={`${project.photos.length > 0 ? 'Its photos are kept, and you can add more.' : 'Add photos of the finished work.'}${progress.left === 1 ? ' It is the last project, so you can complete the inquiry after this.' : ''}`}
            confirm="Mark as finished"
            disabled={
                form.processing ||
                (photos.length === 0 && project.photos.length === 0)
            }
            onConfirm={() =>
                form.submit(
                    finish({
                        inquiry: progress.reference,
                        project: project.id,
                    }),
                    {
                        preserveScroll: true,
                        forceFormData: true,
                        onSuccess: unlessBlocked(onClose),
                    },
                )
            }
            onClose={onClose}
        >
            <label
                htmlFor={id}
                className="relative flex cursor-pointer flex-col items-center gap-1 rounded-md border border-dashed border-neutral-400 px-4 py-5 text-center focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2 hover:bg-neutral-50"
            >
                <Upload aria-hidden={true} className="size-5" />
                <span className="text-sm font-semibold">
                    Add photos of the finished {project.name.toLowerCase()}
                </span>
                <span className="text-[13px] text-quiet">
                    JPG or PNG, up to {limits.file_mb} MB each and{' '}
                    {limits.total_mb} MB together
                </span>
                <input
                    id={id}
                    type="file"
                    multiple
                    accept=".png,.jpg,.jpeg"
                    aria-describedby={`${id}-hint`}
                    className="sr-only"
                    onChange={(event) => {
                        add(Array.from(event.target.files ?? []));
                        event.target.value = '';
                    }}
                />
            </label>
            {photos.length > 0 && (
                <ul className="flex flex-col gap-1.5">
                    {photos.map((file, index) => (
                        <li
                            key={`${file.name}-${index}`}
                            className="flex min-h-[52px] items-center gap-2.5 rounded-md bg-neutral-100 px-2 py-1 text-sm"
                        >
                            <img
                                ref={(image) => {
                                    if (!image) {
                                        return;
                                    }

                                    const url = URL.createObjectURL(file);
                                    image.src = url;

                                    return () => URL.revokeObjectURL(url);
                                }}
                                alt=""
                                className="size-11 shrink-0 rounded-md object-cover"
                            />
                            <span className="min-w-0 flex-1 truncate">
                                {file.name}
                            </span>
                            <button
                                type="button"
                                aria-label={`Remove ${file.name}`}
                                onClick={() => {
                                    setProblem(null);
                                    form.clearErrors();
                                    form.setData(
                                        'photos',
                                        photos.filter((_, at) => at !== index),
                                    );
                                }}
                                className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md outline-none hover:bg-neutral-200 focus-visible:ring-2 focus-visible:ring-neutral-950"
                            >
                                <X aria-hidden={true} className="size-4" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <FieldError message={error} />
            <p id={`${id}-hint`} className="-mt-1 text-[13px] text-quiet">
                {project.photos.length > 0
                    ? `${project.photos.length} ${project.photos.length === 1 ? 'photo is' : 'photos are'} already saved. Add up to ${limits.files} more.`
                    : `At least one photo, up to ${limits.files}.`}{' '}
                The client sees them.
            </p>
        </ActionDialog>
    );
}

/** Takes back a start or a finish that was marked by mistake. */
export function UndoDialog({
    reference,
    project,
    onClose,
}: {
    reference: string;
    project: ProgressProject;
    onClose: () => void;
}) {
    const form = useForm({ reason: '' });
    const isFinish = project.can_undo_finish;
    const undo = isFinish ? undoFinish : undoStart;

    return (
        <ActionDialog
            title={`Undo ${isFinish ? 'finished' : 'started'} for ${project.name}?`}
            description={
                isFinish
                    ? 'It is in progress again, and its photos stay.'
                    : 'It is not started again.'
            }
            confirm={isFinish ? 'Undo finished' : 'Undo started'}
            disabled={form.processing || form.data.reason.trim() === ''}
            onConfirm={() =>
                form.submit(undo({ inquiry: reference, project: project.id }), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
            onClose={onClose}
        >
            <Field id="undo-reason" label="Why" error={form.errors.reason}>
                <textarea
                    id="undo-reason"
                    rows={3}
                    required
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    aria-invalid={!!form.errors.reason}
                    className={inputClass}
                />
            </Field>
        </ActionDialog>
    );
}

export function CompleteDialog({
    progress,
    onClose,
}: {
    progress: ProgressData;
    onClose: () => void;
}) {
    const { reference, projects, left } = progress;
    const form = useForm({});

    return (
        <ActionDialog
            title={`Complete ${reference}?`}
            description="The client, Sales, the owner and Accounting are told, and Accounting asks for any balance. The inquiry can no longer change."
            confirm="Complete"
            disabled={form.processing}
            onConfirm={() =>
                form.submit(complete(reference), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
            onClose={onClose}
        >
            <Rows
                rows={[
                    [
                        'Projects finished',
                        `${projects.length - left} of ${projects.length}`,
                    ],
                    ['Goes next to', 'Accounting'],
                ]}
                className={greyRows}
            />
        </ActionDialog>
    );
}
