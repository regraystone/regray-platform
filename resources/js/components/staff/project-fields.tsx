import { Trash2, X } from 'lucide-react';
import { useCallback } from 'react';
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

export type ProjectItem = {
    /** Set once it is saved. */
    id?: number;
    product_id: number;
    /** Shown on the page only. */
    name: string;
    finish_id: string;
    edge_profile_id: string;
    width: string;
    length: string;
    thickness: string;
    quantity: string;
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
    brand_ids: number[];
    items: ProjectItem[];
    answers: Record<string, Answer>;
    /** Files it already has. */
    saved_files: PrivateFile[];
    files: File[];
};

export type ProjectOptions = {
    services: {
        id: number;
        name: string;
        type: string;
        requires_stones: boolean;
        is_application: boolean;
        has_applications: boolean;
        questions: { id: number; required: boolean }[];
    }[];
    questions: Question[];
    products: {
        id: number;
        name: string;
        type: string;
        brand: string | null;
    }[];
    brands: { id: number; name: string }[];
    finishes: { id: number; name: string }[];
    edges: { id: number; name: string }[];
};

export const emptyProject = (): Project => ({
    key: Math.random().toString(36).slice(2),
    name: '',
    service_id: '',
    application_id: '',
    wants_stone_advice: false,
    notes: '',
    brand_ids: [],
    items: [],
    answers: {},
    saved_files: [],
    files: [],
});

type Product = ProjectOptions['products'][number];

