import { Head, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, X } from 'lucide-react';
import { useListFilters } from '@/components/admin/ui';
import {
    CatalogDrawer,
    DrawerSection,
} from '@/components/admin/catalog/drawer';
import type { DrawerMode } from '@/components/admin/catalog/drawer';
import {
    ImageField,
    PickField,
    RowInput,
    RowsField,
    SelectField,
    SmallButton,
    SwitchButton,
    SwitchField,
    TextAreaField,
    TextField,
    useDrawer,
} from '@/components/admin/catalog/fields';
import {
    CatalogTable,
    FilterSelect,
    ListToolbar,
    NameCell,
    RowActions,
    RowSwitch,
    useArchive,
} from '@/components/admin/catalog/list-parts';
import { CatalogHead, catalogCrumbs } from '@/components/admin/catalog/nav';
import { Paging } from '@/components/staff/paging';
import { Select } from '@/components/staff/select';
import { Badge, Field, StaffButton } from '@/components/staff/ui';
import { services as servicesPage } from '@/routes/admin/catalog';
import {
    archive,
    store,
    switchMethod,
    update,
} from '@/routes/admin/catalog/services';
import type {
    Paging as PagingData,
    ServiceChoices,
    ServiceRow,
    ServiceValues,
} from '@/types/catalog';

type Props = {
    filters: { q: string; type: string | null; status: string | null };
    paging: PagingData;
    services: ServiceRow[];
    choices: ServiceChoices;
};

const columns: [string, string][] = [
    ['Service', ''],
    ['Service type', 'w-[16%]'],
    ['Details', 'w-[26%]'],
    ['Status', 'w-[170px]'],
    ['', 'w-[148px]'],
];

/** All services: what clients can ask for on the inquiry form. */
export default function Services({
    filters,
    paging,
    services,
    choices,
}: Props) {
    const { search, find, apply } = useListFilters(servicesPage().url, filters);
    const drawer = useDrawer<ServiceRow>();
    const archiving = useArchive();

    return (
        <>
            <Head title="All services" />
            <CatalogHead
                title="Services"
                section="services"
                current="all"
                action={
                    <StaffButton onClick={drawer.add}>
                        <Plus aria-hidden={true} className="size-4" />
                        Add service
                    </StaffButton>
                }
            >
                What clients can ask for on the inquiry form. A service is
                offered only while it and its service type are visible.
            </CatalogHead>

            <div className="flex flex-col gap-4">
                <ListToolbar
                    id="service-search"
                    label="Search by name or description"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="service-type"
                        label="Service type"
                        all="All service types"
                        value={filters.type}
                        options={choices.service_types}
                        onChange={(type) => apply({ type })}
                    />
                    <FilterSelect
                        id="service-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'visible', label: 'Visible' },
                            { value: 'hidden', label: 'Hidden' },
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                <CatalogTable
                    label="Services"
                    columns={columns}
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
                                {service.details}
                            </td>
                            <td className="p-3">
                                <span className="flex items-center gap-2">
                                    <RowSwitch
                                        name={service.name}
                                        on={service.active}
                                        route={switchMethod(service.id)}
                                    />
                                    <Badge
                                        label={
                                            service.active
                                                ? 'Visible'
                                                : 'Hidden'
                                        }
                                        tone={
                                            service.active ? 'green' : 'slate'
                                        }
                                    />
                                </span>
                            </td>
                            <td className="py-3 pr-5 pl-3">
                                <RowActions
                                    name={service.name}
                                    onView={() => drawer.view(service)}
                                    onEdit={() => drawer.edit(service)}
                                    onArchive={() =>
                                        archiving.ask(
                                            service.name,
                                            archive(service.id),
                                        )
                                    }
                                />
                            </td>
                        </tr>
                    ))}
                </CatalogTable>
                <Paging paging={paging} list="catalog-list" />
            </div>

            {drawer.state && (
                <ServiceDrawer
                    key={drawer.state.item?.id ?? 'new'}
                    mode={drawer.state.mode}
                    service={drawer.state.item}
                    choices={choices}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                />
            )}
            {archiving.dialog}
        </>
    );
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
    is_active: true,
    sort_order: '',
};

type Form = ServiceValues & { image: File | null; remove_image: boolean };

