import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    Check,
    Clock,
    FileText,
    MessageCircleMore,
    Pencil,
    TriangleAlert,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import {
    decisionBox,
    decisionGrid,
    decisionSide,
    NextInLine,
    NextWaiting,
    Rows,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { WindowButtons } from '@/components/staff/installer-windows';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Avatar,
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
    stickyTop,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { assignments } from '@/routes/installation';
import { assign, check, show } from '@/routes/installation/assignments';
import { show as installerPage } from '@/routes/installation/installers';
import { submit } from '@/routes/installation/materials';
import { destroy, store, update } from '@/routes/installation/supplies';
import { inbox } from '@/routes/staff';
import type {
    InstallationOrder,
    InstallationProject,
    InstallationSupply,
    InstallerChoice,
} from '@/types/installation';
import type { Option, WaitingItem } from '@/types/marketing';

type Props = {
    waiting: WaitingItem[];
    order: InstallationOrder | null;
    installers: InstallerChoice[];
    materials: Option[];
    inquiry_url: string | null;
};

/** The orders that wait for an installer and their materials list, one at a time. */
export default function Assignments({
    waiting,
    order,
    installers,
    materials,
    inquiry_url,
}: Props) {
    const reference = order?.reference;
    const url = reference ? show(reference).url : undefined;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Assignments', href: assignments() },
                ...(reference && url ? [{ title: reference, href: url }] : []),
            ],
        });
    }, [reference, url]);

    return (
        <>
            <Head
                title={reference ? `Assignment ${reference}` : 'Assignments'}
            />
            <PageHead
                title="Assignments"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting items={waiting} url={url} label="Next order" />
                }
                keepAction
            >
                <span className="max-lg:hidden">
                    An order appears here once Operations submits its job order.
                </span>
            </PageHead>

            {order && inquiry_url ? (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={url} />
                    <Order
                        key={order.reference}
                        order={order}
                        installers={installers}
                        materials={materials}
                        inquiry_url={inquiry_url}
                    />
                </div>
            ) : (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>No orders wait for an installer.</EmptyRow>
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

/** One order: its installer, what they checked, the materials and submitting the list. */
function Order({
    order,
    installers,
    materials,
    inquiry_url,
}: {
    order: InstallationOrder;
    installers: InstallerChoice[];
    materials: Option[];
    inquiry_url: string;
}) {
    const { reference, installer, projects, site, job_order, listed } = order;
    const [opened, setOpened] = useState<
        | 'installer'
        | 'submit'
        | {
              project: InstallationProject;
              supply?: InstallationSupply;
              isRemoving?: boolean;
          }
        | null
    >(null);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const close = (open: boolean) => !open && setOpened(null);
    const canChange = order.locked === null;
    const canSubmit = canChange && !listed;
    const isReady = order.blocker === null && !isSubmitting;
    const checked = projects.filter((project) => project.checked).length;
    const count = projects.reduce(
        (sum, project) => sum + project.supplies.length,
        0,
    );
    const names = projects.map((project) => project.name);

    const submitButton = (
        <StaffButton
            size="bar"
            disabled={!isReady}
            onClick={() => setOpened('submit')}
        >
            Submit materials list
        </StaffButton>
    );

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5">
                <section
                    aria-labelledby="order-title"
                    className="flex flex-col items-start gap-4 border-b border-neutral-200 pb-5"
                >
                    <div className="min-w-0">
                        <Badge {...order.state} />
                        <h2
                            id="order-title"
                            className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] lg:text-[22px]"
                        >
                            {reference}, {order.title}
                        </h2>
                        <p className="mt-0.5 text-sm text-quiet">
                            For {order.client}
                            {listed
                                ? ` · list submitted ${listed}`
                                : job_order &&
                                  ` · job order ${job_order.number} by ${job_order.by}`}
                            {order.waiting && ` · waiting ${order.waiting}`}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {order.chat_id !== null && (
                            <Link
                                href={inbox({ query: { chat: order.chat_id } })}
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'tap',
                                })}
                            >
                                <MessageCircleMore
                                    aria-hidden={true}
                                    className="size-4"
                                />
                                Open chat
                            </Link>
                        )}
                        <Link
                            href={inquiry_url}
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                            })}
                        >
                            <FileText aria-hidden={true} className="size-4" />
                            View inquiry
                        </Link>
                    </div>
                </section>

                {order.locked ? (
                    <Note icon="warning">{order.locked}</Note>
                ) : listed ? (
                    <Note icon="warning">
                        {checked < projects.length ? (
                            <>
                                <strong>
                                    {installer?.name} has to check again.
                                </strong>{' '}
                                The job order or the installer changed after the
                                list was submitted.
                            </>
                        ) : order.released ? (
                            <>
                                <strong>The materials are released.</strong>{' '}
                                Changing the installer or the materials needs a
                                reason.
                            </>
                        ) : (
                            <>
                                <strong>
                                    The list is with Supply Operations.
                                </strong>{' '}
                                You can still change the installer and the
                                materials until they are released.
                            </>
                        )}
                    </Note>
                ) : (
                    installer &&
                    count === 0 && (
                        <Note icon="clock">
                            <strong>{installer.name} is assigned.</strong> You
                            can leave this order and add the materials later.
                        </Note>
                    )
                )}

                <Panel
                    boxed
                    title="Installer"
                    aside={
                        projects.length === 1
                            ? 'Does the project'
                            : `Does ${projects.length === 2 ? 'both' : `all ${projects.length}`} projects`
                    }
                >
                    <div className="flex flex-wrap items-center gap-3 px-5 py-3.5 text-sm">
                        {installer ? (
                            <>
                                <Avatar
                                    name={installer.name}
                                    className="size-11"
                                />
                                <div className="min-w-0 flex-[1_1_130px]">
                                    <Link
                                        href={installerPage(installer.id)}
                                        className="font-semibold hover:underline"
                                    >
                                        {installer.name}
                                    </Link>
                                    <p className="text-[13px] text-quiet">
                                        {installer.phone}
                                    </p>
                                </div>
                            </>
                        ) : (
                            <p className="min-w-0 flex-[1_1_130px] text-quiet">
                                Nobody yet.
                            </p>
                        )}
                        {canChange && (
                            <StaffButton
                                size="tap"
                                variant={installer ? 'outline' : 'solid'}
                                onClick={() => setOpened('installer')}
                            >
                                {!installer
                                    ? 'Assign installer'
                                    : order.released
                                      ? 'Replace'
                                      : 'Change'}
                            </StaffButton>
                        )}
                    </div>
                    {order.change_asked && (
                        <p className="border-t border-neutral-200 px-5 py-2.5 text-[13px] break-words text-rose-800">
                            {order.change_asked.by} asked for someone else on{' '}
                            {order.change_asked.when}.
                            {canChange && ' Replace them to answer it.'} Reason:{' '}
                            {order.change_asked.reason}
                        </p>
                    )}
                    {order.past.map((past, index) => (
                        <p
                            key={index}
                            className="border-t border-neutral-200 px-5 py-2.5 text-[13px] break-words text-quiet"
                        >
                            <strong className="text-neutral-950">
                                {past.name}
                            </strong>{' '}
                            {installer ? 'was replaced' : 'was taken off'} on{' '}
                            {past.when}. {past.reason}
                        </p>
                    ))}
                </Panel>

                {projects.map((project) => (
                    <ProjectCard
                        key={project.id}
                        order={order}
                        project={project}
                        onMaterial={(supply, isRemoving) =>
                            setOpened({ project, supply, isRemoving })
                        }
                    />
                ))}
            </div>

            <div
                className={cn(
                    decisionSide,
                    'flex min-w-0 flex-col gap-5 lg:-m-px lg:p-px',
                )}
            >
                <section
                    aria-labelledby="your-assignment"
                    className={decisionBox}
                >
                    <div>
                        <h2 id="your-assignment" className={labelClass}>
                            Your assignment
                        </h2>
                        <p className="mt-2.5 font-display text-[30px] leading-[1.1] font-semibold tracking-[-0.04em]">
                            {site.target_date ?? 'No target date'}
                        </p>
                        <p className="mt-0.5 text-[13px] text-quiet">
                            {site.target_date
                                ? 'Target date, installed on site'
                                : 'Installed on site'}
                        </p>
                    </div>
                    <Rows
                        rows={[
                            ['Installer', installer?.name ?? 'Nobody yet'],
                            [
                                'Checked by them',
                                `${checked} of ${projects.length} ${projects.length === 1 ? 'project' : 'projects'}`,
                            ],
                            [
                                'Materials',
                                count === 0 ? 'None yet' : String(count),
                            ],
                            ...(canSubmit
                                ? ([['Goes next to', 'Supply Operations']] as [
                                      string,
                                      string,
                                  ][])
                                : listed && canChange && !order.released
                                  ? ([['With now', 'Supply Operations']] as [
                                        string,
                                        string,
                                    ][])
                                  : []),
                        ]}
                        className="rounded-md bg-neutral-100 px-3.5 py-2"
                    />
                    {canSubmit ? (
                        <div className="flex flex-col gap-2 max-lg:hidden">
                            {submitButton}
                            <p
                                className={cn(
                                    'text-[13px]',
                                    order.blocker
                                        ? 'font-semibold text-amber-800'
                                        : 'text-quiet',
                                )}
                            >
                                {order.blocker ??
                                    'It asks you to confirm in a window first.'}
                            </p>
                        </div>
                    ) : (
                        <p className="text-sm text-quiet">
                            {canChange
                                ? 'Nothing to submit. Changes are saved as you make them.'
                                : 'Nothing to do here now.'}
                        </p>
                    )}
                </section>

                {job_order?.file && (
                    <Panel boxed title="Job order">
                        <div className="flex items-center gap-3.5 px-5 py-3 text-sm">
                            <FileText
                                aria-hidden={true}
                                className="size-5 shrink-0"
                            />
                            <div className="min-w-0 flex-1">
                                <p className="font-semibold break-words">
                                    {job_order.file.name}
                                </p>
                                <p className="text-[13px] text-quiet">
                                    {job_order.number}, {job_order.file.size}
                                </p>
                            </div>
                            <a
                                href={job_order.file.url}
                                target="_blank"
                                rel="noreferrer"
                                aria-label={`Open ${job_order.file.name}`}
                                className="shrink-0 py-3 text-[13px] font-semibold underline underline-offset-4"
                            >
                                Open
                            </a>
                        </div>
                    </Panel>
                )}

                <Panel boxed title="Site" bodyClassName="px-5 py-2">
                    <Rows
                        rows={(
                            [
                                ['Address', site.address],
                                ['Contact', site.contact],
                                ['Target date', site.target_date],
                            ] as [string, string | null][]
                        ).filter((row): row is [string, string] => !!row[1])}
                    />
                </Panel>
            </div>

            {canSubmit && (
                <ActionBar>
                    {order.blocker && (
                        <p className="text-[13px] font-semibold text-amber-800">
                            {order.blocker}
                        </p>
                    )}
                    {submitButton}
                </ActionBar>
            )}

            {opened === 'installer' && (
                <InstallerWindow
                    order={order}
                    choices={installers}
                    onOpenChange={close}
                />
            )}
            {opened !== null && typeof opened === 'object' && (
                <MaterialWindow
                    reference={reference}
                    {...opened}
                    released={order.released}
                    materials={materials}
                    onOpenChange={close}
                />
            )}
            <LeaveDialog open={opened === 'submit'} onOpenChange={close}>
                <DialogContent className={dialogClass}>
                    <DialogTitle className={dialogTitleClass}>
                        Submit the materials list for {reference}?
                    </DialogTitle>
                    <DialogDescription className="text-sm text-quiet">
                        {installer?.name} checked the stone and furniture of{' '}
                        {projects.length === 1
                            ? 'the project'
                            : projects.length === 2
                              ? 'both projects'
                              : `all ${projects.length} projects`}
                        .
                    </DialogDescription>
                    <Rows
                        rows={[
                            ['Installer', installer?.name ?? ''],
                            ['Projects', names.join(', ')],
                            ['Materials', String(count)],
                            [
                                'Target date',
                                site.target_date ?? 'No target date',
                            ],
                        ]}
                        className="rounded-md bg-neutral-100 px-3.5 py-2 [&_dd]:min-w-0 [&_dd]:break-words"
                    />
                    <p className="flex gap-2.5 text-sm">
                        <ArrowRight
                            aria-hidden={true}
                            className="mt-0.5 size-4 shrink-0"
                        />
                        <span>
                            The inquiry moves to{' '}
                            <strong>Preparing materials</strong>, for Supply
                            Operations.
                        </span>
                    </p>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.post(
                                submit(reference),
                                {},
                                {
                                    onStart: () => setIsSubmitting(true),
                                    onFinish: () => {
                                        setIsSubmitting(false);
                                        setOpened(null);
                                    },
                                },
                            );
                        }}
                    >
                        <WindowButtons
                            confirm="Submit materials list"
                            disabled={!isReady}
                            onBack={() => setOpened(null)}
                        />
                    </form>
                </DialogContent>
            </LeaveDialog>
        </>
    );
}