/** One project of an inquiry: its service, stones or furniture, notes and files. */
export function ProjectFields({
    index,
    project,
    options,
    errors,
    onChange,
    onRemove,
}: {
    index: number;
    project: Project;
    options: ProjectOptions;
    errors: Record<string, string | undefined>;
    onChange: (changes: Partial<Project>) => void;
    onRemove: (() => void) | null;
}) {
    const id = (name: string) => `project-${index}-${name}`;
    const error = (name: string) => errors[`projects.${index}.${name}`];
    const service = options.services.find(
        (option) => String(option.id) === project.service_id,
    );
    const application = service?.has_applications
        ? options.services.find(
              (option) => String(option.id) === project.application_id,
          )
        : undefined;
    const questions = (application ?? service)?.questions.flatMap((asked) => {
        const question = options.questions.find(({ id }) => id === asked.id);

        return question ? [{ ...question, required: asked.required }] : [];
    });
    const services = options.services.filter(
        (option) => !option.is_application,
    );
    const types = [...new Set(services.map((option) => option.type))];
    const { products } = options;

    const searchProducts = useCallback(
        (text: string) => {
            const words = text.toLowerCase().split(/\s+/);

            return Promise.resolve(
                products
                    .filter((product) => {
                        const name =
                            `${product.name} ${product.brand ?? ''}`.toLowerCase();

                        return words.every((word) => name.includes(word));
                    })
                    .slice(0, 15),
            );
        },
        [products],
    );

    const changeItem = (at: number, changes: Partial<ProjectItem>) =>
        onChange({
            items: project.items.map((item, position) =>
                position === at ? { ...item, ...changes } : item,
            ),
        });

    const fileError = Object.entries(errors).find(([key]) =>
        key.startsWith(`projects.${index}.files`),
    )?.[1];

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
            <div className="flex flex-col gap-4 p-4 lg:p-5">
                <div className="grid gap-4 lg:grid-cols-2">
                    <Field
                        id={id('name')}
                        label="Project name"
                        error={error('name')}
                    >
                        <input
                            id={id('name')}
                            required
                            maxLength={150}
                            placeholder="Kitchen counter"
                            value={project.name}
                            onChange={(event) =>
                                onChange({ name: event.target.value })
                            }
                            aria-invalid={!!error('name')}
                            className={inputClass}
                        />
                    </Field>
                    <Field
                        id={id('service')}
                        label="Service"
                        error={error('service_id')}
                    >
                        <Select
                            id={id('service')}
                            required
                            value={project.service_id}
                            onChange={(event) =>
                                onChange({
                                    service_id: event.target.value,
                                    application_id: '',
                                })
                            }
                            aria-invalid={!!error('service_id')}
                        >
                            <option value="" disabled>
                                Pick the service
                            </option>
                            {types.map((type) => (
                                <optgroup key={type} label={type}>
                                    {services
                                        .filter(
                                            (option) => option.type === type,
                                        )
                                        .map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.name}
                                            </option>
                                        ))}
                                </optgroup>
                            ))}
                        </Select>
                    </Field>
                    {service?.has_applications && (
                        <Field
                            id={id('application')}
                            label="Where the stone goes"
                            error={error('application_id')}
                        >
                            <Select
                                id={id('application')}
                                required
                                value={project.application_id}
                                onChange={(event) =>
                                    onChange({
                                        application_id: event.target.value,
                                    })
                                }
                                aria-invalid={!!error('application_id')}
                            >
                                <option value="" disabled>
                                    Pick one
                                </option>
                                {options.services
                                    .filter((option) => option.is_application)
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
                    <QuestionFields
                        idPrefix={id('question')}
                        questions={questions ?? []}
                        answers={project.answers}
                        errors={(question) => error(`answers.${question}`)}
                        onChange={(answers) => onChange({ answers })}
                    />
                </div>

                <div className="flex flex-col gap-3">
                    <label htmlFor={id('product')} className={labelClass}>
                        Stones or furniture
                    </label>
                    <SearchBox<Product>
                        id={id('product')}
                        placeholder="Search a stone or a piece of furniture to add"
                        search={searchProducts}
                        clearOnPick
                        optionKey={(product) => product.id}
                        optionLabel={(product) => product.name}
                        optionNote={(product) => product.brand}
                        onPick={(product) =>
                            onChange({
                                items: [
                                    ...project.items,
                                    {
                                        product_id: product.id,
                                        name: product.name,
                                        finish_id: '',
                                        edge_profile_id: '',
                                        width: '',
                                        length: '',
                                        thickness: '',
                                        quantity: '1',
                                    },
                                ],
                            })
                        }
                        invalid={!!error('items')}
                    />
                    {project.items.map((item, at) => (
                        <fieldset
                            key={`${item.product_id}-${at}`}
                            className="relative min-w-0 rounded-md border border-neutral-200 p-4 pt-3"
                        >
                            <legend className="sr-only">{item.name}</legend>
                            <div className="mb-2 flex items-center justify-between gap-2">
                                <p className="font-semibold">{item.name}</p>
                                <button
                                    type="button"
                                    aria-label={`Remove ${item.name}`}
                                    onClick={() =>
                                        onChange({
                                            items: project.items.filter(
                                                (_, position) =>
                                                    position !== at,
                                            ),
                                        })
                                    }
                                    className="-mr-2 grid size-9 cursor-pointer place-items-center rounded-md hover:bg-neutral-100"
                                >
                                    <X aria-hidden={true} className="size-4" />
                                </button>
                            </div>
                            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                                {(
                                    [
                                        ['quantity', 'Quantity', '1'],
                                        ['width', 'Width (cm)', '0.01'],
                                        ['length', 'Length (cm)', '0.01'],
                                        ['thickness', 'Thickness (mm)', '0.01'],
                                    ] as const
                                ).map(([name, label, step]) => (
                                    <Field
                                        key={name}
                                        id={id(`item-${at}-${name}`)}
                                        label={label}
                                        error={error(`items.${at}.${name}`)}
                                    >
                                        <input
                                            id={id(`item-${at}-${name}`)}
                                            type="number"
                                            min={step}
                                            step={step}
                                            required={name === 'quantity'}
                                            value={item[name]}
                                            onChange={(event) =>
                                                changeItem(at, {
                                                    [name]: event.target.value,
                                                })
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                ))}
                                {(
                                    [
                                        [
                                            'finish_id',
                                            'Finish',
                                            options.finishes,
                                        ],
                                        [
                                            'edge_profile_id',
                                            'Edge profile',
                                            options.edges,
                                        ],
                                    ] as const
                                ).map(([name, label, choices]) => (
                                    <Field
                                        key={name}
                                        id={id(`item-${at}-${name}`)}
                                        label={label}
                                        className="col-span-2"
                                        error={error(`items.${at}.${name}`)}
                                    >
                                        <Select
                                            id={id(`item-${at}-${name}`)}
                                            value={item[name]}
                                            onChange={(event) =>
                                                changeItem(at, {
                                                    [name]: event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                Not chosen yet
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
                                ))}
                            </div>
                        </fieldset>
                    ))}
                    <label className="flex min-h-11 cursor-pointer items-center gap-3">
                        <input
                            type="checkbox"
                            checked={project.wants_stone_advice}
                            onChange={(event) =>
                                onChange({
                                    wants_stone_advice: event.target.checked,
                                })
                            }
                            className="size-5 accent-neutral-900"
                        />
                        They want Regray to recommend a stone
                    </label>
                    <FieldError message={error('items')} />
                </div>

                {options.brands.length > 0 && (
                    <fieldset>
                        <legend className={labelClass}>Preferred brands</legend>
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
                                            onChange({
                                                brand_ids: event.target.checked
                                                    ? [
                                                          ...project.brand_ids,
                                                          brand.id,
                                                      ]
                                                    : project.brand_ids.filter(
                                                          (picked) =>
                                                              picked !==
                                                              brand.id,
                                                      ),
                                            })
                                        }
                                        className="size-5 accent-neutral-900"
                                    />
                                    {brand.name}
                                </label>
                            ))}
                        </div>
                        <p className="text-xs text-quiet">Optional</p>
                    </fieldset>
                )}

                <Field
                    id={id('notes')}
                    label="Notes"
                    optional
                    error={error('notes')}
                >
                    <textarea
                        id={id('notes')}
                        rows={3}
                        maxLength={2000}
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
                                        saved_files: project.saved_files.filter(
                                            (saved) => saved.id !== file.id,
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
                    onChange={(files) => onChange({ files })}
                    error={fileError}
                />
            </div>
        </section>
    );
}
