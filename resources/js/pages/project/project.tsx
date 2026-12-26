import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { Image, TriangleAlert, Upload, X } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { Select } from '@/components/staff/select';
import {
    Badge,
    Field,
    FieldError,
    inputClass,
    PageHead,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { projects as projectsPage } from '@/routes/project';
import {
    complete,
    finish,
    show,
    start,
    status as statusRoute,
} from '@/routes/project/projects';
import type { ProgressData, ProgressProject } from '@/types/project';

type Props = {
    project: ProgressData;
    schedule_url: string;
    inquiry_url: string;
};

const MAX_PHOTOS = 10;
const MAX_BYTES = 10 * 1024 * 1024;

/** One order's projects, its status and completing it. */
export default function ProjectPage({
    project,
    schedule_url,
    inquiry_url,
}: Props) {
    const { reference } = project;
    const [completing, setCompleting] = useState(false);

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Projects', href: projectsPage() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    return (
        <>
            <Head title={`${reference}, ${project.title}`} />
            <PageHead
                title={`${reference}, ${project.title}`}
                badge={<Badge {...project.status} />}
                plain
                action={
                    <span className="flex gap-2">
                        <Link
                            href={inquiry_url}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Open inquiry
                        </Link>
                        <Link
                            href={schedule_url}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Schedule
                        </Link>
                    </span>
                }
            >
                For {project.client}.
                {project.target && ` Target completion ${project.target}.`}
                {project.delivery && ` Delivery ${project.delivery}.`}
            </PageHead>
            <span className="mt-2 flex gap-4 lg:hidden">
                <Link
                    href={inquiry_url}
                    className="text-sm font-semibold underline underline-offset-4"
                >
                    Open inquiry
                </Link>
                <Link
                    href={schedule_url}
                    className="text-sm font-semibold underline underline-offset-4"
                >
                    Schedule
                </Link>
            </span>

            {project.locked && !project.completed && (
                <p className="mt-4 flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:mt-0 lg:mb-6 lg:px-5">
                    <TriangleAlert
                        aria-hidden={true}
                        className="mt-0.5 size-5 shrink-0"
                    />
                    <span>
                        {project.locked}{' '}
                        <Link
                            href={schedule_url}
                            className="font-semibold underline underline-offset-4"
                        >
                            Open the schedule
                        </Link>
                    </span>
                </p>
            )}

            <div className="mt-6 grid gap-6 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
                <section
                    aria-labelledby="projects"
                    className="min-w-0 rounded-md border border-neutral-200"
                >
                    <div className="flex min-h-[54px] items-center justify-between gap-3 border-b border-neutral-200 px-5 py-2">
                        <h2 id="projects" className="font-semibold">
                            Projects
                        </h2>
                        <span className="text-[13px] text-quiet">
                            {project.projects.length - project.left} of{' '}
                            {project.projects.length} finished
                        </span>
                    </div>
                    <ul className="divide-y divide-neutral-200 px-5">
                        {project.projects.map((one) => (
                            <ProjectRow
                                key={one.id}
                                one={one}
                                reference={reference}
                            />
                        ))}
                    </ul>
                </section>

                <div className="flex flex-col gap-6">
                    {!project.completed && <StatusBox project={project} />}
                    {!project.completed && (
                        <div className="flex flex-col gap-2 rounded-md border border-neutral-200 p-5">
                            <StaffButton
                                type="button"
                                variant="outline"
                                disabled={!project.can_complete}
                                onClick={() => setCompleting(true)}
                            >
                                Complete the inquiry
                            </StaffButton>
                            <p className="text-[13px] text-quiet">
                                {project.can_complete
                                    ? 'Every project is finished.'
                                    : `You can complete it when ${project.projects.length === 1 ? 'the project is' : project.projects.length === 2 ? 'both projects are' : 'every project is'} finished.`}{' '}
                                Accounting then asks for the balance.
                            </p>
                        </div>
                    )}
                    {project.completed && (
                        <p className="rounded-md border border-green-200 bg-green-50 px-5 py-4 text-sm text-green-900">
                            Completed. Accounting asks the client for any
                            balance.
                        </p>
                    )}
                </div>
            </div>

            <ConfirmDialog
                open={completing}
                title={`Complete ${reference}?`}
                description="Every project is finished. The client, Sales, the owner and Accounting are told, and Accounting asks for any balance. The inquiry can no longer change."
                confirm="Complete"
                tone="solid"
                onConfirm={() =>
                    router.post(
                        complete(reference).url,
                        {},
                        {
                            preserveScroll: true,
                            onFinish: () => setCompleting(false),
                        },
                    )
                }
                onClose={() => setCompleting(false)}
            />
        </>
    );
}

