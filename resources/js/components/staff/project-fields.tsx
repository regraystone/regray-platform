import { Trash2, X } from 'lucide-react';
import { useCallback, useState } from 'react';
import { FileLinks } from '@/components/staff/file-links';
import { FilePicker } from '@/components/staff/file-picker';
import { QuestionFields } from '@/components/staff/question-fields';
import type { Answer, Question } from '@/components/staff/question-fields';
import { SearchBox } from '@/components/staff/search-box';
import { Select } from '@/components/staff/select';
import {
    Field,
    FieldError,
    inputClass,
    labelClass,
    StaffButton,
} from '@/components/staff/ui';
import type { PrivateFile } from '@/types/marketing';

/** A stone row: the answers to the service's stone-row questions. */
export type ProjectItem = {
    /** Set once it is saved. */
    id?: number;
    product_id: number;
    /** Shown on the page only. */
    name: string;
    quantity: string;
    width: string;
    length: string;
    size_unit: string;
    thickness: string;
    thickness_unit: string;
    edge_profile_id: string;
    finish_id: string;
    /** '1', '0', or '' when it is not asked. */
    is_backlit: string;
};

export type Project = {
    /** Tells the projects on the page apart. */
    key: string;
    /** Set once it is saved. */
    id?: number;
    name: string;
    service_id: string;
    application_id: string;
    wants_stone_advice: boolean;
    notes: string;
    brand_no_preference: boolean;
    brand_ids: number[];
    items: ProjectItem[];
    answers: Record<string, Answer>;
    /** Files it already has. */
    saved_files: PrivateFile[];
    files: File[];
};

export type ServiceOption = {
    id: number;
    name: string;
    type: string;
    service_type_id: number;
    description: string;
    features: string[];
    requires_stones: boolean;
    is_application: boolean;
    has_applications: boolean;
    is_installed: boolean;
    delivery_note: string | null;
    schedule_note: string | null;
    lead_days: number;
    offers_backlit: boolean;
    asks_property_type: boolean;
    stone_type_ids: number[];
    questions: { id: number; required: boolean }[];
};

type Measure = { width: string; length: string; unit: string };

export type ProjectOptions = {
    services: ServiceOption[];
    questions: Question[];
    products: {
        id: number;
        name: string;
        type: string;
        brand: string | null;
        brand_id: number | null;
        stone_type_id: number | null;
        size_note: string | null;
        slabs: {
            size: Measure | null;
            thickness: { value: string; unit: string } | null;
        }[];
    }[];
    stoneTypes: {
        id: number;
        is_backlit: boolean;
        finish_ids: number[];
        edge_ids: number[];
    }[];
    brands: { id: number; name: string }[];
    finishes: { id: number; name: string; description: string | null }[];
    edges: { id: number; name: string; description: string | null }[];
};

export const emptyProject = (): Project => ({
    key: Math.random().toString(36).slice(2),
    name: '',
    service_id: '',
    application_id: '',
    wants_stone_advice: false,
    notes: '',
    brand_no_preference: false,
    brand_ids: [],
    items: [],
    answers: {},
    saved_files: [],
    files: [],
});

type Product = ProjectOptions['products'][number];

/** "120", not "120.00". */
const plain = (value: string) => String(Number(value));

/** "Slab Supply and Installation · Flooring", the name a project takes from its service. */
const autoName = (service?: ServiceOption, application?: ServiceOption) =>
    [service?.name, application?.name].filter(Boolean).join(' · ');

/**
 * Whether a stone may be picked for the project: of a type its service (or
 * application) is made from, and from a brand it picked.
 */
function isOffered(
    product: Product,
    project: Project,
    services: ServiceOption[],
): boolean {
    const { service, application } = servicesOf(project, services);
    const madeFrom =
        application && application.stone_type_ids.length > 0
            ? application
            : service;

    return (
        product.type === 'stone' &&
        !!madeFrom?.stone_type_ids.includes(product.stone_type_id ?? 0) &&
        (project.brand_no_preference ||
            project.brand_ids.includes(product.brand_id ?? 0))
    );
}

/** The service, and the application it asks for. */
export function servicesOf(project: Project, services: ServiceOption[]) {
    const service = services.find(
        (option) => String(option.id) === project.service_id,
    );
    const application = service?.has_applications
        ? services.find(
              (option) => String(option.id) === project.application_id,
          )
        : undefined;

    return { service, application };
}

