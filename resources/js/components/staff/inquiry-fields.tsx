import { Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    emptyProject,
    ProjectFields,
    servicesOf,
} from '@/components/staff/project-fields';
import type {
    Project,
    ProjectOptions,
} from '@/components/staff/project-fields';
import { Select } from '@/components/staff/select';
import { SiteAddressFields } from '@/components/staff/site-address-fields';
import type { City, SiteAddress } from '@/components/staff/site-address-fields';
import {
    Field,
    FieldError,
    inputClass,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import type { Option } from '@/types/marketing';

const MAX_PROJECTS = 5;

/** The details of an inquiry, as its form holds them. */
export type InquiryValues = {
    property_type: string;
    delivery_method: string;
    target_date: string;
    address: SiteAddress;
    projects: Project[];
};

export type InquiryOptions = ProjectOptions & {
    propertyTypes: Option[];
    deliveryMethods: Option[];
    today: string;
    /** The latest date they may ask for. */
    latest: string;
};

/** A date some days after another, as the date field takes it. */
const daysAfter = (date: string, days: number) => {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
};

export const emptyAddress: SiteAddress = {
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

/** The projects as the server takes them. */
export const projectsToSend = (projects: Project[]) =>
    projects.map(({ key: _key, saved_files, ...project }) => ({
        ...project,
        kept_files: saved_files.map((file) => file.id),
        // The server counts what arrived against this.
        new_files: project.files.length,
    }));

/** The property, the site and the projects. Shared by recording an inquiry and editing one. */
export function InquiryFields({
    values,
    onChange,
    errors,
    onClearErrors,
    options,
    city,
    children,
}: {
    values: InquiryValues;
    onChange: (
        update: (current: InquiryValues) => Partial<InquiryValues>,
    ) => void;
    errors: Record<string, string | undefined>;
    /** Without names, it clears every error. */
    onClearErrors: (names?: string[]) => void;
    options: InquiryOptions;
    /** The city of an address already saved. */
    city?: City | null;
    /** More fields for the first panel. */
    children?: ReactNode;
}) {
    const { projects } = values;
    const picked = projects.map((project) =>
        servicesOf(project, options.services),
    );
    const newFiles = projects.reduce(
        (sum, project) => sum + project.files.length,
        0,
    );
    const services = picked.flatMap(({ service }) =>
        service ? [service] : [],
    );
    const asksProperty = services.some((service) => service.asks_property_type);
    const asksMethod = services.some((service) => !service.is_installed);
    const installs = services.some((service) => service.is_installed);
    const needsAddress =
        installs || (asksMethod && values.delivery_method === 'delivery');
    const leadDays = Math.max(
        0,
        ...picked.flatMap(({ service, application }) =>
            [service, application].map((one) => one?.lead_days ?? 0),
        ),
    );
    const earliest = daysAfter(options.today, leadDays);
    const notes = (key: 'delivery_note' | 'schedule_note') => [
        ...new Set(services.flatMap((service) => service[key] ?? [])),
    ];

    /** Takes away the errors of fields that were just changed. */
    const clear = (prefix: string, changes: object) => {
        const starts = Object.keys(changes).map((name) => `${prefix}.${name}`);
        const fixed = Object.keys(errors).filter((key) =>
            starts.some(
                (start) => key === start || key.startsWith(`${start}.`),
            ),
        );

        if (fixed.length > 0) {
            onClearErrors(fixed);
        }
    };

    const changeProject = (index: number, changes: Partial<Project>) => {
        clear(`projects.${index}`, changes);
        onChange((current) => ({
            projects: current.projects.map((project, at) =>
                at === index ? { ...project, ...changes } : project,
            ),
        }));
    };

    const choice = (
        name: 'property_type' | 'delivery_method',
        label: string,
        choices: Option[],
    ) => (
        <Field id={name} label={label} error={errors[name]}>
            <Select
                id={name}
                required
                value={values[name]}
                onChange={(event) => {
                    const { value } = event.target;
                    onChange(() => ({ [name]: value }));
                }}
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

    return (
        <>
            {Object.keys(errors).length > 0 && (
                <p
                    role="alert"
                    className="rounded-md border border-rose-200 bg-rose-50 px-4 py-3 font-medium text-rose-700"
                >
                    Some details are missing or not right. They are marked
                    below.
                </p>
            )}
            {children && (
                <Panel
                    title="The inquiry"
                    bodyClassName="grid gap-4 p-4 lg:grid-cols-2 lg:p-5"
                >
                    {children}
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
                        otherFiles={newFiles - project.files.length}
                        onChange={(changes) => changeProject(index, changes)}
                        onRemove={
                            projects.length > 1
                                ? () => {
                                      onClearErrors();
                                      onChange((current) => ({
                                          projects: current.projects.filter(
                                              (_, at) => at !== index,
                                          ),
                                      }));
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
                            onChange((current) => ({
                                projects: [...current.projects, emptyProject()],
                            }))
                        }
                    >
                        <Plus aria-hidden={true} className="size-4" />
                        Add another project
                    </StaffButton>
                )}
            </div>
            <Panel
                title="Where and when"
                bodyClassName="grid gap-4 p-4 lg:grid-cols-2 lg:p-5"
            >
                {asksProperty &&
                    choice(
                        'property_type',
                        'Residential or commercial?',
                        options.propertyTypes,
                    )}
                <Field
                    id="target_date"
                    label="When do they need it?"
                    hint={notes('schedule_note').join(' ') || undefined}
                    error={errors.target_date}
                >
                    <input
                        id="target_date"
                        type="date"
                        required
                        min={
                            values.target_date !== '' &&
                            values.target_date < earliest
                                ? values.target_date
                                : earliest
                        }
                        max={options.latest}
                        value={values.target_date}
                        onChange={(event) => {
                            const { value } = event.target;
                            onChange(() => ({ target_date: value }));
                        }}
                        aria-invalid={!!errors.target_date}
                        className={inputClass}
                    />
                </Field>
                {asksMethod && (
                    <div className="flex flex-col gap-1.5">
                        {choice(
                            'delivery_method',
                            'How would they like to get it?',
                            options.deliveryMethods,
                        )}
                        {values.delivery_method === 'delivery' &&
                            notes('delivery_note').map((note) => (
                                <p
                                    key={note}
                                    className="text-[13px] text-quiet"
                                >
                                    {note}
                                </p>
                            ))}
                    </div>
                )}
            </Panel>

            {needsAddress && (
                <Panel
                    title={
                        installs ? 'Installation address' : 'Delivery address'
                    }
                    bodyClassName="p-4 lg:p-5"
                >
                    <SiteAddressFields
                        value={values.address}
                        initialCity={city}
                        onChange={(changes) => {
                            clear('address', changes);
                            onChange((current) => ({
                                address: { ...current.address, ...changes },
                            }));
                        }}
                        errors={errors}
                    />
                </Panel>
            )}
        </>
    );
}