function ProjectRow({
    one,
    reference,
}: {
    one: ProgressProject;
    reference: string;
}) {
    const id = useId();
    const form = useForm<{ photos: File[] }>({ photos: [] });
    const [problem, setProblem] = useState<string | null>(null);
    const errors = form.errors as Record<string, string | undefined>;
    const error =
        problem ??
        errors.photos ??
        Object.entries(errors).find(([key]) => key.startsWith('photos.'))?.[1];
    const ready = form.data.photos.length > 0 || one.photos.length > 0;

    return (
        <li className="flex flex-col gap-4 py-5">
            <div className="flex items-start gap-4">
                <ProjectPhoto src={one.photo} className="size-16" />
                <div className="min-w-0 flex-1">
                    <p className="font-semibold">{one.name}</p>
                    <p className="text-[13px] text-quiet">{one.line}</p>
                </div>
                <span className="flex flex-col items-end gap-2">
                    <Badge {...one.state} />
                    {one.photos.length > 0 && (
                        <span className="flex items-center gap-1.5 text-sm">
                            <Image aria-hidden={true} className="size-4" />
                            {one.photos.length}{' '}
                            {one.photos.length === 1 ? 'photo' : 'photos'}
                        </span>
                    )}
                </span>
            </div>

            {one.photos.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {one.photos.map((photo) => (
                        <li key={photo.id}>
                            <a
                                href={photo.url}
                                target="_blank"
                                rel="noreferrer"
                                className="block"
                            >
                                {photo.is_image ? (
                                    <img
                                        src={photo.url}
                                        alt={photo.name}
                                        loading="lazy"
                                        className="size-20 rounded-md object-cover"
                                    />
                                ) : (
                                    <span className="text-sm underline">
                                        {photo.name}
                                    </span>
                                )}
                            </a>
                        </li>
                    ))}
                </ul>
            )}

            {one.can_start && (
                <StaffButton
                    type="button"
                    variant="outline"
                    className="self-start"
                    onClick={() =>
                        router.post(
                            start({ inquiry: reference, project: one.id }).url,
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Mark as started
                </StaffButton>
            )}

            {one.can_finish && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(
                            finish({ inquiry: reference, project: one.id }).url,
                            {
                                preserveScroll: true,
                                forceFormData: true,
                                onSuccess: () => form.reset(),
                            },
                        );
                    }}
                    className="flex flex-col gap-3"
                >
                    <label
                        htmlFor={id}
                        className="flex cursor-pointer flex-col items-center gap-1 rounded-md border border-dashed border-neutral-400 px-4 py-6 text-center focus-within:ring-2 focus-within:ring-neutral-950"
                    >
                        <Upload aria-hidden={true} className="size-5" />
                        <span className="text-sm font-semibold">
                            Add photos of the finished {one.name.toLowerCase()}
                        </span>
                        <span className="text-[13px] text-quiet">
                            JPG or PNG, up to 10 MB each
                        </span>
                        <input
                            id={id}
                            type="file"
                            multiple
                            accept=".png,.jpg,.jpeg"
                            className="sr-only"
                            onChange={(event) => {
                                const next = [
                                    ...form.data.photos,
                                    ...Array.from(event.target.files ?? []),
                                ];
                                const wrong =
                                    next.length > MAX_PHOTOS
                                        ? `Add up to ${MAX_PHOTOS} photos.`
                                        : next.find(
                                                (file) =>
                                                    !/\.(png|jpe?g)$/i.test(
                                                        file.name,
                                                    ),
                                            )
                                          ? 'Add JPG or PNG photos.'
                                          : next.find(
                                                  (file) =>
                                                      file.size > MAX_BYTES,
                                              )
                                            ? 'Each photo can be up to 10 MB.'
                                            : null;
                                setProblem(wrong);

                                if (!wrong) {
                                    form.setData('photos', next);
                                }

                                event.target.value = '';
                            }}
                        />
                    </label>
                    {form.data.photos.length > 0 && (
                        <ul className="flex flex-col gap-1.5">
                            {form.data.photos.map((file, index) => (
                                <li
                                    key={`${file.name}-${index}`}
                                    className="flex items-center gap-2 rounded-md bg-neutral-100 py-1 pr-1 pl-3 text-sm"
                                >
                                    <Image
                                        aria-hidden={true}
                                        className="size-4 shrink-0"
                                    />
                                    <span className="min-w-0 flex-1 truncate">
                                        {file.name}
                                    </span>
                                    <button
                                        type="button"
                                        aria-label={`Remove ${file.name}`}
                                        onClick={() =>
                                            form.setData(
                                                'photos',
                                                form.data.photos.filter(
                                                    (_, at) => at !== index,
                                                ),
                                            )
                                        }
                                        className="grid size-9 cursor-pointer place-items-center rounded-md hover:bg-neutral-200"
                                    >
                                        <X
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <FieldError message={error} />
                    <StaffButton
                        type="submit"
                        variant="outline"
                        disabled={!ready || form.processing}
                        className="self-start"
                    >
                        Mark as finished
                    </StaffButton>
                    {!ready && (
                        <p className="text-[13px] text-quiet">
                            Add at least one photo first.
                        </p>
                    )}
                </form>
            )}
        </li>
    );
}

function StatusBox({ project }: { project: ProgressData }) {
    const form = useForm({
        status: project.back_to ?? '',
        reason: '',
    });
    const choice = project.choices.find(
        (one) => one.value === form.data.status,
    );

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(statusRoute(project.reference).url, {
                    preserveScroll: true,
                    onSuccess: () => form.reset('reason'),
                });
            }}
            className="flex flex-col gap-4 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900"
        >
            <h2 className="text-xl font-semibold tracking-[-0.02em]">
                Update the status
            </h2>
            <p className="flex items-center gap-2 text-sm text-quiet">
                Now <Badge {...project.status} />
            </p>
            {project.reason && <p className="text-sm">Why: {project.reason}</p>}
            {project.choices.length === 0 ? (
                <p className="text-sm text-quiet">
                    {project.locked ?? 'Nothing to change now.'}
                </p>
            ) : (
                <>
                    <Field
                        id="status"
                        label="New status"
                        error={form.errors.status}
                    >
                        <Select
                            id="status"
                            value={form.data.status}
                            onChange={(event) =>
                                form.setData('status', event.target.value)
                            }
                        >
                            <option value="" disabled>
                                Choose a status
                            </option>
                            {project.choices.map((one) => (
                                <option key={one.value} value={one.value}>
                                    {one.label}
                                    {one.value === project.back_to
                                        ? ' (back to where it was)'
                                        : ''}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field
                        id="status-reason"
                        label={
                            choice?.needs_reason
                                ? 'Reason'
                                : 'Note for the team'
                        }
                        optional={!choice?.needs_reason}
                        error={form.errors.reason}
                        hint={
                            choice?.value === 'delayed'
                                ? 'The client, Sales and the owner see it.'
                                : undefined
                        }
                    >
                        <textarea
                            id="status-reason"
                            rows={3}
                            maxLength={500}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            className={cn(inputClass)}
                        />
                    </Field>
                    <StaffButton
                        type="submit"
                        disabled={
                            form.processing ||
                            form.data.status === '' ||
                            (choice?.needs_reason &&
                                form.data.reason.trim() === '')
                        }
                    >
                        Save status
                    </StaffButton>
                </>
            )}
        </form>
    );
}
