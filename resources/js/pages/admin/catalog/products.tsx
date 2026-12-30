import { Head, router } from '@inertiajs/react';
import {
    Archive,
    ClipboardList,
    Eye,
    Ban,
    Pencil,
    Plus,
    SlidersHorizontal,
    TriangleAlert,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    ArchivedTable,
    CAN_RESTORE,
    FilterSelect,
    ListToolbar,
    useAsk,
    useRestore,
} from '@/components/admin/catalog/list-parts';
import {
    EditProduct,
    furnitureUnits,
    ViewArchived,
    ViewMaterial,
    ViewProduct,
    WebsiteBadge,
} from '@/components/admin/catalog/product-windows';
import { useListFilters } from '@/components/admin/ui';
import { StockAction } from '@/components/staff/inventory-actions';
import type { StockActionName } from '@/components/staff/inventory-actions';
import {
    AddItem,
    AddMaterial,
    AddStone,
    EditDetails,
    FurnitureForm,
} from '@/components/staff/inventory-forms';
import { Badges, ItemPhoto } from '@/components/staff/inventory-view';
import { ListFoot } from '@/components/admin/data-list';
import { Paging } from '@/components/staff/paging';
import {
    dangerItem,
    NoMenu,
    RowMenu,
    ViewButton,
} from '@/components/staff/row-actions';
import {
    Badge,
    EmptyRow,
    PageHead,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useWindows } from '@/hooks/use-windows';
import { cn } from '@/lib/utils';
import { products as productsPage } from '@/routes/admin/catalog';
import { archive, switchMethod } from '@/routes/admin/catalog/products';
import { visits } from '@/routes/marketing';
import type {
    MaterialRow,
    Paging as PagingData,
    ProductChoices,
    ProductRow,
} from '@/types/catalog';
import type {
    InventoryChoices,
    InventoryRow,
    StockPiece,
} from '@/types/supply';

type Row = ProductRow | MaterialRow;

type Props = {
    filters: {
        q: string;
        kind: string | null;
        brand: string | null;
        status: string | null;
    };
    paging: PagingData;
    products: Row[];
    choices: ProductChoices;
    /** What Supply's own windows pick from, for someone who can manage the stock. */
    stock_choices: InventoryChoices | null;
    /** Can add, count and correct stock. */
    can_stock: boolean;
};

/** The window that is open. */
type Opened =
    | { window: 'add' | 'stone' | 'furniture' | 'material' }
    | { window: 'view' | 'archived'; row: Row }
    | { window: 'edit' | 'stock'; product: ProductRow }
    | {
          window: 'details' | StockActionName;
          stock: InventoryRow;
          piece: StockPiece;
      };

const columns: [string, string][] = [
    ['Product', 'w-[26%]'],
    ['Type', 'w-[11%]'],
    ['Details', ''],
    ['In stock', 'w-[10%]'],
    ['Price', 'w-[14%]'],
    ['State', 'w-[14%]'],
    ['Actions', 'w-[132px]'],
];