function ServiceDrawer({
    mode,
    service,
    choices,
    onClose,
    onEdit,
}: {
    mode: DrawerMode;
    service: ServiceRow | null;
    choices: ServiceChoices;
    onClose: () => void;
    onEdit: () => void;
}) {
    const form = useForm<Form>({
        ...(service?.values ?? empty),
        image: null,
        remove_image: false,
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const asked = form.data.questions;
    const left = choices.questions.filter(
        (question) =>
            !asked.some((one) => one.id === question.value) &&
            (form.data.requires_stones || question.scope !== 'stone'),
    );
    const setAsked = (questions: ServiceValues['questions']) =>
        form.setData('questions', questions);
    const move = (from: number, to: number) => {
        const next = [...asked];
        [next[from], next[to]] = [next[to], next[from]];
        setAsked(next);
    };

    return (
        <CatalogDrawer
            open
            mode={mode}
            title={service === null ? 'Add a service' : service.name}
            processing={form.processing}
            onClose={onClose}
            onEdit={onEdit}
            onSubmit={() =>
                form.submit(service === null ? store() : update(service.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <DrawerSection title="Identity">
                <TextField
                    id="service-name"
                    label="Name"
                    value={form.data.name}
                    onChange={(name) => form.setData('name', name)}
                    error={errors.name}
                    required
                    max={150}
                />
                <SelectField
                    id="service-type-id"
                    label="Service type"
                    value={form.data.service_type_id}
                    options={choices.service_types}
                    onChange={(type) => form.setData('service_type_id', type)}
                    error={errors.service_type_id}
                    placeholder="Choose a service type"
                    required
                />
                <TextAreaField
                    id="service-description"
                    label="Description"
                    value={form.data.description}
                    onChange={(description) =>
                        form.setData('description', description)
                    }
                    error={errors.description}
                    required
                    max={500}
                    hint="Up to 500 characters."
                />
            </DrawerSection>

            <DrawerSection title="Images">
                <ImageField
                    label="Picture"
                    current={service?.image ?? null}
                    file={form.data.image}
                    onChange={(file) => form.setData('image', file)}
                    removed={form.data.remove_image}
                    onRemove={(removed) =>
                        form.setData('remove_image', removed)
                    }
                    error={errors.image}
                />
            </DrawerSection>

            <DrawerSection title="Details">
                <RowsField
                    label="What it includes"
                    rows={form.data.features}
                    onChange={(features) => form.setData('features', features)}
                    blank={() => ''}
                    addLabel="Add a line"
                    max={8}
                    hint="Up to 8 lines, shown under it on the inquiry form."
                    error={errors.features}
                    render={(line, change, index) => (
                        <RowInput
                            label={`Line ${index + 1}`}
                            value={line}
                            max={255}
                            onChange={change}
                            error={errors[`features.${index}`]}
                        />
                    )}
                />
                <SwitchField
                    id="service-stones"
                    label="Needs stones"
                    hint="Its inquiry asks for stone rows."
                    checked={form.data.requires_stones}
                    onChange={(on) => form.setData('requires_stones', on)}
                    error={errors.requires_stones}
                />
                {form.data.requires_stones && (
                    <PickField
                        id="service-stone-types"
                        label="Made from these stone types"
                        options={choices.stone_types}
                        value={form.data.stone_types}
                        onChange={(types) => form.setData('stone_types', types)}
                        error={errors.stone_types}
                        addLabel="Add a stone type"
                    />
                )}
                <SelectField
                    id="service-fulfillment"
                    label="How it reaches the client"
                    value={form.data.fulfillment}
                    options={choices.fulfillments}
                    onChange={(fulfillment) =>
                        form.setData('fulfillment', fulfillment)
                    }
                    error={errors.fulfillment}
                    required
                />
                <TextAreaField
                    id="service-delivery"
                    label="Delivery line"
                    value={form.data.delivery_note}
                    onChange={(note) => form.setData('delivery_note', note)}
                    error={errors.delivery_note}
                    max={500}
                />
                <TextAreaField
                    id="service-schedule"
                    label="Date line"
                    value={form.data.schedule_note}
                    onChange={(note) => form.setData('schedule_note', note)}
                    error={errors.schedule_note}
                    max={500}
                />
                <TextField
                    id="service-lead"
                    type="number"
                    label="Lead time in days"
                    value={form.data.lead_days}
                    onChange={(days) => form.setData('lead_days', days)}
                    error={errors.lead_days}
                    hint="0 to 365."
                />
                <SwitchField
                    id="service-property"
                    label="Asks residential or commercial"
                    checked={form.data.asks_property_type}
                    onChange={(on) => form.setData('asks_property_type', on)}
                    error={errors.asks_property_type}
                />
                <SwitchField
                    id="service-backlit"
                    label="Offers backlit"
                    checked={form.data.offers_backlit}
                    onChange={(on) => form.setData('offers_backlit', on)}
                    error={errors.offers_backlit}
                />
                <SwitchField
                    id="service-application"
                    label="Is an application"
                    hint="Offered under the services that ask which application, such as Flooring."
                    checked={form.data.is_application}
                    onChange={(on) => form.setData('is_application', on)}
                    error={errors.is_application}
                />
                <SwitchField
                    id="service-applications"
                    label="Asks which application"
                    checked={form.data.has_applications}
                    onChange={(on) => form.setData('has_applications', on)}
                    error={errors.has_applications}
                    disabled={form.data.is_application}
                />
            </DrawerSection>

            <DrawerSection title="Questions">
                <Field
                    id="service-question-add"
                    label="The questions it asks"
                    error={
                        errors.questions ??
                        Object.entries(errors).find(([key]) =>
                            key.startsWith('questions.'),
                        )?.[1]
                    }
                    hint="In the order the client sees them."
                >
                    {asked.length > 0 && (
                        <ul className="flex flex-col divide-y divide-neutral-200 border border-neutral-200">
                            {asked.map((one, index) => {
                                const question = choices.questions.find(
                                    (option) => option.value === one.id,
                                );
                                const name =
                                    question?.label ?? 'No longer listed';

                                return (
                                    <li
                                        key={one.id}
                                        className="flex min-h-11 items-center gap-1 py-1 pr-1 pl-3 text-sm"
                                    >
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate">
                                                {name}
                                            </span>
                                            <span className="block text-[12px] text-quiet">
                                                {question?.scope === 'stone'
                                                    ? 'On each stone row'
                                                    : 'For the project'}{' '}
                                                · {question?.answer}
                                            </span>
                                        </span>
                                        <span className="text-[12px] text-quiet">
                                            Required
                                        </span>
                                        <SwitchButton
                                            on={one.required}
                                            label={`${name} is required`}
                                            onClick={() =>
                                                setAsked(
                                                    asked.map((other, at) =>
                                                        at === index
                                                            ? {
                                                                  ...other,
                                                                  required:
                                                                      !other.required,
                                                              }
                                                            : other,
                                                    ),
                                                )
                                            }
                                        />
                                        <SmallButton
                                            label={`Move ${name} up`}
                                            disabled={index === 0}
                                            onClick={() =>
                                                move(index, index - 1)
                                            }
                                        >
                                            <ArrowUp
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </SmallButton>
                                        <SmallButton
                                            label={`Move ${name} down`}
                                            disabled={
                                                index === asked.length - 1
                                            }
                                            onClick={() =>
                                                move(index, index + 1)
                                            }
                                        >
                                            <ArrowDown
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </SmallButton>
                                        <SmallButton
                                            label={`Remove ${name}`}
                                            onClick={() =>
                                                setAsked(
                                                    asked.filter(
                                                        (_, at) => at !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <X
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </SmallButton>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    {left.length > 0 && (
                        <Select
                            id="service-question-add"
                            value=""
                            onChange={(event) =>
                                event.target.value &&
                                setAsked([
                                    ...asked,
                                    { id: event.target.value, required: true },
                                ])
                            }
                        >
                            <option value="">Add a question</option>
                            {left.map((question) => (
                                <option
                                    key={question.value}
                                    value={question.value}
                                >
                                    {question.label}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
            </DrawerSection>

            <DrawerSection title="Display">
                <SwitchField
                    id="service-active"
                    label="Visible"
                    hint="Offered on the inquiry form while its service type is visible too."
                    checked={form.data.is_active}
                    onChange={(on) => form.setData('is_active', on)}
                    error={errors.is_active}
                />
                <TextField
                    id="service-order"
                    type="number"
                    label="Display order"
                    value={form.data.sort_order}
                    onChange={(order) => form.setData('sort_order', order)}
                    error={errors.sort_order}
                    hint="Lower comes first. Left empty, a new one goes last."
                />
            </DrawerSection>
        </CatalogDrawer>
    );
}

Services.layout = {
    breadcrumbs: catalogCrumbs('All services', servicesPage().url),
};
