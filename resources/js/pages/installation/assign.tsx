import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { Crown, FileText, TriangleAlert, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { ReasonDialog } from '@/components/staff/reason-dialog';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    captionClass,
    dialogClass,
    dialogTitleClass,
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { assignments, materials } from '@/routes/installation';
import {
    assign,
    lead,
    remove,
    replace,
    show,
} from '@/routes/installation/assignments';
import type {
    AssignedInstaller,
    InstallationOrder,
    InstallationProject,
    InstallerChoice,
} from '@/types/installation';

type Props = {
    order: InstallationOrder;
    installers: InstallerChoice[];
    inquiry_url: string;
};

/** Picks the installers for each project of one order, and names a lead for each. */
export default function Assign({ order, installers, inquiry_url }: Props) {
    const { reference } = order;
    const canChange = order.locked === null;
    const ready = order.projects.every(
        (project) => project.installers.length > 0,
    );

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Assignments', href: assignments() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    const next = (
        <Link
            href={materials(reference)}
            aria-disabled={!ready}
            className={staffButton({
                variant: order.listed ? 'outline' : 'solid',
                size: 'bar',
            })}
        >
            {order.listed ? 'Open materials list' : 'Next: materials list'}
        </Link>
    );

    return (
        <>
            <Head title={`Assign installers, ${reference}`} />
            <PageHead
                title="Assign installers"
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
                {order.target_date &&
                    ` Target completion ${order.target_date}.`}
            </PageHead>
            <Link
                href={inquiry_url}
                className="mt-2 inline-block text-sm font-semibold underline underline-offset-4 lg:hidden"
            >
                Open inquiry
            </Link>

            {(order.locked || order.listed) && (
                <p className="mt-4 flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:mt-0 lg:mb-6 lg:px-5">
                    <TriangleAlert
                        aria-hidden={true}
                        className="mt-0.5 size-5 shrink-0"
                    />
                    <span>
                        {order.locked ??
                            'The materials list is with Supply Operations. Replacing or taking off an installer now needs a reason, and the old assignment stays on the project.'}
                    </span>
                </p>
            )}

            <div className="mt-6 grid gap-6 pb-28 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start lg:pb-0">
                <div className="flex min-w-0 flex-col gap-6">
                    {order.projects.length === 0 ? (
                        <div className="rounded-md border border-neutral-200">
                            <EmptyRow>
                                No project of this order is installed on site.
                            </EmptyRow>
                        </div>
                    ) : (
                        order.projects.map((project) => (
                            <ProjectCard
                                key={project.id}
                                reference={reference}
                                project={project}
                                choices={installers}
                                canChange={canChange}
                                listed={order.listed}
                            />
                        ))
                    )}
                </div>

                <div className="flex flex-col gap-6">
                    <Panel
                        boxed
                        title={
                            order.target_date
                                ? 'Who is free around the target date'
                                : 'Installers'
                        }
                        aside={order.target_date ?? undefined}
                        bodyClassName="divide-y divide-neutral-200"
                    >
                        {installers.length === 0 ? (
                            <EmptyRow>
                                No installers yet. Add them on the Installers
                                page.
                            </EmptyRow>
                        ) : (
                            installers.map((installer) => (
                                <div
                                    key={installer.id}
                                    className="flex flex-col gap-1 px-5 py-3"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="font-semibold">
                                            {installer.name}
                                        </span>
                                        <Badge {...installer.free} />
                                    </div>
                                    {installer.bookings.map((booking) => (
                                        <span
                                            key={`${booking.reference}-${booking.project}`}
                                            className="text-[13px] text-quiet"
                                        >
                                            {booking.reference},{' '}
                                            {booking.project}, {booking.when}
                                        </span>
                                    ))}
                                </div>
                            ))
                        )}
                        <p className="px-5 py-3 text-[13px] text-quiet">
                            The Project Coordinator sets the exact dates later,
                            after the materials are released.
                        </p>
                    </Panel>

                    {order.job_order?.file && (
                        <Panel
                            boxed
                            title={`Job order ${order.job_order.number}`}
                            bodyClassName="p-5"
                        >
                            <a
                                href={order.job_order.file.url}
                                target="_blank"
                                rel="noreferrer"
                                className="flex items-center gap-3 rounded-md border border-neutral-200 p-3"
                            >
                                <FileText
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-semibold">
                                        {order.job_order.file.name}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {order.job_order.file.size}
                                    </span>
                                </span>
                            </a>
                        </Panel>
                    )}

                    <section
                        aria-labelledby="next"
                        className="hidden flex-col gap-3 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900 lg:flex"
                    >
                        <h2 id="next" className="font-semibold">
                            {order.listed
                                ? 'Materials list'
                                : 'Next: materials list'}
                        </h2>
                        <p className="text-sm">
                            {order.listed
                                ? 'You can still add supplies the installers need.'
                                : ready
                                  ? 'Next, type in the materials the installers need.'
                                  : 'Assign installers to every project first.'}
                        </p>
                        {next}
                    </section>
                </div>
            </div>

            <ActionBar>{next}</ActionBar>
        </>
    );
}

