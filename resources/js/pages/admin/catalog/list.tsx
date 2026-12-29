import { Head, setLayoutProps, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect } from 'react';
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
    SlugField,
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
import { StaffButton } from '@/components/staff/ui';
import { list as listPage } from '@/routes/admin/catalog';
import {
    archive,
    store,
    switchMethod,
    update,
} from '@/routes/admin/catalog/list';
import type {
    CatalogListInfo,
    ListField,
    ListRow,
    ListValue,
    Paging as PagingData,
    Suggestion,
} from '@/types/catalog';

type Props = {
    list: CatalogListInfo;
    filters: { q: string; status: string | null };
    paging: PagingData;
    rows: ListRow[];
};

/** One of the simple lists of the catalog, such as Stone types or Choices. */
export default function CatalogListPage({
    list,
    filters,
    paging,
    rows,
}: Props) {
    const { search, find, apply } = useListFilters(
        listPage(list.key).url,
        filters,
    );
    const drawer = useDrawer<ListRow>();
    const archiving = useArchive();
    const hasImage = list.fields.some((field) => field.type === 'image');
    const switchField = list.fields.find((field) => field.name === 'is_active');

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: catalogCrumbs(list.title, listPage(list.key).url),
        });
    }, [list.key, list.title]);
    const columns: [string, string][] = [
        [list.singular.charAt(0).toUpperCase() + list.singular.slice(1), ''],
        ...list.columns.map((column): [string, string] => [
            column,
            column === 'Order' ? 'w-[90px]' : 'w-[20%]',
        ]),
        ...(list.has_switch
            ? [
                  [switchField?.label ?? 'Status', 'w-[150px]'] as [
                      string,
                      string,
                  ],
              ]
            : []),
        ['', 'w-[148px]'],
    ];

    return (
        <>
            <Head title={list.title} />
            <CatalogHead
                title={list.title}
                section={list.section}
                current={list.key}
                action={
                    <StaffButton onClick={drawer.add}>
                        <Plus aria-hidden={true} className="size-4" />
                        Add {list.singular}
                    </StaffButton>
                }
            >
                {list.subtitle}
            </CatalogHead>

            <div className="flex flex-col gap-4">
                <ListToolbar
                    id="list-search"
                    label={`Search ${list.title.toLowerCase()}`}
                    search={search}
                    onSearch={find}
                >
                    {list.has_switch && (
                        <FilterSelect
                            id="list-status"
                            label="Status"
                            all="All"
                            value={filters.status}
                            options={[
                                { value: 'active', label: 'On' },
                                { value: 'inactive', label: 'Off' },
                            ]}
                            onChange={(status) => apply({ status })}
                        />
                    )}
                </ListToolbar>

                <CatalogTable
                    label={list.title}
                    columns={columns}
                    empty={
                        rows.length > 0
                            ? null
                            : filters.q || filters.status
                              ? `No ${list.singular} matches. Try another search.`
                              : `No ${list.title.toLowerCase()} yet. Add the first one.`
                    }
                >
                    {rows.map((row) => (
                        <tr key={row.id}>
                            <NameCell
                                name={row.name}
                                image={row.image}
                                withImage={hasImage}
                            />
                            {row.cells.map((cell, index) => (
                                <td
                                    key={index}
                                    className="p-3 text-sm break-words"
                                >
                                    {cell}
                                </td>
                            ))}
                            {row.active !== null && (
                                <td className="p-3">
                                    <RowSwitch
                                        name={row.name}
                                        on={row.active}
                                        route={switchMethod({
                                            list: list.key,
                                            id: row.id,
                                        })}
                                    />
                                </td>
                            )}
                            <td className="py-3 pr-5 pl-3">
                                <RowActions
                                    name={row.name}
                                    onView={() => drawer.view(row)}
                                    onEdit={() => drawer.edit(row)}
                                    archiveLabel={
                                        list.removes ? 'Remove' : 'Archive'
                                    }
                                    onArchive={() =>
                                        archiving.ask(
                                            row.name,
                                            archive({
                                                list: list.key,
                                                id: row.id,
                                            }),
                                            list.removes,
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
                <ItemDrawer
                    key={`${drawer.state.item?.id ?? 'new'}`}
                    list={list}
                    mode={drawer.state.mode}
                    row={drawer.state.item}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                />
            )}
            {archiving.dialog}
        </>
    );
}

/** What a new item starts with. */
function blank(field: ListField): ListValue {
    switch (field.type) {
        case 'switch':
            return field.name === 'is_active';
        case 'multiselect':
            return [];
        case 'suggestions':
            return [];
        default:
            return field.default ?? '';
    }
}

function ItemDrawer({
    list,
    mode,
    row,
    onClose,
    onEdit,
}: {
    list: CatalogListInfo;
    mode: DrawerMode;
    row: ListRow | null;
    onClose: () => void;
    onEdit: () => void;
}) {
    const form = useForm<Record<string, ListValue | File | null>>({
        ...Object.fromEntries(
            list.fields
                .filter(
                    (field) => field.type !== 'image' && field.type !== 'slug',
                )
                .map((field) => [
                    field.name,
                    row?.values[field.name] ?? blank(field),
                ]),
        ),
        image: null,
        remove_image: false,
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const value = (name: string) => form.data[name];
    const text = (name: string) => {
        const now = value(name);

        return typeof now === 'string' ? now : '';
    };
    const groups = [...new Set(list.fields.map((field) => field.group))];
    const isShown = (field: ListField) =>
        !field.showWhen ||
        field.showWhen.in.includes(text(field.showWhen.field));
    const isFixed = (field: ListField) =>
        !!field.locked || (row !== null && row.fixed.includes(field.name));

    const input = (field: ListField) => {
        const id = `item-${field.name}`;
        const fixed = isFixed(field);
        const hint =
            fixed && row !== null
                ? field.hint
                    ? `${field.hint} It cannot be changed.`
                    : 'It cannot be changed.'
                : field.hint;

        switch (field.type) {
            case 'slug':
                return (
                    <SlugField
                        slug={
                            row && typeof row.values.slug === 'string'
                                ? row.values.slug
                                : null
                        }
                    />
                );
            case 'image':
                return (
                    <ImageField
                        label={field.label}
                        current={row?.image ?? null}
                        file={
                            value('image') instanceof File
                                ? (value('image') as File)
                                : null
                        }
                        onChange={(file) => form.setData('image', file)}
                        removed={value('remove_image') === true}
                        onRemove={(removed) =>
                            form.setData('remove_image', removed)
                        }
                        error={errors.image}
                        hint={field.hint}
                    />
                );
            case 'textarea':
                return (
                    <TextAreaField
                        id={id}
                        label={field.label}
                        value={text(field.name)}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                        hint={hint}
                        required={field.required}
                        max={field.max}
                    />
                );
            case 'number':
                return (
                    <TextField
                        id={id}
                        type="number"
                        step={field.step ?? '1'}
                        label={field.label}
                        value={text(field.name)}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                        hint={hint}
                        required={field.required}
                    />
                );
            case 'select':
                return (
                    <SelectField
                        id={id}
                        label={field.label}
                        value={text(field.name)}
                        options={field.options ?? []}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                        hint={hint}
                        placeholder={
                            field.options?.some((option) => option.value === '')
                                ? undefined
                                : 'Choose one'
                        }
                        required={field.required}
                        disabled={fixed}
                    />
                );
            case 'switch':
                return (
                    <SwitchField
                        id={id}
                        label={field.label}
                        hint={hint}
                        checked={value(field.name) === true}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                        disabled={fixed}
                    />
                );
            case 'multiselect':
                return (
                    <fieldset disabled={fixed} className="contents">
                        <PickField
                            id={id}
                            label={field.label}
                            options={field.options ?? []}
                            value={
                                (value(field.name) as string[] | undefined) ??
                                []
                            }
                            onChange={(next) => form.setData(field.name, next)}
                            error={
                                errors[field.name] ??
                                Object.entries(errors).find(([key]) =>
                                    key.startsWith(`${field.name}.`),
                                )?.[1]
                            }
                            hint={hint}
                            ordered={field.name !== 'services'}
                            addLabel={`Add ${field.label.toLowerCase()}`}
                        />
                    </fieldset>
                );
            case 'suggestions':
                return (
                    <fieldset disabled={fixed} className="contents">
                        <RowsField<Suggestion>
                            label={field.label}
                            rows={
                                (value(field.name) as
                                    | Suggestion[]
                                    | undefined) ?? []
                            }
                            onChange={(next) => form.setData(field.name, next)}
                            blank={() => ({ value: '', note: '' })}
                            addLabel="Add an answer"
                            max={20}
                            hint={hint}
                            error={errors[field.name]}
                            render={(suggestion, change, index) => (
                                <>
                                    <RowInput
                                        label="Answer"
                                        value={suggestion.value}
                                        max={100}
                                        onChange={(next) =>
                                            change({
                                                ...suggestion,
                                                value: next,
                                            })
                                        }
                                        error={
                                            errors[
                                                `${field.name}.${index}.value`
                                            ]
                                        }
                                    />
                                    <RowInput
                                        label="Note"
                                        value={suggestion.note}
                                        max={100}
                                        onChange={(next) =>
                                            change({
                                                ...suggestion,
                                                note: next,
                                            })
                                        }
                                        error={
                                            errors[
                                                `${field.name}.${index}.note`
                                            ]
                                        }
                                    />
                                </>
                            )}
                        />
                    </fieldset>
                );
            default:
                return (
                    <TextField
                        id={id}
                        label={field.label}
                        value={text(field.name)}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                        hint={hint}
                        required={field.required}
                        max={field.max}
                    />
                );
        }
    };

    return (
        <CatalogDrawer
            open
            mode={mode}
            title={mode === 'add' ? `Add ${list.singular}` : (row?.name ?? '')}
            description={mode === 'view' ? list.title : undefined}
            processing={form.processing}
            onClose={onClose}
            onEdit={onEdit}
            onSubmit={() =>
                form.submit(
                    row === null
                        ? store(list.key)
                        : update({ list: list.key, id: row.id }),
                    {
                        preserveScroll: true,
                        onSuccess: onClose,
                    },
                )
            }
        >
            {groups.map((group) => {
                const fields = list.fields.filter(
                    (field) => field.group === group && isShown(field),
                );

                return (
                    fields.length > 0 && (
                        <DrawerSection key={group} title={group}>
                            {fields.map((field) => (
                                <div key={field.name}>{input(field)}</div>
                            ))}
                        </DrawerSection>
                    )
                );
            })}
        </CatalogDrawer>
    );
}
