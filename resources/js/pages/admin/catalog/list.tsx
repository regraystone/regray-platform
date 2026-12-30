import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Ban, CircleCheck, Eye, EyeOff, Plus } from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { useListFilters } from '@/components/admin/ui';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import {
    CheckField,
    ChecksField,
    ImageField,
    RowInput,
    RowsField,
    SelectField,
    TextAreaField,
    TextField,
    useDrawer,
} from '@/components/admin/catalog/fields';
import {
    ArchivedTable,
    ArchivedWindow,
    asks,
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
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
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
    filters: { q: string; status: string | null } & Record<
        string,
        string | null
    >;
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
    const { ask, dialog } = useAsk();
    const restoring = useRestore();
    const { words } = list;
    const isArchive = filters.status === 'archived';
    // Three filters leave less room; the archive has only one.
    const isNarrow = !isArchive && list.filters.length > 1;
    const lower = list.title.toLowerCase();

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: catalogCrumbs(
                list.title,
                listPage(list.key).url,
                list.section,
            ),
        });
    }, [list.key, list.title, list.section]);

    const turn = (row: ListRow, on: boolean) =>
        router.patch(
            switchMethod({ list: list.key, id: row.id }).url,
            { on },
            { preserveScroll: true, preserveState: true },
        );
    const askOff = (row: ListRow) =>
        ask({
            title: asks(words.ask_off, row.name),
            description: row.off_text,
            confirm: row.off_button,
            tone: 'solid',
            onConfirm: () => turn(row, false),
        });
    const canSwitchOff = (row: ListRow) =>
        list.has_switch && list.can_switch_off && row.active === true;
    const askArchive = (row: ListRow) =>
        ask(
            row.busy === null
                ? {
                      title: asks('Archive', row.name),
                      description: `${row.archive_text} ${CAN_RESTORE}`,
                      confirm: words.archive,
                      onConfirm: () =>
                          router.delete(
                              archive({ list: list.key, id: row.id }).url,
                              { preserveScroll: true },
                          ),
                  }
                : {
                      title: `${row.name} is still in use`,
                      description: row.busy,
                      confirm: canSwitchOff(row)
                          ? `${words.ask_off} instead`
                          : 'Close',
                      tone: 'solid',
                      onConfirm: () => canSwitchOff(row) && askOff(row),
                  },
        );
    const askRestore = (row: ListRow) =>
        restoring.ask(row, list.key, list.restore_text);

    const hasStatus = list.has_switch && list.can_switch_off;
    // The first column takes what the others leave.
    const widths =
        list.columns.length === 1
            ? [list.key === 'care-tips' ? 'w-[20%]' : 'w-[30%]']
            : list.columns.length === 3
              ? ['w-[16%]', 'w-[18%]', 'w-[14%]']
              : hasStatus
                ? list.key === 'service-types'
                    ? ['w-[16%]', 'w-[14%]']
                    : ['w-[17%]', 'w-[17%]']
                : ['w-[18%]', 'w-[28%]'];
    const columns: [string, string][] = [
        [list.singular.charAt(0).toUpperCase() + list.singular.slice(1), ''],
        ...list.columns.map((column, index): [string, string] => [
            column,
            widths[index],
        ]),
        ...(hasStatus ? [['Status', 'w-[16%]'] as [string, string]] : []),
        ['Actions', 'w-[20%]'],
    ];

    return (
        <>
            <Head title={list.title} />
            <PageHead
                title={list.title}
                keepAction
                action={
                    !isArchive && (
                        <StaffButton onClick={drawer.add}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add {list.singular}
                        </StaffButton>
                    )
                }
            >
                {list.subtitle}
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    narrow={isNarrow}
                    id="list-search"
                    label={isArchive ? 'Search by name' : `Search ${lower}`}
                    search={search}
                    onSearch={find}
                >
                    {!isArchive &&
                        list.filters.map((filter) => (
                            <FilterSelect
                                key={filter.key}
                                id={`list-${filter.key}`}
                                label={filter.label}
                                all={filter.all}
                                value={filters[filter.key]}
                                options={filter.options}
                                narrow={isNarrow}
                                onChange={(value) =>
                                    apply({ [filter.key]: value })
                                }
                            />
                        ))}
                    <FilterSelect
                        id="list-status"
                        label="Status"
                        all={words.all}
                        value={filters.status}
                        options={list.statuses}
                        narrow={isNarrow}
                        onChange={(status) =>
                            // The archive has no other filters.
                            apply({
                                ...(status === 'archived' &&
                                    Object.fromEntries(
                                        list.filters.map(({ key }) => [
                                            key,
                                            null,
                                        ]),
                                    )),
                                status,
                            })
                        }
                    />
                    {!isArchive && list.sorts.length > 0 && (
                        <FilterSelect
                            id="list-sort"
                            label="Sort by"
                            value={filters.sort}
                            options={list.sorts}
                            onChange={(sort) => apply({ sort })}
                        />
                    )}
                </ListToolbar>

                {isArchive ? (
                    <ArchivedTable
                        label={`Archived ${lower}`}
                        rows={rows}
                        empty={
                            filters.q
                                ? `No archived ${list.singular} matches. Try another search.`
                                : `No archived ${lower}.`
                        }
                        onView={drawer.view}
                        onRestore={askRestore}
                    />
                ) : (
                    <CatalogTable
                        label={list.title}
                        columns={columns}
                        empty={
                            rows.length > 0
                                ? null
                                : Object.entries(filters).some(
                                        ([key, value]) =>
                                            key !== 'sort' && value,
                                    )
                                  ? `No ${list.singular} matches. Try another search.`
                                  : `No ${lower} yet. Add the first one.`
                        }
                    >
                        {rows.map((row) => (
                            <tr key={row.id}>
                                <NameCell
                                    name={row.name}
                                    image={row.image}
                                    withImage={list.has_image}
                                />
                                {row.cells.map((cell, index) => (
                                    <td
                                        key={index}
                                        className="p-3 text-sm break-words"
                                    >
                                        {cell}
                                    </td>
                                ))}
                                {list.has_switch && list.can_switch_off && (
                                    <td className="p-3">
                                        <StatusBadge row={row} list={list} />
                                    </td>
                                )}
                                <td className="py-3 pr-5 pl-3">
                                    <RowActions
                                        name={row.name}
                                        onView={() => drawer.view(row)}
                                        onEdit={() => drawer.edit(row)}
                                        onArchive={() => askArchive(row)}
                                    >
                                        {canSwitchOff(row) && (
                                            <DropdownMenuItem
                                                onSelect={() => askOff(row)}
                                            >
                                                {list.words.on === 'On' ? (
                                                    <Ban
                                                        aria-hidden={true}
                                                        className="size-4"
                                                    />
                                                ) : (
                                                    <EyeOff
                                                        aria-hidden={true}
                                                        className="size-4"
                                                    />
                                                )}
                                                {words.switch_off}
                                            </DropdownMenuItem>
                                        )}
                                        {row.active === false && (
                                            <DropdownMenuItem
                                                onSelect={() => turn(row, true)}
                                            >
                                                {list.words.on === 'On' ? (
                                                    <CircleCheck
                                                        aria-hidden={true}
                                                        className="size-4"
                                                    />
                                                ) : (
                                                    <Eye
                                                        aria-hidden={true}
                                                        className="size-4"
                                                    />
                                                )}
                                                {words.switch_on}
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

            {drawer.state?.mode === 'view' &&
                drawer.state.item &&
                !drawer.state.item.archived && (
                    <CatalogDrawer
                        open
                        mode="view"
                        title={drawer.state.item.name}
                        description={drawer.state.item.about}
                        processing={false}
                        onClose={drawer.close}
                        onSubmit={drawer.close}
                    >
                        <ViewFacts
                            items={[
                                ...(list.has_switch && list.can_switch_off
                                    ? [
                                          [
                                              'Status',
                                              <StatusBadge
                                                  key="status"
                                                  row={drawer.state.item}
                                                  list={list}
                                              />,
                                          ] as [string, ReactNode],
                                      ]
                                    : []),
                                ...drawer.state.item.facts,
                            ]}
                        />
                    </CatalogDrawer>
                )}
            <ArchivedWindow
                item={drawer.state?.item?.archived ? drawer.state.item : null}
                onClose={drawer.close}
                onRestore={() => {
                    const row = drawer.state?.item;
                    drawer.close();

                    if (row) {
                        askRestore(row);
                    }
                }}
            />
            {drawer.state && drawer.state.mode !== 'view' && (
                <ItemDrawer
                    key={`${drawer.state.item?.id ?? 'new'}`}
                    list={list}
                    row={drawer.state.item}
                    onClose={drawer.close}
                />
            )}
            {dialog}
            {restoring.dialog}
        </>
    );
}

function StatusBadge({ row, list }: { row: ListRow; list: CatalogListInfo }) {
    return (
        <Badge
            label={row.active ? list.words.on : list.words.off}
            tone={row.active ? 'green' : 'slate'}
        />
    );
}

/** What a new item starts with. */
function blank(field: ListField): ListValue {
    switch (field.type) {
        case 'check':
            return false;
        case 'multiselect':
        case 'suggestions':
            return [];
        default:
            return field.default ?? '';
    }
}

/** The window that adds or changes an item. */
function ItemDrawer({
    list,
    row,
    onClose,
}: {
    list: CatalogListInfo;
    row: ListRow | null;
    onClose: () => void;
}) {
    const form = useForm<Record<string, ListValue | File | null>>({
        ...Object.fromEntries(
            list.fields
                .filter((field) => field.type !== 'image')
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
    const isFixed = (field: ListField) =>
        !!field.locked || (row !== null && row.fixed.includes(field.name));
    // One that cannot change is left out, except a select, which says what it is.
    const isShown = (field: ListField) =>
        (field.type === 'select' || !isFixed(field)) &&
        (!field.showWhen ||
            field.showWhen.in.includes(text(field.showWhen.field)));

    const input = (field: ListField) => {
        const id = `item-${field.name}`;

        switch (field.type) {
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
                        hint={field.hint}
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
                        hint={field.hint}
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
                        hint={field.hint}
                        placeholder={
                            field.options?.some((option) => option.value === '')
                                ? undefined
                                : 'Choose one'
                        }
                        required={field.required}
                        disabled={isFixed(field)}
                    />
                );
            case 'check':
                return (
                    <CheckField
                        label={field.label}
                        checked={value(field.name) === true}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                    />
                );
            case 'multiselect': {
                const had = (row?.values[field.name] ?? []) as string[];

                return (
                    <>
                        <ChecksField
                            label={field.label}
                            options={(field.options ?? []).filter(
                                (option) =>
                                    !option.off || had.includes(option.value),
                            )}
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
                            hint={field.hint}
                            split={field.split}
                        />
                        {field.link && (
                            <Link
                                href={listPage(field.link.list)}
                                className="mt-2 inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950"
                            >
                                {field.link.label}
                            </Link>
                        )}
                    </>
                );
            }
            case 'suggestions':
                return (
                    <RowsField<Suggestion>
                        label={field.label}
                        rows={
                            (value(field.name) as Suggestion[] | undefined) ??
                            []
                        }
                        onChange={(next) => form.setData(field.name, next)}
                        blank={() => ({ value: '', note: '' })}
                        addLabel="Add an answer"
                        max={20}
                        hint={field.hint}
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
                                        errors[`${field.name}.${index}.value`]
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
                                        errors[`${field.name}.${index}.note`]
                                    }
                                />
                            </>
                        )}
                    />
                );
            default:
                return (
                    <TextField
                        id={id}
                        label={field.label}
                        value={text(field.name)}
                        onChange={(next) => form.setData(field.name, next)}
                        error={errors[field.name]}
                        hint={field.hint}
                        required={field.required}
                        max={field.max}
                    />
                );
        }
    };

    return (
        <CatalogDrawer
            open
            mode={row === null ? 'add' : 'edit'}
            title={
                row === null
                    ? `Add ${list.singular}`
                    : // A care tip is a sentence, too long for a title.
                      `Edit ${list.key === 'care-tips' ? list.singular : row.name}`
            }
            confirm={`${row === null ? 'Add' : 'Save'} ${list.singular}`}
            wide={list.is_wide}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(
                    row === null
                        ? store(list.key)
                        : update({ list: list.key, id: row.id }),
                    {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                    },
                )
            }
        >
            <div className="grid gap-x-4 gap-y-5 sm:grid-cols-6">
                {list.fields.filter(isShown).map((field) => (
                    <div
                        key={field.name}
                        className={cn(
                            'min-w-0 sm:col-span-6',
                            field.width === 'half' && 'sm:col-span-3',
                            field.width === 'third' && 'sm:col-span-2',
                        )}
                    >
                        {input(field)}
                    </div>
                ))}
            </div>
        </CatalogDrawer>
    );
}
