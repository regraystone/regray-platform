import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft, Plus } from 'lucide-react';
import { ClientChoice } from '@/components/staff/client-choice';
import { emptyProject, ProjectFields } from '@/components/staff/project-fields';
import type {
    Project,
    ProjectOptions,
} from '@/components/staff/project-fields';
import { Select } from '@/components/staff/select';
import { SiteAddressFields } from '@/components/staff/site-address-fields';
import type { SiteAddress } from '@/components/staff/site-address-fields';
import {
    ActionBar,
    Field,
    FieldError,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { inquiries } from '@/routes/marketing';
import { create, store } from '@/routes/marketing/inquiries';
import type { Option } from '@/types/marketing';

const MAX_PROJECTS = 5;

type Props = ProjectOptions & {
    client: {
        id: number;
        name: string;
        company: string | null;
        phone: string | null;
        email: string | null;
        has_account: boolean;
        source: string | null;
    } | null;
    clients: { id: number; name: string }[];
    sources: Option[];
    propertyTypes: Option[];
    deliveryMethods: Option[];
    today: string;
};

const emptyAddress: SiteAddress = {
    barangay_code: '',
    postal_code: '',
    house_number: '',
    street: '',
    landmark: '',
    latitude: '',
    longitude: '',
    contact_name: '',
    contact_phone: '',
};

export default function RecordInquiry(props: Props) {
    const { client } = props;

    return (
        <>
            <Head title="Record an inquiry" />
            <Link
                href={inquiries()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Inquiries
            </Link>
            <PageHead
                title="Record an inquiry"
                plain
                action={
                    <Link
                        href={inquiries()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to inquiries
                    </Link>
                }
            >
                {client
                    ? `For ${client.name}. One to five projects at the same site.`
                    : 'For a client who walked in, called, or wrote to you.'}
            </PageHead>

            {client ? (
                <InquiryForm key={client.id} {...props} client={client} />
            ) : (
                <ClientChoice
                    clients={props.clients}
                    next="inquiry"
                    onPick={(picked) =>
                        router.visit(create({ query: { client: picked.id } }))
                    }
                />
            )}
        </>
    );
}

function InquiryForm({
    client,
    sources,
    propertyTypes,
    deliveryMethods,
    today,
    ...options
}: Props & { client: NonNullable<Props['client']> }) {
    const form = useForm({
        client_id: client.id,
        source: client.source ?? '',
        property_type: '',
        delivery_method: 'delivery',
        target_date: '',
        address: emptyAddress,
        projects: [emptyProject()] as Project[],
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const projects = data.projects;

    /** Takes away the errors of fields that were just changed. */
    const clear = (prefix: string, changes: object) => {
        const starts = Object.keys(changes).map((name) => `${prefix}.${name}`);
        const fixed = Object.keys(errors).filter((key) =>
            starts.some(
                (start) => key === start || key.startsWith(`${start}.`),
            ),
        );

        if (fixed.length > 0) {
            form.clearErrors(...(fixed as (keyof typeof form.errors)[]));
        }
    };

    const changeProject = (index: number, changes: Partial<Project>) => {
        clear(`projects.${index}`, changes);
        setData((current) => ({
            ...current,
            projects: current.projects.map((project, at) =>
                at === index ? { ...project, ...changes } : project,
            ),
        }));
    };

    const choice = (
        name: 'source' | 'property_type' | 'delivery_method',
        label: string,
        choices: Option[],
    ) => (
        <Field id={name} label={label} error={errors[name]}>
            <Select
                id={name}
                required
                value={data[name]}
                onChange={(event) => setData(name, event.target.value)}
                aria-invalid={!!errors[name]}
            >
                <option value="" disabled>
                    Pick one
                </option>
                {choices.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </Select>
        </Field>
    );

    const hasErrors = Object.keys(errors).length > 0;

    return (
        <form
            id="record-inquiry"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(store(), { preserveScroll: 'errors' });
            }}
            className="flex flex-col gap-6 lg:flex-row lg:items-start"
        >
            <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
                {hasErrors && (
                    <p
                        role="alert"
                        className="rounded-md border border-rose-200 bg-rose-50 px-4 py-3 font-medium text-rose-700"
                    >
                        Some details are missing or not right. They are marked
                        below.
                    </p>
                )}
                <Panel
                    title="The inquiry"
                    bodyClassName="grid gap-4 p-4 lg:grid-cols-2 lg:p-5"
                >
                    {choice('source', 'How it came in', sources)}
                    {choice('property_type', 'Property type', propertyTypes)}
                    {choice(
                        'delivery_method',
                        'How they get it',
                        deliveryMethods,
                    )}
                    <Field
                        id="target_date"
                        label="Target date"
                        optional
                        error={errors.target_date}
                    >
                        <input
                            id="target_date"
                            type="date"
                            min={today}
                            value={data.target_date}
                            onChange={(event) =>
                                setData('target_date', event.target.value)
                            }
                            className={inputClass}
                        />
                    </Field>
                </Panel>

                {data.delivery_method === 'delivery' && (
                    <Panel title="Site address" bodyClassName="p-4 lg:p-5">
                        <SiteAddressFields
                            value={data.address}
                            onChange={(changes) => {
                                clear('address', changes);
                                setData((current) => ({
                                    ...current,
                                    address: { ...current.address, ...changes },
                                }));
                            }}
                            errors={errors}
                        />
                    </Panel>
                )}

                <div className="flex flex-col gap-4">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold lg:text-xl">
                            Projects
                        </h2>
                        <p className="text-[13px] text-quiet">
                            {projects.length} of {MAX_PROJECTS}
                        </p>
                    </div>
                    {projects.map((project, index) => (
                        <ProjectFields
                            key={project.key}
                            index={index}
                            project={project}
                            options={options}
                            errors={errors}
                            onChange={(changes) =>
                                changeProject(index, changes)
                            }
                            onRemove={
                                projects.length > 1
                                    ? () => {
                                          form.clearErrors();
                                          setData(
                                              'projects',
                                              projects.filter(
                                                  (_, at) => at !== index,
                                              ),
                                          );
                                      }
                                    : null
                            }
                        />
                    ))}
                    <FieldError message={errors.projects} />
                    {projects.length < MAX_PROJECTS && (
                        <StaffButton
                            variant="outline"
                            className="self-start"
                            onClick={() =>
                                setData('projects', [
                                    ...projects,
                                    emptyProject(),
                                ])
                            }
                        >
                            <Plus aria-hidden={true} className="size-4" />
                            Add another project
                        </StaffButton>
                    )}
                </div>
            </div>

            <div className="flex flex-col gap-6 max-lg:order-first lg:sticky lg:top-24 lg:w-[360px] lg:shrink-0">
                <section
                    aria-labelledby="for-client"
                    className="rounded-md border border-neutral-200 p-4 lg:border-2 lg:border-neutral-900 lg:p-6"
                >
                    <h2
                        id="for-client"
                        className="text-lg font-semibold lg:text-xl"
                    >
                        {client.name}
                    </h2>
                    <dl className="mt-3 flex flex-col divide-y divide-dashed divide-neutral-300 text-[13px]">
                        {[
                            ['Cell phone', client.phone ?? 'None'],
                            ['Email', client.email ?? 'None'],
                            ...(client.company
                                ? [['Company', client.company]]
                                : []),
                            ['Account', client.has_account ? 'Yes' : 'None'],
                        ].map(([label, value]) => (
                            <div
                                key={label}
                                className="flex justify-between gap-4 py-2.5"
                            >
                                <dt className="text-quiet">{label}</dt>
                                <dd className="min-w-0 text-right font-semibold break-words">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="mt-3 hidden text-[13px] text-quiet lg:block">
                        The inquiry takes the name of its first project. You can
                        qualify it once it is saved.
                    </p>
                    <StaffButton
                        type="submit"
                        disabled={form.processing}
                        className="mt-4 hidden w-full lg:inline-flex"
                    >
                        {form.processing ? 'Saving…' : 'Save inquiry'}
                    </StaffButton>
                </section>
            </div>

            <ActionBar>
                <StaffButton
                    type="submit"
                    size="bar"
                    disabled={form.processing}
                >
                    {form.processing ? 'Saving…' : 'Save inquiry'}
                </StaffButton>
            </ActionBar>
        </form>
    );
}

RecordInquiry.layout = {
    breadcrumbs: [
        { title: 'Inquiries', href: inquiries() },
        { title: 'Record an inquiry', href: create() },
    ],
};
