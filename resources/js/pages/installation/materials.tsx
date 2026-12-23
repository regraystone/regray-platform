import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { Info, Trash2, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Badge,
    captionClass,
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
import { assignments, materials } from '@/routes/installation';
import { show } from '@/routes/installation/assignments';
import { submit } from '@/routes/installation/materials';
import { destroy, store } from '@/routes/installation/supplies';
import type {
    InstallationOrder,
    InstallationProject,
} from '@/types/installation';

type Props = {
    order: InstallationOrder;
    supplies: { value: string; label: string }[];
    inquiry_url: string;
};

/** The materials list the installers give: their check of the job order, and the supplies each project needs. */
export default function Materials({ order, supplies, inquiry_url }: Props) {
    const { reference } = order;
    const canChange = order.locked === null;
    const canEdit = canChange && !order.listed;
    const [checked, setChecked] = useState<number[]>([]);
    const [sending, setSending] = useState(false);
    const unchecked = order.projects.find(
        (project) => !checked.includes(project.id),
    );
    const blocker =
        order.blocker ??
        (unchecked
            ? `The installers have to check the stone and furniture for ${unchecked.name}.`
            : null);
    const supplyCount = order.projects.reduce(
        (sum, project) => sum + project.supplies.length,
        0,
    );

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Assignments', href: assignments() },
                { title: reference, href: show(reference) },
                { title: 'Materials list', href: materials(reference) },
            ],
        });
    }, [reference]);

    const send = () =>
        router.post(
            submit(reference),
            { checked },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    return (
        <>
            <Head title={`Materials list, ${reference}`} />
            <PageHead
                title="Materials list"
                badge={<Badge {...order.status} />}
                plain
                action={
                    <Link
                        href={show(reference)}
                        className={staffButton({ variant: 'outline' })}
                    >
                        Back to installers
                    </Link>
                }
            >
                {reference}, {order.title}, for {order.client}. Type in what the
                installers ask for.
            </PageHead>
            <Link
                href={inquiry_url}
                className="mt-2 inline-block text-sm font-semibold underline underline-offset-4 lg:hidden"
            >
                Open inquiry
            </Link>

            {order.locked && (
                <p className="mt-4 flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:mt-0 lg:mb-6 lg:px-5">
                    <TriangleAlert
                        aria-hidden={true}
                        className="mt-0.5 size-5 shrink-0"
                    />
                    <span>{order.locked}</span>
                </p>
            )}

            <div className="mt-6 grid gap-6 pb-28 lg:mt-0 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start lg:pb-0">
                <div className="flex min-w-0 flex-col gap-6">
                    <Panel
                        title="Stone and furniture on the job order"
                        aside={order.job_order?.number}
                        bodyClassName="divide-y divide-neutral-200"
                    >
                        {order.projects.map((project) => {
                            const leader = project.installers.find(
                                (one) => one.lead,
                            );

                            return (
                                <div
                                    key={project.id}
                                    className="flex flex-col gap-2 px-4 py-4 lg:px-5"
                                >
                                    <div className="flex items-center gap-3">
                                        <ProjectPhoto
                                            src={project.photo}
                                            className="size-9"
                                        />
                                        <h3 className="font-semibold">
                                            {project.name}
                                        </h3>
                                    </div>
                                    <ul className="text-sm">
                                        {project.lines.map((line, index) => (
                                            <li key={index}>
                                                {line.name}
                                                <span className="text-quiet">
                                                    {[
                                                        line.details,
                                                        line.quantity,
                                                    ]
                                                        .filter(Boolean)
                                                        .map(
                                                            (part) =>
                                                                `, ${part}`,
                                                        )
                                                        .join('')}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    {order.listed ? (
                                        <p className="text-[13px] text-emerald-700">
                                            Checked by the installers.
                                        </p>
                                    ) : (
                                        canEdit && (
                                            <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    checked={checked.includes(
                                                        project.id,
                                                    )}
                                                    onChange={(event) =>
                                                        setChecked(
                                                            event.target.checked
                                                                ? [
                                                                      ...checked,
                                                                      project.id,
                                                                  ]
                                                                : checked.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          project.id,
                                                                  ),
                                                        )
                                                    }
                                                    className="size-4 accent-neutral-900"
                                                />
                                                {leader
                                                    ? `${leader.name} checked it`
                                                    : 'The installers checked it'}
                                            </label>
                                        )
                                    )}
                                </div>
                            );
                        })}
                        <p className="px-4 py-3 text-[13px] text-quiet lg:px-5">
                            If the stone or furniture itself is wrong, Sales
                            opens a revision. Do not fix it with supplies.
                        </p>
                    </Panel>

                    <Panel
                        title="Supplies"
                        aside={`${supplyCount} for ${order.projects.length} ${order.projects.length === 1 ? 'project' : 'projects'}`}
                    >
                        {supplyCount === 0 ? (
                            <EmptyRow>No supplies yet.</EmptyRow>
                        ) : (
                            <SupplyTable
                                reference={reference}
                                projects={order.projects}
                                canRemove={canEdit}
                            />
                        )}
                        {canChange && (
                            <AddSupply
                                reference={reference}
                                projects={order.projects}
                                supplies={supplies}
                            />
                        )}
                    </Panel>
                </div>

                <div className="flex flex-col gap-6">
                    <Panel boxed title="Installers" bodyClassName="px-5 py-2">
                        <dl className="divide-y divide-dashed divide-neutral-200 text-sm">
                            {order.projects.map((project) => (
                                <div
                                    key={project.id}
                                    className="flex justify-between gap-4 py-3"
                                >
                                    <dt className="shrink-0 text-quiet">
                                        {project.name}
                                    </dt>
                                    <dd className="text-right font-semibold">
                                        {project.installers
                                            .map((one) => one.name)
                                            .join(', ') || 'None yet'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>

                    {canEdit && (
                        <section
                            aria-labelledby="submit"
                            className="flex flex-col gap-3 rounded-md border border-neutral-900 p-5 ring-1 ring-neutral-900"
                        >
                            <h2 id="submit" className="font-semibold">
                                Submit the list
                            </h2>
                            <p className="text-sm">
                                Submitting moves the inquiry to Preparing
                                materials and tells Supply Operations.
                            </p>
                            <StaffButton
                                className="max-lg:hidden"
                                disabled={blocker !== null || sending}
                                onClick={send}
                            >
                                Submit the list
                            </StaffButton>
                            {blocker && (
                                <p className="text-[13px] font-semibold text-amber-800">
                                    {blocker}
                                </p>
                            )}
                        </section>
                    )}

                    <section className="flex gap-3 rounded-md border border-sky-100 bg-sky-50 p-5 text-sm text-sky-900">
                        <Info
                            aria-hidden={true}
                            className="mt-0.5 size-5 shrink-0"
                        />
                        <div>
                            <h2 className="font-semibold">Good to know</h2>
                            <p className="mt-1">
                                The client does not see this list, and it does
                                not change the total. You can add supplies
                                later, even after the materials are released.
                                Tools and unused supplies go back to the
                                inventory.
                            </p>
                        </div>
                    </section>
                </div>
            </div>

            {canEdit && (
                <ActionBar>
                    <StaffButton
                        size="bar"
                        disabled={blocker !== null || sending}
                        onClick={send}
                    >
                        Submit the list
                    </StaffButton>
                </ActionBar>
            )}
        </>
    );
}

function SupplyTable({
    reference,
    projects,
    canRemove,
}: {
    reference: string;
    projects: InstallationProject[];
    canRemove: boolean;
}) {
    const rows = projects.flatMap((project) =>
        project.supplies.map((supply) => ({
            ...supply,
            project: project.name,
        })),
    );
    const drop = (id: number) =>
        router.delete(destroy({ inquiry: reference, supply: id }), {
            preserveScroll: true,
        });

    return (
        <>
            <table className="hidden w-full table-fixed border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'pl-5')}>
                            Supply
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[24%]')}>
                            For
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'w-[14%] text-right')}
                        >
                            Quantity
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[22%]')}>
                            Added
                        </th>
                        {canRemove && (
                            <th scope="col" className={cn(thClass, 'w-16')}>
                                <span className="sr-only">Remove</span>
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {rows.map((row) => (
                        <tr key={row.id}>
                            <td className="py-3 pr-3 pl-5 font-semibold">
                                {row.name}
                            </td>
                            <td className="p-3">{row.project}</td>
                            <td className="p-3 text-right">{row.quantity}</td>
                            <td className="p-3 text-[13px] text-quiet">
                                {row.by}, {row.when}
                            </td>
                            {canRemove && (
                                <td className="py-1 pr-3">
                                    <button
                                        type="button"
                                        aria-label={`Remove ${row.name} from ${row.project}`}
                                        onClick={() => drop(row.id)}
                                        className="grid size-11 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                                    >
                                        <Trash2
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                    </button>
                                </td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-neutral-200 lg:hidden">
                {rows.map((row) => (
                    <li key={row.id} className="flex items-center gap-3 p-4">
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold">
                                {row.quantity} × {row.name}
                            </p>
                            <p className="text-[13px] text-quiet">
                                {row.project}, added by {row.by}
                            </p>
                        </div>
                        {canRemove && (
                            <button
                                type="button"
                                aria-label={`Remove ${row.name} from ${row.project}`}
                                onClick={() => drop(row.id)}
                                className="grid size-11 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                            >
                                <Trash2 aria-hidden={true} className="size-4" />
                            </button>
                        )}
                    </li>
                ))}
            </ul>
        </>
    );
}

function AddSupply({
    reference,
    projects,
    supplies,
}: {
    reference: string;
    projects: InstallationProject[];
    supplies: { value: string; label: string }[];
}) {
    const form = useForm({
        product_id: '',
        project_id: projects.length === 1 ? String(projects[0].id) : '',
        quantity: '',
    });

    if (supplies.length === 0) {
        return (
            <p className="border-t border-neutral-200 px-4 py-3 text-sm text-quiet lg:px-5">
                No supplies in the inventory yet. Supply Operations adds them.
            </p>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(store(reference), {
                    preserveScroll: true,
                    onSuccess: () => form.reset('product_id', 'quantity'),
                });
            }}
            className="flex flex-col gap-3 border-t border-neutral-200 p-4 lg:px-5"
        >
            <h3 className={captionClass}>Add a supply</h3>
            <div className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.8fr)_110px_auto] lg:items-end">
                <Field
                    id="supply"
                    label="Supply"
                    error={form.errors.product_id}
                >
                    <Select
                        id="supply"
                        value={form.data.product_id}
                        onChange={(event) =>
                            form.setData('product_id', event.target.value)
                        }
                        aria-invalid={!!form.errors.product_id}
                    >
                        <option value="">Choose a supply</option>
                        {supplies.map((supply) => (
                            <option key={supply.value} value={supply.value}>
                                {supply.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    id="supply-project"
                    label="For"
                    error={form.errors.project_id}
                >
                    <Select
                        id="supply-project"
                        value={form.data.project_id}
                        onChange={(event) =>
                            form.setData('project_id', event.target.value)
                        }
                        aria-invalid={!!form.errors.project_id}
                    >
                        {projects.length > 1 && (
                            <option value="">Choose a project</option>
                        )}
                        {projects.map((project) => (
                            <option key={project.id} value={project.id}>
                                {project.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    id="supply-quantity"
                    label="Quantity"
                    error={form.errors.quantity}
                >
                    <input
                        id="supply-quantity"
                        type="number"
                        inputMode="decimal"
                        min="0.01"
                        step="0.01"
                        value={form.data.quantity}
                        onChange={(event) =>
                            form.setData('quantity', event.target.value)
                        }
                        aria-invalid={!!form.errors.quantity}
                        className={inputClass}
                    />
                </Field>
                <StaffButton
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    Add
                </StaffButton>
            </div>
        </form>
    );
}
