import { Head, router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { ChevronDown, ChevronUp, Eye, Ban, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useListFilters } from '@/components/admin/ui';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import {
    CheckField,
    ChecksField,
    firstError,
    ImageField,
    LinesField,
    PriceFields,
    SelectField,
    TextAreaField,
    TextField,
    useDrawer,
} from '@/components/admin/catalog/fields';
import {
    ArchivedTable,
    ArchivedWindow,
    CAN_RESTORE,
    CatalogTable,
    FilterSelect,
    ListPaging,
    ListToolbar,
    NameCell,
    RowActions,
    useAsk,
    useRestore,
    ViewFacts,
} from '@/components/admin/catalog/list-parts';
import { catalogCrumbs } from '@/components/admin/catalog/nav';
import {
    dangerItem,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import { FormDialog } from '@/components/staff/supply-window';
import {
    Badge,
    FieldError,
    PageHead,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { services as servicesPage } from '@/routes/admin/catalog';
import {
    archive,
    store,
    switchMethod,
    update,
} from '@/routes/admin/catalog/services';
import type {
    Option,
    Paging as PagingData,
    QuestionOption,
    ServiceChoices,
    ServiceRow,
    ServiceValues,
} from '@/types/catalog';

type Props = {
    filters: { q: string; type: string | null; status: string | null };
    paging: PagingData;
    services: ServiceRow[];
    choices: ServiceChoices;
    units: Option[];
};

const columns: [string, string][] = [
    ['Service', ''],
    ['Service type', 'w-[23%]'],
    ['Price', 'w-[17%]'],
    ['Asks', 'w-[12%]'],
    ['Status', 'w-[10%]'],
    ['Actions', 'w-[132px]'],
];

/** All services: what clients can ask for on the inquiry form. */
export default function Services({
    filters,
    paging,
    services,
    choices,
    units,
}: Props) {
    const { search, find, apply } = useListFilters(servicesPage().url, filters);
    const drawer = useDrawer<ServiceRow>();
    const { ask, dialog } = useAsk();
    const restoring = useRestore();
    const isArchive = filters.status === 'archived';
    const open = drawer.state;

    const turn = (service: ServiceRow, on: boolean) =>
        router.patch(
            switchMethod(service.id).url,
            { on },
            { preserveScroll: true, preserveState: true },
        );
    const askHide = (service: ServiceRow) =>
        ask({
            title: `Hide ${service.name} from the inquiry form?`,
            description:
                'Clients can no longer ask for it. Inquiries that already have it stay as they are.',
            confirm: 'Hide service',
            tone: 'solid',
            onConfirm: () => turn(service, false),
        });
    const askArchive = (service: ServiceRow) =>
        ask(
            service.busy === null
                ? {
                      title: `Archive ${service.name}?`,
                      description: `It leaves this page and the inquiry form. ${CAN_RESTORE}`,
                      confirm: 'Archive service',
                      onConfirm: () =>
                          router.delete(archive(service.id).url, {
                              preserveScroll: true,
                          }),
                  }
                : {
                      title: `${service.name} is still in use`,
                      description: `${service.busy}, so it cannot be archived.${service.active ? ' Hide it from the form instead.' : ''}`,
                      confirm: service.active ? 'Hide instead' : 'Close',
                      tone: 'solid',
                      onConfirm: () => service.active && askHide(service),
                  },
        );
    const askRestore = (service: ServiceRow) =>
        restoring.ask(
            service,
            'service',
            'It returns to this page, hidden. Show it when clients can ask for it again.',
        );

    return (
        <>
            <Head title="Services" />
            <PageHead
                title="Services"
                keepAction
                action={
                    !isArchive && (
                        <StaffButton onClick={drawer.add}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add service
                        </StaffButton>
                    )
                }
            >
                What clients can ask for on the inquiry form.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    id="service-search"
                    label={isArchive ? 'Search by name' : 'Search services'}
                    search={search}
                    onSearch={find}
                >
                    {!isArchive && (
                        <FilterSelect
                            id="service-type"
                            label="Type"
                            all="All service types"
                            value={filters.type}
                            options={choices.service_types}
                            onChange={(type) => apply({ type })}
                        />
                    )}
                    <FilterSelect
                        id="service-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'visible', label: 'Visible' },
                            { value: 'hidden', label: 'Hidden' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        // The archive has no type filter, so it does not keep one.
                        onChange={(status) =>
                            apply(
                                status === 'archived'
                                    ? { status, type: null }
                                    : { status },
                            )
                        }
                    />
                </ListToolbar>

                {isArchive ? (
                    <ArchivedTable
                        label="Archived services"
                        rows={services}
                        empty={
                            filters.q
                                ? 'No archived service matches. Try another search.'
                                : 'No archived services.'
                        }
                        onView={drawer.view}
                        onRestore={askRestore}
                    />
                ) : (
                    <CatalogTable
                        label="Services"
                        columns={columns}
                        minWidth="min-w-[960px]"
                        empty={
                            services.length > 0
                                ? null
                                : filters.q || filters.type || filters.status
                                  ? 'No service matches. Try another search or filter.'
                                  : 'No services yet. Add the first one.'
                        }
                    >
                        {services.map((service) => (
                            <tr key={service.id}>
                                <NameCell
                                    name={service.name}
                                    image={service.image}
                                    note={
                                        service.active && !service.offered
                                            ? 'Not on the form: its type is hidden or it has no stone type'
                                            : undefined
                                    }
                                />
                                <td className="p-3 text-sm break-words">
                                    {service.type}
                                </td>
                                <td className="p-3 text-sm break-words">
                                    {service.price ?? (
                                        <Badge label="No price" tone="amber" />
                                    )}
                                </td>
                                <td className="p-3 text-sm">{service.asks}</td>
                                <td className="p-3">
                                    <ServiceStatus service={service} />
                                </td>
                                <td className="py-3 pr-5 pl-3">
                                    <RowActions
                                        name={service.name}
                                        onView={() => drawer.view(service)}
                                        onEdit={() => drawer.edit(service)}
                                        onArchive={() => askArchive(service)}
                                    >
                                        {service.active ? (
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    askHide(service)
                                                }
                                            >
                                                <Ban
                                                    aria-hidden={true}
                                                    className="size-4"
                                                />
                                                Hide from the form
                                            </DropdownMenuItem>
                                        ) : (
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    turn(service, true)
                                                }
                                            >
                                                <Eye
                                                    aria-hidden={true}
                                                    className="size-4"
                                                />
                                                Show on the form
                                            </DropdownMenuItem>
                                        )}
                                    </RowActions>
                                </td>
                            </tr>
                        ))}
                    </CatalogTable>
                )}
                <ListPaging
                    paging={paging}
                    archived={filters.status === 'archived'}
                />
            </div>

            {open?.mode === 'view' && open.item && !open.item.archived && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={open.item.name}
                    description={open.item.type}
                    processing={false}
                    onClose={drawer.close}
                    onSubmit={drawer.close}
                >
                    <ViewFacts items={facts(open.item, choices)} />
                </CatalogDrawer>
            )}
            <ArchivedWindow
                item={open?.item?.archived ? open.item : null}
                onClose={drawer.close}
                onRestore={() => {
                    drawer.close();

                    if (open?.item) {
                        askRestore(open.item);
                    }
                }}
            />
            {open && open.mode !== 'view' && (
                <ServiceWindow
                    key={open.item?.id ?? 'new'}
                    service={open.item}
                    choices={choices}
                    units={units}
                    onClose={drawer.close}
                />
            )}
            {dialog}
            {restoring.dialog}
        </>
    );
}

function ServiceStatus({ service }: { service: ServiceRow }) {
    return (
        <Badge
            label={service.active ? 'Visible' : 'Hidden'}
            tone={service.active ? 'green' : 'slate'}
        />
    );
}

/** What the view says about a service. */
function facts(
    service: ServiceRow,
    choices: ServiceChoices,
): [string, ReactNode][] {
    const { values } = service;
    const onForm = [
        values.requires_stones && 'stones',
        values.asks_property_type && 'residential or commercial',
        values.offers_backlit && 'backlit',
        values.has_applications && 'which application',
    ]
        .filter(Boolean)
        .join(', ');
    const asks = values.questions
        .flatMap(
            (one) =>
                choices.questions.find((question) => question.value === one.id)
                    ?.label ?? [],
        )
        .join(', ');

    return [
        ['Status', <ServiceStatus key="status" service={service} />],
        [
            'Reaches the client',
            choices.fulfillments.find((one) => one.value === values.fulfillment)
                ?.label,
        ],
        [
            'On the form',
            onForm
                ? onForm.charAt(0).toUpperCase() + onForm.slice(1)
                : 'Only its questions',
        ],
        ['Asks', asks || 'Nothing'],
        ['Is an application', values.is_application ? 'Yes' : 'No'],
        [
            'Lead time',
            values.lead_days === ''
                ? 'Not set'
                : `${values.lead_days} ${values.lead_days === '1' ? 'day' : 'days'}`,
        ],
        ['Price', service.price ?? 'Not set'],
        ['Description', values.description],
    ];
}

const empty: ServiceValues = {
    name: '',
    service_type_id: '',
    description: '',
    features: [],
    requires_stones: true,
    stone_types: [],
    fulfillment: 'installed',
    delivery_note: '',
    schedule_note: '',
    lead_days: '',
    asks_property_type: true,
    offers_backlit: false,
    is_application: false,
    has_applications: false,
    questions: [],
    price: '',
    unit: 'sqm',
    sort_order: '',
};

type Form = ServiceValues & { image: File | null; remove_image: boolean };

/** The window that adds or changes a service. */
function ServiceWindow({
    service,
    choices,
    units,
    onClose,
}: {
    service: ServiceRow | null;
    choices: ServiceChoices;
    units: Option[];
    onClose: () => void;
}) {
    const values = service?.values ?? empty;
    const form = useForm<Form>({
        ...values,
        // One whose type is archived has to be given another.
        service_type_id: choices.service_types.some(
            (type) => type.value === values.service_type_id,
        )
            ? values.service_type_id
            : '',
        image: null,
        remove_image: false,
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const { data } = form;
    /** The question that is looked at, or true while one is being added. */
    const [question, setQuestion] = useState<QuestionOption | true | null>(
        null,
    );
    const asked = data.questions;
    const setAsked = (questions: ServiceValues['questions']) =>
        form.setData('questions', questions);
    const move = (from: number, to: number) => {
        const next = [...asked];
        [next[from], next[to]] = [next[to], next[from]];
        setAsked(next);
    };

    return (
        <>
            <CatalogDrawer
                open
                wide
                className="sm:max-w-[912px]"
                mode={service === null ? 'add' : 'edit'}
                title={
                    service === null ? 'Add service' : `Edit ${service.name}`
                }
                confirm={service === null ? 'Add service' : 'Save service'}
                processing={form.processing}
                onClose={onClose}
                onSubmit={() =>
                    form.submit(
                        service === null ? store() : update(service.id),
                        {
                            preserveScroll: true,
                            onSuccess: unlessBlocked(onClose),
                        },
                    )
                }
            >
                <div className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                    <div className="flex min-w-0 flex-col gap-5">
                        <TextField
                            id="service-name"
                            label="Name"
                            value={data.name}
                            onChange={(name) => form.setData('name', name)}
                            error={errors.name}
                            required
                            max={150}
                        />
                        <SelectField
                            id="service-type-id"
                            label="Service type"
                            value={data.service_type_id}
                            options={choices.service_types}
                            onChange={(type) =>
                                form.setData('service_type_id', type)
                            }
                            error={errors.service_type_id}
                            placeholder="Choose a service type"
                            required
                        />
                        <TextAreaField
                            id="service-description"
                            label="Description"
                            value={data.description}
                            onChange={(description) =>
                                form.setData('description', description)
                            }
                            error={errors.description}
                            required
                            max={500}
                            hint="Up to 500 characters."
                        />
                        <LinesField
                            id="service-features"
                            label="What it includes, one on each line"
                            lines={values.features}
                            onChange={(features) =>
                                form.setData('features', features)
                            }
                            error={firstError(errors, 'features')}
                            hint="Up to 8 lines."
                        />
                        <ImageField
                            label="Picture"
                            current={service?.image ?? null}
                            file={data.image}
                            onChange={(file) => form.setData('image', file)}
                            removed={data.remove_image}
                            onRemove={(removed) =>
                                form.setData('remove_image', removed)
                            }
                            error={errors.image}
                        />
                        <TextAreaField
                            id="service-delivery"
                            label="Delivery line"
                            value={data.delivery_note}
                            onChange={(note) =>
                                form.setData('delivery_note', note)
                            }
                            error={errors.delivery_note}
                            max={500}
                            hint="Shown on the form where it asks for the delivery."
                        />
                        <TextAreaField
                            id="service-schedule"
                            label="Date line"
                            value={data.schedule_note}
                            onChange={(note) =>
                                form.setData('schedule_note', note)
                            }
                            error={errors.schedule_note}
                            max={500}
                            hint="Shown on the form where it asks for the date."
                        />
                        <TextField
                            id="service-order"
                            type="number"
                            label="Display order"
                            value={data.sort_order}
                            onChange={(order) =>
                                form.setData('sort_order', order)
                            }
                            error={errors.sort_order}
                            hint="Lower comes first."
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-5">
                        <div className="grid grid-cols-2 items-end gap-4">
                            <SelectField
                                id="service-fulfillment"
                                label="How it reaches the client"
                                value={data.fulfillment}
                                options={choices.fulfillments}
                                onChange={(fulfillment) =>
                                    form.setData('fulfillment', fulfillment)
                                }
                                error={errors.fulfillment}
                                required
                            />
                            <TextField
                                id="service-lead"
                                type="number"
                                label="Lead time in days"
                                value={data.lead_days}
                                onChange={(days) =>
                                    form.setData('lead_days', days)
                                }
                                error={errors.lead_days}
                            />
                        </div>
                        <PriceFields
                            id="service"
                            price={data.price}
                            unit={data.unit}
                            units={units}
                            onChange={(next) =>
                                form.setData({ ...data, ...next })
                            }
                            errors={errors}
                            hint="Clients never see it."
                        />
                        <fieldset className="min-w-0">
                            <legend className="mb-1 text-sm font-semibold">
                                On the form
                            </legend>
                            <CheckField
                                label="Needs stones"
                                checked={data.requires_stones}
                                onChange={(on) =>
                                    form.setData('requires_stones', on)
                                }
                                error={errors.requires_stones}
                            />
                            <CheckField
                                label="Asks residential or commercial"
                                checked={data.asks_property_type}
                                onChange={(on) =>
                                    form.setData('asks_property_type', on)
                                }
                                error={errors.asks_property_type}
                            />
                            <CheckField
                                label="Offers backlit"
                                checked={data.offers_backlit}
                                onChange={(on) =>
                                    form.setData('offers_backlit', on)
                                }
                                error={errors.offers_backlit}
                            />
                            <CheckField
                                label="Is an application"
                                checked={data.is_application}
                                onChange={(on) =>
                                    form.setData('is_application', on)
                                }
                                error={errors.is_application}
                            />
                            <CheckField
                                label="Asks which application"
                                checked={data.has_applications}
                                onChange={(on) =>
                                    form.setData('has_applications', on)
                                }
                                error={errors.has_applications}
                            />
                        </fieldset>
                        {data.requires_stones && (
                            <ChecksField
                                label="Stone types it is made from"
                                options={choices.stone_types}
                                value={data.stone_types}
                                onChange={(types) =>
                                    form.setData('stone_types', types)
                                }
                                error={firstError(errors, 'stone_types')}
                                split
                            />
                        )}
                        <div className="flex min-w-0 flex-col gap-2">
                            <h3 className="text-sm font-semibold">
                                Questions it asks, in order
                            </h3>
                            {asked.length > 0 && (
                                <div className="overflow-hidden rounded-md border border-neutral-200">
                                    <table className="w-full table-fixed border-collapse text-sm">
                                        <thead>
                                            <tr className="border-b border-neutral-200">
                                                <th
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'pl-5',
                                                    )}
                                                >
                                                    Question
                                                </th>
                                                <th
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'w-[24%]',
                                                    )}
                                                >
                                                    Required
                                                </th>
                                                <th
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'w-[30%] pr-5 text-right',
                                                    )}
                                                >
                                                    Actions
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-neutral-200">
                                            {asked.map((one, index) => {
                                                const about =
                                                    choices.questions.find(
                                                        (option) =>
                                                            option.value ===
                                                            one.id,
                                                    );
                                                const name =
                                                    about?.label ??
                                                    'No longer listed';

                                                return (
                                                    <tr key={one.id}>
                                                        <th
                                                            scope="row"
                                                            className="py-3 pr-3 pl-5 text-left font-semibold break-words"
                                                        >
                                                            {name}
                                                        </th>
                                                        <td className="py-3">
                                                            <label className="grid size-11 cursor-pointer place-items-center">
                                                                <input
                                                                    type="checkbox"
                                                                    aria-label={`${name} is required`}
                                                                    checked={
                                                                        one.required
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setAsked(
                                                                            asked.map(
                                                                                (
                                                                                    other,
                                                                                    at,
                                                                                ) =>
                                                                                    at ===
                                                                                    index
                                                                                        ? {
                                                                                              ...other,
                                                                                              required:
                                                                                                  event
                                                                                                      .target
                                                                                                      .checked,
                                                                                          }
                                                                                        : other,
                                                                            ),
                                                                        )
                                                                    }
                                                                    className="size-5 cursor-pointer accent-neutral-900 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2"
                                                                />
                                                            </label>
                                                        </td>
                                                        <td className="py-3 pr-5 pl-3">
                                                            <div className="flex justify-end">
                                                                <ViewButton
                                                                    name={name}
                                                                    disabled={
                                                                        !about
                                                                    }
                                                                    onClick={() =>
                                                                        setQuestion(
                                                                            about ??
                                                                                null,
                                                                        )
                                                                    }
                                                                />
                                                                <RowMenu
                                                                    name={name}
                                                                >
                                                                    <DropdownMenuItem
                                                                        disabled={
                                                                            index ===
                                                                            0
                                                                        }
                                                                        onSelect={() =>
                                                                            move(
                                                                                index,
                                                                                index -
                                                                                    1,
                                                                            )
                                                                        }
                                                                    >
                                                                        <ChevronUp
                                                                            aria-hidden={
                                                                                true
                                                                            }
                                                                            className="size-4"
                                                                        />
                                                                        Move up
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuItem
                                                                        disabled={
                                                                            index ===
                                                                            asked.length -
                                                                                1
                                                                        }
                                                                        onSelect={() =>
                                                                            move(
                                                                                index,
                                                                                index +
                                                                                    1,
                                                                            )
                                                                        }
                                                                    >
                                                                        <ChevronDown
                                                                            aria-hidden={
                                                                                true
                                                                            }
                                                                            className="size-4"
                                                                        />
                                                                        Move
                                                                        down
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuItem
                                                                        onSelect={() =>
                                                                            setAsked(
                                                                                asked.filter(
                                                                                    (
                                                                                        _,
                                                                                        at,
                                                                                    ) =>
                                                                                        at !==
                                                                                        index,
                                                                                ),
                                                                            )
                                                                        }
                                                                        className={
                                                                            dangerItem
                                                                        }
                                                                    >
                                                                        <Trash2
                                                                            aria-hidden={
                                                                                true
                                                                            }
                                                                            className="size-4"
                                                                        />
                                                                        Remove
                                                                        from
                                                                        this
                                                                        service
                                                                    </DropdownMenuItem>
                                                                </RowMenu>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <FieldError
                                message={firstError(errors, 'questions')}
                            />
                            <StaffButton
                                variant="outline"
                                size="small"
                                className="min-h-11 self-start"
                                onClick={() => setQuestion(true)}
                            >
                                Add a question
                            </StaffButton>
                        </div>
                    </div>
                </div>
            </CatalogDrawer>
            {/* Beside the window, as a form inside it would save the service too. */}
            {question === true && (
                <AddQuestion
                    service={data.name}
                    options={choices.questions.filter(
                        (option) =>
                            !asked.some((one) => one.id === option.value) &&
                            (data.requires_stones || option.scope !== 'stone'),
                    )}
                    onClose={() => setQuestion(null)}
                    onAdd={(one) => {
                        setAsked([...asked, one]);
                        setQuestion(null);
                    }}
                />
            )}
            {question !== null && question !== true && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={question.label}
                    description={
                        question.scope === 'stone'
                            ? 'Asked on each stone'
                            : 'Asked for the project'
                    }
                    processing={false}
                    onClose={() => setQuestion(null)}
                    onSubmit={() => setQuestion(null)}
                >
                    <ViewFacts items={[['Answer', question.answer]]} />
                </CatalogDrawer>
            )}
        </>
    );
}

/** Picks a question the service does not ask yet. It is saved with the service. */
function AddQuestion({
    service,
    options,
    onClose,
    onAdd,
}: {
    service: string;
    options: Option[];
    onClose: () => void;
    onAdd: (question: ServiceValues['questions'][number]) => void;
}) {
    const [id, setId] = useState('');
    const [required, setRequired] = useState(false);

    return (
        <FormDialog
            title="Add a question"
            description={service ? `To ${service}` : undefined}
            confirm="Add question"
            back="Cancel"
            className="sm:max-w-[432px]"
            processing={false}
            disabled={id === ''}
            onOpenChange={onClose}
            onSubmit={() => onAdd({ id, required })}
        >
            <SelectField
                id="service-question"
                label="Question"
                value={id}
                options={options}
                onChange={setId}
                placeholder={
                    options.length > 0
                        ? 'Choose a question'
                        : 'It asks every question already'
                }
                required
            />
            <CheckField
                label="The client must answer it"
                checked={required}
                onChange={setRequired}
            />
        </FormDialog>
    );
}

Services.layout = {
    breadcrumbs: catalogCrumbs('Services', servicesPage().url, 'services'),
};