function Note({
    icon,
    children,
}: {
    icon: 'warning' | 'clock';
    children: ReactNode;
}) {
    const Icon = icon === 'warning' ? TriangleAlert : Clock;

    return (
        <p className="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <Icon aria-hidden={true} className="mt-0.5 size-5 shrink-0" />
            <span>{children}</span>
        </p>
    );
}

function ChoiceName({ choice }: { choice: InstallerChoice }) {
    return (
        <span className="min-w-0 flex-1">
            <span className="block font-semibold break-words">
                {choice.name}
            </span>
            {choice.bookings.map((booking) => (
                <span
                    key={booking}
                    className="block text-[13px] break-words text-quiet"
                >
                    {booking}
                </span>
            ))}
        </span>
    );
}

/** A project: the installer's check of its stone and furniture, and the materials it needs. */
function ProjectCard({
    order,
    project,
    onMaterial,
}: {
    order: InstallationOrder;
    project: InstallationProject;
    /** Opens the window to add a material, to change one, or to remove a released one. */
    onMaterial: (supply?: InstallationSupply, isRemoving?: boolean) => void;
}) {
    const { reference, installer } = order;
    const [isSaving, setIsSaving] = useState(false);
    const canChange = order.locked === null;
    const save = {
        preserveScroll: true,
        onStart: () => setIsSaving(true),
        onFinish: () => setIsSaving(false),
    };

    return (
        <section
            aria-label={project.name}
            className="rounded-md border border-neutral-200 text-sm"
        >
            <header className="flex items-center gap-3 border-b border-neutral-200 px-5 py-3.5">
                <ProjectPhoto src={project.photo} className="size-12" />
                <div className="min-w-0">
                    <h3 className="font-sans text-base font-semibold break-words">
                        {project.name}
                    </h3>
                    <p className="text-[13px] text-quiet">{project.service}</p>
                </div>
            </header>
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 border-b border-neutral-200 px-5 py-3">
                <div className="flex min-w-0 flex-col gap-2">
                    {project.lines.map((line, index) => (
                        <div key={index}>
                            <p className="font-semibold break-words">
                                {line.name}
                            </p>
                            <p className="text-[13px] text-quiet">
                                {line.details}
                            </p>
                        </div>
                    ))}
                </div>
                {canChange && installer ? (
                    <label className="flex min-h-11 cursor-pointer items-center gap-2.5">
                        <input
                            type="checkbox"
                            checked={project.checked}
                            disabled={isSaving}
                            onChange={(event) =>
                                router.post(
                                    check(reference),
                                    {
                                        project_id: project.id,
                                        checked: event.target.checked,
                                    },
                                    save,
                                )
                            }
                            className="size-5 shrink-0 accent-neutral-900"
                        />
                        {project.checked_by ?? installer.name} checked it
                    </label>
                ) : (
                    project.checked && (
                        <p className="flex items-center gap-2 text-emerald-800">
                            <Check aria-hidden={true} className="size-4" />
                            {project.checked_by
                                ? `Checked by ${project.checked_by}`
                                : 'Checked'}
                        </p>
                    )
                )}
            </div>
            <div className="flex min-h-12 items-center justify-between gap-3 px-5 pt-0.5">
                <h4 className={labelClass}>Materials needed</h4>
                {canChange && (
                    <button
                        type="button"
                        aria-label={`Add material to ${project.name}`}
                        onClick={() => onMaterial()}
                        className="min-h-11 cursor-pointer text-[13px] font-semibold underline underline-offset-4"
                    >
                        Add material
                    </button>
                )}
            </div>
            {project.supplies.length === 0 ? (
                <p className="px-5 pt-1.5 pb-4 text-quiet">None yet.</p>
            ) : (
                <ul className="pb-2">
                    {project.supplies.map((supply) => (
                        <li
                            key={supply.id}
                            className={cn(
                                'flex min-h-11 items-center justify-between gap-3 pl-5',
                                canChange ? 'pr-3' : 'pr-5',
                            )}
                        >
                            <span className="min-w-0 break-words">
                                {supply.name}
                            </span>
                            <span className="flex items-center gap-2 font-semibold">
                                {supply.quantity}
                                {canChange && (
                                    <>
                                        <button
                                            type="button"
                                            aria-label={`Change ${supply.name}`}
                                            disabled={isSaving}
                                            onClick={() => onMaterial(supply)}
                                            className="grid size-11 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                                        >
                                            <Pencil
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            aria-label={`Remove ${supply.name}`}
                                            disabled={isSaving}
                                            onClick={() =>
                                                order.released
                                                    ? onMaterial(supply, true)
                                                    : router.delete(
                                                          destroy({
                                                              inquiry:
                                                                  reference,
                                                              supply: supply.id,
                                                          }),
                                                          save,
                                                      )
                                            }
                                            className="grid size-11 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                                        >
                                            <X
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </button>
                                    </>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** Picks the installer. After the materials are released, replacing them needs a reason. */
function InstallerWindow({
    order,
    choices,
    onOpenChange,
}: {
    order: InstallationOrder;
    choices: InstallerChoice[];
    onOpenChange: (open: boolean) => void;
}) {
    const { reference, installer, projects, site } = order;
    const isReplacing = installer !== null && order.released;
    const form = useForm({ installer_id: installer?.id ?? null, reason: '' });
    const { data, setData, errors } = form;
    const isSame = data.installer_id === (installer?.id ?? null);

    return (
        <LeaveDialog open onOpenChange={onOpenChange}>
            <DialogContent className={cn(dialogClass, 'sm:max-w-[560px]')}>
                <DialogTitle className={cn(dialogTitleClass, stickyTop)}>
                    {isReplacing
                        ? `Replace ${installer.name}`
                        : `Assign an installer to ${reference}`}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    {isReplacing
                        ? `On ${reference}. The new installer does the whole inquiry.`
                        : `One installer does the whole inquiry: ${projects.map((project) => project.name).join(', ')}.`}
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(assign(reference), {
                            preserveScroll: true,
                            onSuccess: () => onOpenChange(false),
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    <fieldset>
                        <legend className={cn(labelClass, 'mb-2')}>
                            {site.target_day
                                ? `Who is free around ${site.target_day}`
                                : 'Installers'}
                        </legend>
                        {choices.length === 0 ? (
                            <p className="text-sm text-quiet">
                                No active installers. Add one on the Installers
                                page.
                            </p>
                        ) : (
                            <div className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
                                {choices
                                    .filter(
                                        (choice) =>
                                            !isReplacing ||
                                            choice.id !== installer.id,
                                    )
                                    .map((choice) => (
                                        <label
                                            key={choice.id}
                                            className="flex min-h-[52px] cursor-pointer items-center gap-3 px-3.5 py-2 text-sm"
                                        >
                                            <input
                                                type="radio"
                                                name="installer"
                                                checked={
                                                    data.installer_id ===
                                                    choice.id
                                                }
                                                onChange={() =>
                                                    setData(
                                                        'installer_id',
                                                        choice.id,
                                                    )
                                                }
                                                className="size-[18px] shrink-0 accent-neutral-900"
                                            />
                                            <ChoiceName
                                                choice={{
                                                    ...choice,
                                                    bookings: choice.bookings
                                                        .length
                                                        ? choice.bookings
                                                        : ['Nothing booked'],
                                                }}
                                            />
                                            <Badge {...choice.free} />
                                        </label>
                                    ))}
                            </div>
                        )}
                        <FieldError message={errors.installer_id} />
                    </fieldset>
                    {isReplacing ? (
                        <Field
                            id="replace-reason"
                            label="Reason"
                            error={errors.reason}
                        >
                            <textarea
                                id="replace-reason"
                                rows={3}
                                required
                                maxLength={500}
                                value={data.reason}
                                onChange={(event) =>
                                    setData('reason', event.target.value)
                                }
                                aria-invalid={!!errors.reason}
                                className={inputClass}
                            />
                        </Field>
                    ) : (
                        <>
                            <p className="text-sm text-quiet">
                                {installer
                                    ? 'The new installer checks every project again.'
                                    : 'You join the group chat when you assign the installer. You can add the materials later.'}
                            </p>
                            <FieldError message={errors.reason} />
                        </>
                    )}
                    <WindowButtons
                        confirm={
                            isReplacing
                                ? 'Replace installer'
                                : 'Assign installer'
                        }
                        disabled={form.processing || isSame}
                        onBack={() => onOpenChange(false)}
                    />
                </form>
            </DialogContent>
        </LeaveDialog>
    );
}

function MaterialWindow({
    reference,
    project,
    supply,
    isRemoving = false,
    released,
    materials,
    onOpenChange,
}: {
    reference: string;
    project: InstallationProject;
    /** The one to change. Without it, one is added. */
    supply?: InstallationSupply;
    isRemoving?: boolean;
    /** Once released, any change needs a reason. */
    released: boolean;
    materials: Option[];
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        project_id: project.id,
        product_id: supply?.product_id ?? '',
        quantity: supply?.quantity ?? '',
        reason: '',
    });

    return (
        <LeaveDialog open onOpenChange={onOpenChange}>
            <DialogContent className={cn(dialogClass, 'sm:max-w-[560px]')}>
                <DialogTitle className={dialogTitleClass}>
                    {supply
                        ? `${isRemoving ? 'Remove' : 'Change'} ${supply.name}`
                        : `Add material to ${project.name}`}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    What the installer asks for. It does not change the total.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(
                            supply
                                ? (isRemoving ? destroy : update)({
                                      inquiry: reference,
                                      supply: supply.id,
                                  })
                                : store(reference),
                            {
                                preserveScroll: true,
                                onSuccess: () => onOpenChange(false),
                            },
                        );
                    }}
                    className="flex flex-col gap-4"
                >
                    {!isRemoving && (
                        <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_140px]">
                            <Field
                                id="material"
                                label="Material"
                                error={form.errors.product_id}
                                hint={
                                    materials.length === 0
                                        ? 'The inventory has no supplies yet.'
                                        : undefined
                                }
                            >
                                <Select
                                    id="material"
                                    required
                                    value={form.data.product_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'product_id',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!form.errors.product_id}
                                >
                                    <option value="">Choose a material</option>
                                    {materials.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                id="quantity"
                                label="How many"
                                error={form.errors.quantity}
                            >
                                <input
                                    id="quantity"
                                    inputMode="decimal"
                                    required
                                    autoComplete="off"
                                    value={form.data.quantity}
                                    onChange={(event) =>
                                        form.setData(
                                            'quantity',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!form.errors.quantity}
                                    className={inputClass}
                                />
                            </Field>
                        </div>
                    )}
                    {released && (
                        <Field
                            id="material-reason"
                            label="Reason"
                            error={form.errors.reason}
                        >
                            <textarea
                                id="material-reason"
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
                    )}
                    <WindowButtons
                        confirm={
                            isRemoving
                                ? 'Remove material'
                                : supply
                                  ? 'Save changes'
                                  : 'Add material'
                        }
                        disabled={form.processing}
                        onBack={() => onOpenChange(false)}
                    />
                </form>
            </DialogContent>
        </LeaveDialog>
    );
}

Assignments.layout = {
    breadcrumbs: [{ title: 'Assignments', href: assignments() }],
};
