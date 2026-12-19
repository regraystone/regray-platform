import { Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { emptyProject, ProjectFields } from '@/components/staff/project-fields';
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
            <Panel
                title="The inquiry"
                bodyClassName="grid gap-4 p-4 lg:grid-cols-2 lg:p-5"
            >
                {children}
                {choice(
                    'property_type',
                    'Property type',
                    options.propertyTypes,
                )}
                {choice(
                    'delivery_method',
                    'How they get it',
                    options.deliveryMethods,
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
                        min={
                            values.target_date !== '' &&
                            values.target_date < options.today
                                ? values.target_date
                                : options.today
                        }
                        value={values.target_date}
                        onChange={(event) => {
                            const { value } = event.target;
                            onChange(() => ({ target_date: value }));
                        }}
                        className={inputClass}
                    />
                </Field>
            </Panel>

            {values.delivery_method === 'delivery' && (
                <Panel title="Site address" bodyClassName="p-4 lg:p-5">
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
        </>
    );
}