/** A project, its installers and lead, and who came off it. */
function ProjectCard({
    reference,
    project,
    choices,
    canChange,
    listed,
}: {
    reference: string;
    project: InstallationProject;
    choices: InstallerChoice[];
    canChange: boolean;
    listed: boolean;
}) {
    const taken = new Set(project.installers.map((one) => one.installer_id));
    const free = choices.filter((choice) => !taken.has(choice.id));
    const form = useForm({
        project_id: project.id,
        installer_id: '',
        lead: false,
    });
    const id = `installer-${project.id}`;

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
                    <p className="truncate text-[13px] text-quiet">
                        {[
                            project.service,
                            ...project.lines.map(
                                (line) => `${line.name}, ${line.quantity}`,
                            ),
                        ].join(' · ')}
                    </p>
                </div>
            </header>

            <ul className="divide-y divide-neutral-200">
                {project.installers.length === 0 && (
                    <li className="px-4 py-4 text-sm text-quiet lg:px-5">
                        No installers yet.
                    </li>
                )}
                {project.installers.map((one) => (
                    <InstallerRow
                        key={one.id}
                        reference={reference}
                        project={project}
                        one={one}
                        free={free}
                        canChange={canChange}
                        listed={listed}
                    />
                ))}
            </ul>

            {canChange && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(assign(reference), {
                            preserveScroll: true,
                            onSuccess: () => form.reset('installer_id', 'lead'),
                        });
                    }}
                    className="flex flex-col gap-3 border-t border-neutral-200 p-4 lg:flex-row lg:items-end lg:px-5"
                >
                    <Field
                        id={id}
                        label="Add an installer"
                        error={form.errors.installer_id}
                        className="flex-1"
                    >
                        <Select
                            id={id}
                            value={form.data.installer_id}
                            onChange={(event) =>
                                form.setData('installer_id', event.target.value)
                            }
                            aria-invalid={!!form.errors.installer_id}
                        >
                            <option value="">Choose an installer</option>
                            {free.map((choice) => (
                                <option key={choice.id} value={choice.id}>
                                    {choice.name}, {choice.free.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    {project.installers.length > 0 && (
                        <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.lead}
                                onChange={(event) =>
                                    form.setData('lead', event.target.checked)
                                }
                                className="size-4 accent-neutral-900"
                            />
                            Make them the lead
                        </label>
                    )}
                    <StaffButton
                        type="submit"
                        variant="outline"
                        disabled={
                            form.processing || form.data.installer_id === ''
                        }
                    >
                        Add
                    </StaffButton>
                </form>
            )}

            {project.past.length > 0 && (
                <div className="border-t border-neutral-200 px-4 py-3 lg:px-5">
                    <h3 className={captionClass}>Taken off</h3>
                    <ul className="mt-1 flex flex-col gap-1 text-[13px] text-quiet">
                        {project.past.map((past, index) => (
                            <li key={index}>
                                <span className="font-semibold text-neutral-950">
                                    {past.name}
                                </span>
                                {past.when && `, ${past.when}`}
                                {past.reason && `: ${past.reason}`}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

function InstallerRow({
    reference,
    project,
    one,
    free,
    canChange,
    listed,
}: {
    reference: string;
    project: InstallationProject;
    one: AssignedInstaller;
    free: InstallerChoice[];
    canChange: boolean;
    listed: boolean;
}) {
    const [replacing, setReplacing] = useState(false);
    const [removing, setRemoving] = useState(false);
    const args = { inquiry: reference, assignment: one.id };

    return (
        <li className="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3 lg:px-5">
            <div className="w-full min-w-0 lg:w-auto lg:flex-1">
                <p className="flex flex-wrap items-center gap-2 font-semibold">
                    {one.name}
                    {one.lead && <Badge label="Lead" tone="violet" />}
                    {one.change_asked && (
                        <Badge label="Reassign asked" tone="rose" />
                    )}
                </p>
                <p className="text-[13px] text-quiet">
                    {[one.phone, one.dates].filter(Boolean).join(', ') ||
                        'No phone'}
                </p>
                {one.change_asked && (
                    <p className="mt-1 text-[13px] text-rose-800">
                        {one.change_asked.by} asked on {one.change_asked.when}{' '}
                        for someone else: {one.change_asked.reason} Replace them
                        to answer it.
                    </p>
                )}
            </div>
            {canChange && (
                <div className="flex flex-wrap gap-2">
                    {!one.lead && (
                        <StaffButton
                            variant="outline"
                            size="tap"
                            onClick={() =>
                                router.post(
                                    lead(args),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <Crown aria-hidden={true} className="size-4" />
                            Make lead
                        </StaffButton>
                    )}
                    {listed && (
                        <StaffButton
                            variant="outline"
                            size="tap"
                            onClick={() => setReplacing(true)}
                        >
                            Replace
                        </StaffButton>
                    )}
                    <StaffButton
                        variant="outline"
                        size="tap"
                        aria-label={`Take ${one.name} off ${project.name}`}
                        onClick={() =>
                            listed
                                ? setRemoving(true)
                                : router.post(
                                      remove(args),
                                      {},
                                      { preserveScroll: true },
                                  )
                        }
                    >
                        <X aria-hidden={true} className="size-4" />
                        <span className="lg:sr-only">Take off</span>
                    </StaffButton>
                </div>
            )}
            {listed && (
                <>
                    <ReasonDialog
                        open={removing}
                        onOpenChange={setRemoving}
                        title={`Take ${one.name} off ${project.name}?`}
                        description="Their assignment stays on the project, with your reason."
                        label="Reason"
                        confirm="Take off"
                        action={remove(args)}
                    />
                    <ReplaceDialog
                        open={replacing}
                        onOpenChange={setReplacing}
                        reference={reference}
                        project={project}
                        one={one}
                        free={free}
                    />
                </>
            )}
        </li>
    );
}

/** Gives an installer's place to another, with a reason. */
function ReplaceDialog({
    open,
    onOpenChange,
    reference,
    project,
    one,
    free,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reference: string;
    project: InstallationProject;
    one: AssignedInstaller;
    free: InstallerChoice[];
}) {
    const form = useForm({ installer_id: '', reason: '' });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    Replace {one.name}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    On {project.name}.{' '}
                    {one.lead && 'The new installer leads it. '}
                    {one.name}’s assignment stays on the project, with your
                    reason.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        event.stopPropagation();
                        form.submit(
                            replace({ inquiry: reference, assignment: one.id }),
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    onOpenChange(false);
                                    form.reset();
                                },
                            },
                        );
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field
                        id={`replace-${one.id}`}
                        label="Who takes their place"
                        error={form.errors.installer_id}
                    >
                        <Select
                            id={`replace-${one.id}`}
                            value={form.data.installer_id}
                            onChange={(event) =>
                                form.setData('installer_id', event.target.value)
                            }
                            aria-invalid={!!form.errors.installer_id}
                        >
                            <option value="">Choose an installer</option>
                            {free.map((choice) => (
                                <option key={choice.id} value={choice.id}>
                                    {choice.name}, {choice.free.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field
                        id={`replace-reason-${one.id}`}
                        label="Reason"
                        error={form.errors.reason}
                    >
                        <textarea
                            id={`replace-reason-${one.id}`}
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
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton
                            type="submit"
                            disabled={form.processing}
                            className={cn(
                                form.processing && 'pointer-events-none',
                            )}
                        >
                            Replace
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