/** The inventory: the stones, furniture and materials, with their prices and stock. */
export default function Products({
    filters,
    paging,
    products,
    choices,
    stock_choices: stockChoices,
    can_stock: canStock,
}: Props) {
    const { search, find, apply } = useListFilters(productsPage().url, filters);
    const { opened, open, close } = useWindows<Opened>();
    const { ask, dialog } = useAsk();
    const restoring = useRestore();
    const isArchive = filters.status === 'archived';

    const turn = (product: ProductRow, on: boolean) =>
        router.patch(
            switchMethod(product.id).url,
            { on },
            { preserveScroll: true, preserveState: true },
        );
    const askHide = (product: ProductRow) =>
        ask({
            title: `Hide ${product.name}?`,
            description:
                'Clients no longer see it on the website or pick it on the inquiry form. Quotations that use it stay as they are.',
            confirm: 'Hide product',
            tone: 'solid',
            onConfirm: () => turn(product, false),
        });
    const askShow = (product: ProductRow) =>
        ask({
            title: `Show ${product.name} on the website?`,
            description:
                'Clients can see it and pick it on the inquiry form right away.',
            confirm: 'Show product',
            tone: 'solid',
            onConfirm: () => turn(product, true),
        });
    const askArchive = (product: ProductRow) =>
        ask(
            product.busy === null
                ? {
                      title: `Archive ${product.name}?`,
                      description: `It leaves this page. ${CAN_RESTORE}`,
                      confirm: 'Archive product',
                      onConfirm: () =>
                          router.delete(archive(product.id).url, {
                              preserveScroll: true,
                          }),
                  }
                : {
                      title: `${product.name} is still in use`,
                      description: `${product.busy}, so it cannot be archived.${product.active ? ' Hide it from the website instead.' : ''}`,
                      confirm: product.active ? 'Hide instead' : 'Close',
                      tone: 'solid',
                      onConfirm: () => product.active && askHide(product),
                  },
        );
    const askRestore = (row: Row) =>
        restoring.ask(
            row,
            'product',
            'It returns to this page, hidden. Show it when it is ready for the website.',
        );

    /** Supply's window adds to any stone that is not archived. */
    const canAdd = (row: Row) =>
        stockChoices?.stones.some((stone) => stone.value === String(row.id));

    /** What can be done to a material, a stone's piece or returned furniture, as menu items. */
    const stockItems = (
        stock: InventoryRow | null,
        piece = stock?.pieces[0],
    ) => {
        if (!canStock || !stock || !piece) {
            return [];
        }

        return [
            {
                label: 'Edit details',
                icon: Pencil,
                shows: stock.kind === 'stone' && piece.can_edit,
                run: () => open({ window: 'details', stock, piece }),
            },
            {
                label: 'Record a count',
                icon: ClipboardList,
                shows: piece.can_count,
                run: () => open({ window: 'count', stock, piece }),
            },
            {
                label: 'Low-stock level',
                icon: SlidersHorizontal,
                shows: stock.kind === 'material',
                run: () => open({ window: 'level', stock, piece }),
            },
            {
                label: 'Mark damaged',
                icon: TriangleAlert,
                shows: piece.can_damage,
                danger: true,
                run: () => open({ window: 'damaged', stock, piece }),
            },
        ]
            .filter((action) => action.shows)
            .map(({ label, icon: Icon, danger, run }) => (
                <DropdownMenuItem
                    key={label}
                    onSelect={run}
                    className={danger ? dangerItem : undefined}
                >
                    <Icon aria-hidden={true} className="size-4" />
                    {label}
                </DropdownMenuItem>
            ));
    };

    /** The three dots of one piece of a stone. */
    const pieceMenu = (stock: InventoryRow | null, piece: StockPiece) => {
        const items = stockItems(stock, piece);

        return (
            items.length > 0 && (
                <RowMenu name={piece.code ?? piece.label}>{items}</RowMenu>
            )
        );
    };

    const menu = (row: Row): ReactNode => {
        if (row.kind === 'supply') {
            const items = stockItems(row.stock);

            return (
                items.length > 0 && <RowMenu name={row.name}>{items}</RowMenu>
            );
        }

        const Shown = row.active ? Ban : Eye;
        // A returned piece in stock is archived with its stock, as Supply does.
        const returned =
            canStock && row.stock?.kind === 'furniture' ? row.stock : null;

        return (
            <RowMenu name={row.name}>
                <DropdownMenuItem
                    onSelect={() => open({ window: 'edit', product: row })}
                >
                    <Pencil aria-hidden={true} className="size-4" />
                    Edit
                </DropdownMenuItem>
                {canAdd(row) && (
                    <DropdownMenuItem
                        onSelect={() => open({ window: 'stock', product: row })}
                    >
                        <Plus aria-hidden={true} className="size-4" />
                        Add stock
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem
                    onSelect={() => (row.active ? askHide(row) : askShow(row))}
                >
                    <Shown aria-hidden={true} className="size-4" />
                    {row.active
                        ? 'Hide from the website'
                        : 'Show on the website'}
                </DropdownMenuItem>
                {returned && stockItems(returned)}
                <DropdownMenuItem
                    onSelect={() =>
                        returned
                            ? open({
                                  window: 'archive',
                                  stock: returned,
                                  piece: returned.pieces[0],
                              })
                            : askArchive(row)
                    }
                    className={dangerItem}
                >
                    <Archive aria-hidden={true} className="size-4" />
                    Archive
                </DropdownMenuItem>
            </RowMenu>
        );
    };

    const photo = (row: Row) => (
        <ItemPhoto
            src={row.thumbnail}
            kind={row.kind === 'supply' ? 'material' : row.kind}
        />
    );
    /** Its brand, or the order it came back from. */
    const under = (row: Row) => {
        const from = row.stock?.facts.find(
            ([label]) => label === 'Returned from',
        )?.[1];

        return row.kind === 'furniture' && from
            ? from.startsWith('No order')
                ? 'Returned'
                : `Returned, from ${from}`
            : row.brand;
    };
    const price = (row: Row) =>
        row.price ??
        (row.kind !== 'supply' && <Badge label="No price" tone="amber" />);
    const state = (row: Row) =>
        row.kind === 'supply' ? (
            <Badges
                badges={(row.stock?.states ?? []).map((badge) =>
                    badge.label === 'Available'
                        ? { ...badge, label: 'In stock' }
                        : badge,
                )}
            />
        ) : (
            <WebsiteBadge product={row} />
        );
    /** The eye and the three dots. */
    const actions = (row: Row) => (
        <>
            <ViewButton
                name={row.name}
                onClick={() => open({ window: 'view', row })}
            />
            {menu(row) || <NoMenu />}
        </>
    );
    const edited = opened?.window === 'edit' ? opened.product : null;

    return (
        <>
            <Head title="Inventory" />
            <PageHead
                title="Inventory"
                keepAction
                action={
                    canStock &&
                    !isArchive && (
                        <StaffButton onClick={() => open({ window: 'add' })}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add item
                        </StaffButton>
                    )
                }
            >
                Stones, furniture and materials in one list. Clients never see
                the prices.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    narrow={!isArchive}
                    id="item-search"
                    label="Search by name"
                    search={search}
                    onSearch={find}
                >
                    {!isArchive && (
                        <>
                            <FilterSelect
                                narrow={!isArchive}
                                id="filter-kind"
                                label="Type"
                                all="All types"
                                value={filters.kind}
                                options={[
                                    { value: 'stone', label: 'Stones' },
                                    { value: 'furniture', label: 'Furniture' },
                                    { value: 'supply', label: 'Materials' },
                                ]}
                                onChange={(kind) => apply({ kind })}
                            />
                            <FilterSelect
                                narrow={!isArchive}
                                id="filter-brand"
                                label="Brand"
                                all="All brands"
                                value={filters.brand}
                                options={choices.brands.filter(
                                    ({ off }) => !off,
                                )}
                                onChange={(brand) => apply({ brand })}
                            />
                        </>
                    )}
                    <FilterSelect
                        narrow={!isArchive}
                        id="filter-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'active', label: 'On website' },
                            { value: 'inactive', label: 'Hidden' },
                            { value: 'low', label: 'Low stock' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        onChange={(status) =>
                            // The archive has no other filters.
                            apply(
                                status === 'archived'
                                    ? { status, kind: null, brand: null }
                                    : { status },
                            )
                        }
                    />
                </ListToolbar>

                {isArchive ? (
                    <div id="stock" className="scroll-mt-20">
                        <ArchivedTable
                            label="Archived products"
                            rows={products}
                            empty={
                                filters.q
                                    ? 'Nothing matches. Try another name.'
                                    : 'Nothing is archived.'
                            }
                            onView={(row) => open({ window: 'archived', row })}
                            onRestore={askRestore}
                        />
                    </div>
                ) : (
                    <div
                        id="stock"
                        className="scroll-mt-20 rounded-md border border-neutral-200"
                    >
                        {products.length === 0 ? (
                            <EmptyRow>
                                {filters.q ||
                                filters.kind ||
                                filters.brand ||
                                filters.status
                                    ? 'Nothing matches. Try another search or filter.'
                                    : 'Nothing here yet. Add an item to start.'}
                            </EmptyRow>
                        ) : (
                            <>
                                <table className="hidden w-full table-fixed border-collapse lg:table">
                                    <thead>
                                        <tr className="border-b border-neutral-200">
                                            {columns.map(([name, width]) => (
                                                <th
                                                    key={name}
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'first:pl-5 last:pr-5 last:text-right',
                                                        width,
                                                    )}
                                                >
                                                    {name}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200">
                                        {products.map((row) => (
                                            <tr key={row.id}>
                                                <td className="py-3 pr-3 pl-5">
                                                    <span className="flex items-center gap-3">
                                                        {photo(row)}
                                                        <span className="min-w-0">
                                                            <span className="block font-semibold break-words">
                                                                {row.name}
                                                            </span>
                                                            {under(row) && (
                                                                <span className="block text-[13px] break-words text-quiet">
                                                                    {under(row)}
                                                                </span>
                                                            )}
                                                        </span>
                                                    </span>
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {row.kind_label}
                                                </td>
                                                <td className="p-3 text-sm break-words">
                                                    {row.detail}
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {row.stock_label}
                                                </td>
                                                <td className="p-3 text-sm break-words">
                                                    {price(row)}
                                                </td>
                                                <td className="p-3">
                                                    {state(row)}
                                                </td>
                                                <td className="py-3 pr-5 pl-3">
                                                    <span className="flex justify-end">
                                                        {actions(row)}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <ul className="divide-y divide-neutral-200 lg:hidden">
                                    {products.map((row) => (
                                        <li
                                            key={row.id}
                                            className="flex items-start gap-1 py-3 pr-2 pl-4"
                                        >
                                            <span className="flex min-w-0 flex-1 items-start gap-3">
                                                {photo(row)}
                                                <span className="min-w-0 flex-1">
                                                    <span className="block font-semibold break-words">
                                                        {row.name}
                                                    </span>
                                                    <span className="block text-[13px] break-words text-quiet">
                                                        {[
                                                            row.kind_label,
                                                            under(row),
                                                            row.detail,
                                                            row.stock_label ===
                                                            'None'
                                                                ? 'None in stock'
                                                                : row.stock_label,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(', ')}
                                                    </span>
                                                    {price(row) && (
                                                        <span className="mt-1 block text-sm">
                                                            {price(row)}
                                                        </span>
                                                    )}
                                                    <span className="mt-1.5 block">
                                                        {state(row)}
                                                    </span>
                                                </span>
                                            </span>
                                            {actions(row)}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </div>
                )}
                <div className="-mt-4 lg:[&>nav]:px-0">
                    {isArchive ? (
                        <ListFoot paging={paging} list="stock" />
                    ) : (
                        <Paging paging={paging} list="stock" />
                    )}
                </div>
            </div>

            {opened?.window === 'add' && (
                <AddItem
                    onChoose={(window) => open({ window })}
                    onOpenChange={close}
                />
            )}
            {stockChoices &&
                (opened?.window === 'stone' || opened?.window === 'stock') && (
                    <AddStone
                        choices={stockChoices}
                        units={choices.units}
                        product={
                            opened.window === 'stock'
                                ? String(opened.product.id)
                                : undefined
                        }
                        onBack={() =>
                            opened.window === 'stock'
                                ? close(false)
                                : open({ window: 'add' })
                        }
                        onOpenChange={close}
                    />
                )}
            {opened?.window === 'furniture' && stockChoices && (
                <FurnitureForm
                    choices={stockChoices}
                    pricing={{
                        price: '',
                        unit: 'pc',
                        units: furnitureUnits(choices.units, 'pc'),
                    }}
                    onBack={() => open({ window: 'add' })}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'material' && stockChoices && (
                <AddMaterial
                    materials={stockChoices.materials}
                    onBack={() => open({ window: 'add' })}
                    onOpenChange={close}
                />
            )}
            {edited &&
                (edited.stock?.kind === 'furniture' &&
                edited.stock.edit &&
                stockChoices ? (
                    <FurnitureForm
                        piece={edited.stock.pieces[0]}
                        furniture={edited.stock.edit}
                        choices={stockChoices}
                        pricing={{
                            price: edited.values.price,
                            unit: edited.values.unit,
                            units: furnitureUnits(
                                choices.units,
                                edited.values.unit,
                            ),
                        }}
                        onOpenChange={close}
                    />
                ) : (
                    <EditProduct
                        product={edited}
                        choices={choices}
                        onOpenChange={close}
                    />
                ))}
            {opened?.window === 'view' &&
                (opened.row.kind === 'supply' ? (
                    <ViewMaterial
                        material={opened.row}
                        badge={state(opened.row)}
                        onOpenChange={close}
                    />
                ) : (
                    <ViewProduct
                        product={opened.row}
                        pieceMenu={(piece) =>
                            pieceMenu(opened.row.stock, piece)
                        }
                        onOpenChange={close}
                    />
                ))}
            {opened?.window === 'archived' && (
                <ViewArchived
                    product={opened.row}
                    onRestore={() => {
                        close(false);
                        askRestore(opened.row);
                    }}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'details' && stockChoices && (
                <EditDetails
                    piece={opened.piece}
                    name={opened.stock.name}
                    finishes={opened.stock.finishes}
                    choices={stockChoices}
                    onOpenChange={close}
                />
            )}
            {(opened?.window === 'count' ||
                opened?.window === 'damaged' ||
                opened?.window === 'level' ||
                opened?.window === 'archive') && (
                <StockAction
                    row={opened.stock}
                    piece={opened.piece}
                    action={opened.window}
                    onOpenChange={close}
                />
            )}
            {dialog}
            {restoring.dialog}
        </>
    );
}

Products.layout = {
    breadcrumbs: [
        { title: 'Team pages', href: visits() },
        { title: 'Inventory', href: productsPage() },
    ],
};