/**
 * One project of an inquiry, asked in the order of Regray's Inquire page:
 * the brands, what they need, the stones with what the service asks of
 * each, and the other details, notes and files.
 */
export function ProjectFields({
    index,
    project,
    options,
    errors,
    onChange,
    onRemove,
    otherFiles,
}: {
    index: number;
    project: Project;
    options: ProjectOptions;
    errors: Record<string, string | undefined>;
    onChange: (changes: Partial<Project>) => void;
    onRemove: (() => void) | null;
    /** How many new files the other projects have. */
    otherFiles: number;
}) {
    const id = (name: string) => `project-${index}-${name}`;
    const error = (name: string) => errors[`projects.${index}.${name}`];
    const { service, application } = servicesOf(project, options.services);
    const [typeId, setTypeId] = useState(
        service ? String(service.service_type_id) : '',
    );
    const asked = (asker: ServiceOption | undefined, scope: string) =>
        (asker?.questions ?? []).flatMap((pick) => {
            const question = options.questions.find(
                (one) => one.id === pick.id && one.scope === scope,
            );

            return question ? [{ ...question, required: pick.required }] : [];
        });
    const stoneQuestions = asked(service, 'stone');
    const projectQuestions = asked(application ?? service, 'project');
    const types = [
        ...new Map(
            options.services
                .filter((option) => !option.is_application)
                .map((option) => [option.service_type_id, option.type]),
        ),
    ];
    const { products } = options;

    const offered = useCallback(
        (product: Product) => isOffered(product, project, options.services),
        [project, options.services],
    );

    /**
     * A change of service or brands drops the stones added since that it no
     * longer offers, rather than leaving them to fail on saving. A saved stone
     * stays: the inquiry may keep it.
     */
    const keepingOffered = (next: Partial<Project>): Partial<Project> => {
        const after = { ...project, ...next };
        const items = after.items.filter((item) => {
            const product = products.find((one) => one.id === item.product_id);

            return (
                item.id !== undefined ||
                (!!product && isOffered(product, after, options.services))
            );
        });

        return items.length === after.items.length ? next : { ...next, items };
    };

    const searchProducts = useCallback(
        (text: string) => {
            const words = text.toLowerCase().split(/\s+/);

            return Promise.resolve(
                products
                    .filter((product) => {
                        const name =
                            `${product.name} ${product.brand ?? ''}`.toLowerCase();

                        return (
                            offered(product) &&
                            words.every((word) => name.includes(word))
                        );
                    })
                    .slice(0, 15),
            );
        },
        [products, offered],
    );

    /** A new service keeps the name only if it was typed rather than given. */
    const changeService = (next: Partial<Project>) => {
        const after = servicesOf({ ...project, ...next }, options.services);
        const named =
            project.name !== '' &&
            project.name !== autoName(service, application);

        onChange({
            ...keepingOffered(next),
            ...(named
                ? {}
                : { name: autoName(after.service, after.application) }),
        });
    };

    const changeItem = (at: number, changes: Partial<ProjectItem>) =>
        onChange({
            items: project.items.map((item, position) =>
                position === at ? { ...item, ...changes } : item,
            ),
        });

    const fileError = Object.entries(errors).find(([key]) =>
        key.startsWith(`projects.${index}.files`),
    )?.[1];

    const toggleBrand = (brand: number, on: boolean) =>
        onChange(
            keepingOffered({
                brand_no_preference: false,
                brand_ids: on
                    ? [...project.brand_ids, brand]
                    : project.brand_ids.filter((picked) => picked !== brand),
            }),
        );

    return (
        <section
            aria-labelledby={id('title')}
            className="rounded-md border border-neutral-200"
        >
            <div className="flex min-h-[54px] items-center justify-between gap-3 border-b border-neutral-200 px-4 py-1 lg:px-5">
                <h3 id={id('title')} className="text-base font-semibold">
                    Project {index + 1}
                    {project.name && `: ${project.name}`}
                </h3>
                {onRemove && (
                    <StaffButton
                        variant="outline"
                        size="small"
                        onClick={onRemove}
                    >
                        <Trash2 aria-hidden={true} className="size-4" />
                        Remove
                        <span className="sr-only"> project {index + 1}</span>
                    </StaffButton>
                )}
            </div>
            <div className="flex flex-col gap-5 p-4 lg:p-5">
                <fieldset>
                    <legend className={labelClass}>
                        Which brands would they like?
                    </legend>
                    <div className="mt-1 flex flex-wrap gap-x-6">
                        {options.brands.map((brand) => (
                            <label
                                key={brand.id}
                                className="flex min-h-11 cursor-pointer items-center gap-2.5"
                            >
                                <input
                                    type="checkbox"
                                    checked={project.brand_ids.includes(
                                        brand.id,
                                    )}
                                    onChange={(event) =>
                                        toggleBrand(
                                            brand.id,
                                            event.target.checked,
                                        )
                                    }
                                    className="size-5 accent-neutral-900"
                                />
                                {brand.name}
                            </label>
                        ))}
                        <label className="flex min-h-11 cursor-pointer items-center gap-2.5">
                            <input
                                type="checkbox"
                                checked={project.brand_no_preference}
                                onChange={(event) =>
                                    onChange(
                                        keepingOffered({
                                            brand_no_preference:
                                                event.target.checked,
                                            brand_ids: [],
                                        }),
                                    )
                                }
                                className="size-5 accent-neutral-900"
                            />
                            No preference
                        </label>
                    </div>
                    <FieldError message={error('brand_ids')} />
                </fieldset>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Field id={id('type')} label="What do they need?">
                        <Select
                            id={id('type')}
                            required
                            value={typeId}
                            onChange={(event) => {
                                setTypeId(event.target.value);
                                changeService({
                                    service_id: '',
                                    application_id: '',
                                });
                            }}
                        >
                            <option value="" disabled>
                                Pick the service type
                            </option>
                            {types.map(([value, name]) => (
                                <option key={value} value={value}>
                                    {name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field
                        id={id('service')}
                        label="Service"
                        error={error('service_id')}
                        hint={service?.description}
                    >
                        <Select
                            id={id('service')}
                            required
                            disabled={typeId === ''}
                            value={project.service_id}
                            onChange={(event) =>
                                changeService({
                                    service_id: event.target.value,
                                    application_id: '',
                                })
                            }
                            aria-invalid={!!error('service_id')}
                        >
                            <option value="" disabled>
                                Pick the service
                            </option>
                            {options.services
                                .filter(
                                    (option) =>
                                        !option.is_application &&
                                        String(option.service_type_id) ===
                                            typeId,
                                )
                                .map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                        </Select>
                    </Field>
                    {service?.has_applications && (
                        <Field
                            id={id('application')}
                            label="Application"
                            error={error('application_id')}
                            hint={application?.description}
                        >
                            <Select
                                id={id('application')}
                                required
                                value={project.application_id}
                                onChange={(event) =>
                                    changeService({
                                        application_id: event.target.value,
                                    })
                                }
                                aria-invalid={!!error('application_id')}
                            >
                                <option value="" disabled>
                                    Pick one
                                </option>
                                {options.services
                                    .filter(
                                        (option) =>
                                            option.is_application &&
                                            option.service_type_id ===
                                                service.service_type_id,
                                    )
                                    .map((option) => (
                                        <option
                                            key={option.id}
                                            value={option.id}
                                        >
                                            {option.name}
                                        </option>
                                    ))}
                            </Select>
                        </Field>
                    )}
                    <Field
                        id={id('name')}
                        label="Project name"
                        error={error('name')}
                    >
                        <input
                            id={id('name')}
                            required
                            maxLength={100}
                            placeholder="Kitchen counter"
                            value={project.name}
                            onChange={(event) =>
                                onChange({ name: event.target.value })
                            }
                            aria-invalid={!!error('name')}
                            className={inputClass}
                        />
                    </Field>
                </div>
                {(application ?? service)?.features.length ? (
                    <ul className="-mt-2 list-disc pl-5 text-[13px] text-quiet">
                        {(application ?? service)?.features.map((feature) => (
                            <li key={feature}>{feature}</li>
                        ))}
                    </ul>
                ) : null}

                {service?.requires_stones !== false && (
                    <div className="flex flex-col gap-3">
                        <label htmlFor={id('product')} className={labelClass}>
                            Which stones?
                        </label>
                        {service ? (
                            <SearchBox<Product>
                                id={id('product')}
                                placeholder="Search a stone to add"
                                search={searchProducts}
                                clearOnPick
                                optionKey={(product) => product.id}
                                optionLabel={(product) => product.name}
                                optionNote={(product) => product.brand}
                                onPick={(product) =>
                                    onChange({
                                        wants_stone_advice: false,
                                        items: [
                                            ...project.items,
                                            {
                                                product_id: product.id,
                                                name: product.name,
                                                quantity: '',
                                                width: '',
                                                length: '',
                                                size_unit: '',
                                                thickness: '',
                                                thickness_unit: '',
                                                edge_profile_id: '',
                                                finish_id: '',
                                                is_backlit: '',
                                            },
                                        ],
                                    })
                                }
                                invalid={!!error('items')}
                            />
                        ) : (
                            <p className="text-quiet">
                                Pick what they need first.
                            </p>
                        )}
                        {project.items.map((item, at) => (
                            <StoneRow
                                key={`${item.product_id}-${at}`}
                                id={id(`item-${at}`)}
                                item={item}
                                product={products.find(
                                    (product) => product.id === item.product_id,
                                )}
                                questions={stoneQuestions}
                                asksBacklit={
                                    !!service?.offers_backlit &&
                                    (!application || application.offers_backlit)
                                }
                                options={options}
                                error={(name) => error(`items.${at}.${name}`)}
                                onChange={(changes) => changeItem(at, changes)}
                                onRemove={() =>
                                    onChange({
                                        items: project.items.filter(
                                            (_, position) => position !== at,
                                        ),
                                    })
                                }
                            />
                        ))}
                        <label className="flex min-h-11 cursor-pointer items-center gap-3">
                            <input
                                type="checkbox"
                                checked={project.wants_stone_advice}
                                onChange={(event) =>
                                    onChange({
                                        wants_stone_advice:
                                            event.target.checked,
                                        items: event.target.checked
                                            ? []
                                            : project.items,
                                    })
                                }
                                className="size-5 accent-neutral-900"
                            />
                            They are not sure yet: Regray recommends a stone
                        </label>
                        <FieldError message={error('items')} />
                    </div>
                )}

                <div className="flex flex-col gap-4">
                    <h4 className={labelClass}>Other details</h4>
                    {projectQuestions.length > 0 && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            <QuestionFields
                                idPrefix={id('question')}
                                serviceId={(application ?? service)?.id ?? 0}
                                questions={projectQuestions}
                                answers={project.answers}
                                errors={(question) =>
                                    error(`answers.${question}`)
                                }
                                onChange={(answers) => onChange({ answers })}
                            />
                        </div>
                    )}
                    <Field
                        id={id('notes')}
                        label="Anything else we should know?"
                        optional
                        error={error('notes')}
                    >
                        <textarea
                            id={id('notes')}
                            rows={3}
                            maxLength={1000}
                            value={project.notes}
                            onChange={(event) =>
                                onChange({ notes: event.target.value })
                            }
                            className={inputClass}
                        />
                    </Field>

                    {project.saved_files.length > 0 && (
                        <FileLinks
                            files={project.saved_files}
                            action={(file) => (
                                <button
                                    type="button"
                                    aria-label={`Remove ${file.name}`}
                                    onClick={() =>
                                        onChange({
                                            saved_files:
                                                project.saved_files.filter(
                                                    (saved) =>
                                                        saved.id !== file.id,
                                                ),
                                        })
                                    }
                                    className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-200"
                                >
                                    <X aria-hidden={true} className="size-4" />
                                </button>
                            )}
                        />
                    )}
                    <FilePicker
                        files={project.files}
                        others={otherFiles}
                        onChange={(files) => onChange({ files })}
                        error={fileError}
                    />
                </div>
            </div>
        </section>
    );
}

/** The value of the slab size entry that opens the width, length and unit. */
const CUSTOM_SIZE = '__custom';

const sizeKey = (size: Measure) =>
    `${plain(size.width)}|${plain(size.length)}|${size.unit}`;

/**
 * One stone and the stone-row questions its service asks, each from what the
 * stone comes in: its sizes, the thicknesses of the size picked, and its
 * type's finishes and edge profiles. Backlit? only where its type can be.
 */
function StoneRow({
    id,
    item,
    product,
    questions,
    asksBacklit,
    options,
    error,
    onChange,
    onRemove,
}: {
    id: string;
    item: ProjectItem;
    product: Product | undefined;
    questions: (Question & { required: boolean })[];
    asksBacklit: boolean;
    options: ProjectOptions;
    error: (name: string) => string | undefined;
    onChange: (changes: Partial<ProjectItem>) => void;
    onRemove: () => void;
}) {
    const type = options.stoneTypes.find(
        (one) => one.id === product?.stone_type_id,
    );
    const slabs = product?.slabs ?? [];
    const sizes = [
        ...new Map(
            slabs.flatMap((slab) =>
                slab.size ? [[sizeKey(slab.size), slab.size]] : [],
            ),
        ).values(),
    ];
    const pickedSize =
        item.width === ''
            ? ''
            : sizeKey({
                  width: item.width,
                  length: item.length,
                  unit: item.size_unit,
              });
    const [customSize, setCustomSize] = useState(
        pickedSize !== '' &&
            !sizes.some((size) => sizeKey(size) === pickedSize),
    );
    // The thicknesses the picked size comes in, or all the stone's for a size of its own.
    const thicknesses = [
        ...new Map(
            slabs
                .filter(
                    (slab) =>
                        customSize ||
                        pickedSize === '' ||
                        (slab.size && sizeKey(slab.size) === pickedSize),
                )
                .flatMap((slab) =>
                    slab.thickness
                        ? [
                              [
                                  `${plain(slab.thickness.value)}|${slab.thickness.unit}`,
                                  slab.thickness,
                              ],
                          ]
                        : [],
                ),
        ).entries(),
    ];
    const asks = (slug: string) =>
        questions.find((question) => question.slug === slug);
    const label = (slug: string) => asks(slug)?.name ?? '';
    const backlit = asksBacklit && !!type?.is_backlit;
    const listed = (
        all: ProjectOptions['finishes'],
        ids: number[] | undefined,
    ) => all.filter((one) => ids?.includes(one.id));

    return (
        <fieldset className="relative min-w-0 rounded-md border border-neutral-200 p-4 pt-3">
            <legend className="sr-only">{item.name}</legend>
            <div className="mb-2 flex items-center justify-between gap-2">
                <p className="font-semibold">
                    {item.name}
                    {product?.brand && (
                        <span className="font-normal text-quiet">
                            {' '}
                            · {product.brand}
                        </span>
                    )}
                </p>
                <button
                    type="button"
                    aria-label={`Remove ${item.name}`}
                    onClick={onRemove}
                    className="-mr-2 grid size-9 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                >
                    <X aria-hidden={true} className="size-4" />
                </button>
            </div>
            <FieldError message={error('product_id')} />
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {questions.map((question) => {
                    const field = `${id}-${question.slug}`;

                    switch (question.slug) {
                        case 'quantity':
                            return (
                                <Field
                                    key={question.id}
                                    id={field}
                                    label={label('quantity')}
                                    optional={!question.required}
                                    error={error('quantity')}
                                >
                                    <input
                                        id={field}
                                        type="number"
                                        min={1}
                                        max={9999}
                                        required={question.required}
                                        value={item.quantity}
                                        onChange={(event) =>
                                            onChange({
                                                quantity: event.target.value,
                                            })
                                        }
                                        className={inputClass}
                                    />
                                </Field>
                            );
                        case 'slab_size':
                            return (
                                <Field
                                    key={question.id}
                                    id={field}
                                    label={label('slab_size')}
                                    optional={!question.required}
                                    hint={product?.size_note ?? undefined}
                                    error={error('width')}
                                    className="col-span-2"
                                >
                                    <Select
                                        id={field}
                                        required={question.required}
                                        value={
                                            customSize
                                                ? CUSTOM_SIZE
                                                : pickedSize
                                        }
                                        onChange={(event) => {
                                            const next = event.target.value;
                                            setCustomSize(next === CUSTOM_SIZE);
                                            const [width, length, unit] =
                                                next === CUSTOM_SIZE ||
                                                next === ''
                                                    ? ['', '', 'cm']
                                                    : next.split('|');
                                            onChange({
                                                width,
                                                length,
                                                size_unit: unit,
                                                thickness: '',
                                                thickness_unit: '',
                                            });
                                        }}
                                    >
                                        <option value="">Pick a size</option>
                                        {sizes.map((size) => (
                                            <option
                                                key={sizeKey(size)}
                                                value={sizeKey(size)}
                                            >
                                                {plain(size.width)} x{' '}
                                                {plain(size.length)} {size.unit}
                                            </option>
                                        ))}
                                        <option value={CUSTOM_SIZE}>
                                            {question.custom_label ?? 'Other'}
                                        </option>
                                    </Select>
                                    {customSize && (
                                        <div className="grid grid-cols-[1fr_1fr_88px] gap-2">
                                            {(
                                                [
                                                    ['width', 'Width'],
                                                    ['length', 'Length'],
                                                ] as const
                                            ).map(([name, words]) => (
                                                <input
                                                    key={name}
                                                    type="number"
                                                    min={0}
                                                    step="0.01"
                                                    required
                                                    aria-label={words}
                                                    placeholder={words}
                                                    value={item[name]}
                                                    onChange={(event) =>
                                                        onChange({
                                                            [name]: event.target
                                                                .value,
                                                        })
                                                    }
                                                    className={inputClass}
                                                />
                                            ))}
                                            <Select
                                                aria-label="Unit"
                                                value={item.size_unit || 'cm'}
                                                onChange={(event) =>
                                                    onChange({
                                                        size_unit:
                                                            event.target.value,
                                                    })
                                                }
                                            >
                                                {['cm', 'm', 'in', 'ft'].map(
                                                    (unit) => (
                                                        <option key={unit}>
                                                            {unit}
                                                        </option>
                                                    ),
                                                )}
                                            </Select>
                                        </div>
                                    )}
                                </Field>
                            );
                        case 'thickness':
                            return (
                                <Field
                                    key={question.id}
                                    id={field}
                                    label={label('thickness')}
                                    optional={!question.required}
                                    error={error('thickness')}
                                >
                                    {thicknesses.length === 0 ? (
                                        <p
                                            id={field}
                                            className="flex min-h-11 items-center text-quiet"
                                        >
                                            To be advised by Regray
                                        </p>
                                    ) : (
                                        <Select
                                            id={field}
                                            required={question.required}
                                            value={
                                                item.thickness === ''
                                                    ? ''
                                                    : `${plain(item.thickness)}|${item.thickness_unit}`
                                            }
                                            onChange={(event) => {
                                                const [thickness, unit] =
                                                    event.target.value.split(
                                                        '|',
                                                    );
                                                onChange({
                                                    thickness: thickness ?? '',
                                                    thickness_unit: unit ?? '',
                                                });
                                            }}
                                        >
                                            <option value="">Pick one</option>
                                            {thicknesses.map(([key, one]) => (
                                                <option key={key} value={key}>
                                                    {plain(one.value)}{' '}
                                                    {one.unit}
                                                </option>
                                            ))}
                                        </Select>
                                    )}
                                </Field>
                            );
                        case 'edge_profile':
                        case 'finish': {
                            const name =
                                question.slug === 'finish'
                                    ? 'finish_id'
                                    : 'edge_profile_id';
                            const choices =
                                question.slug === 'finish'
                                    ? listed(options.finishes, type?.finish_ids)
                                    : listed(options.edges, type?.edge_ids);

                            return (
                                <Field
                                    key={question.id}
                                    id={field}
                                    label={question.name}
                                    optional={!question.required}
                                    hint={
                                        choices.find(
                                            (one) =>
                                                String(one.id) === item[name],
                                        )?.description ?? undefined
                                    }
                                    error={error(name)}
                                    className="col-span-2"
                                >
                                    <Select
                                        id={field}
                                        required={question.required}
                                        value={item[name]}
                                        onChange={(event) =>
                                            onChange({
                                                [name]: event.target.value,
                                            })
                                        }
                                    >
                                        <option
                                            value=""
                                            disabled={question.required}
                                        >
                                            {question.required
                                                ? 'Pick one'
                                                : 'Not chosen yet'}
                                        </option>
                                        {choices.map((choice) => (
                                            <option
                                                key={choice.id}
                                                value={choice.id}
                                            >
                                                {choice.name}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                            );
                        }
                        default:
                            return null;
                    }
                })}
                {backlit && (
                    <Field
                        id={`${id}-backlit`}
                        label="Backlit?"
                        error={error('is_backlit')}
                    >
                        <Select
                            id={`${id}-backlit`}
                            required
                            value={item.is_backlit}
                            onChange={(event) =>
                                onChange({ is_backlit: event.target.value })
                            }
                        >
                            <option value="" disabled>
                                Pick one
                            </option>
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </Select>
                    </Field>
                )}
            </div>
        </fieldset>
    );
}
