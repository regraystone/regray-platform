import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useListFilters } from '@/components/admin/ui';
import { useDrawer } from '@/components/admin/catalog/fields';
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
import { ProductDrawer } from '@/components/admin/catalog/product-drawer';
import { Paging } from '@/components/staff/paging';
import { Badge, StaffButton } from '@/components/staff/ui';
import {
    checks as checksPage,
    products as productsPage,
} from '@/routes/admin/catalog';
import { archive, switchMethod } from '@/routes/admin/catalog/products';
import type {
    Paging as PagingData,
    ProductChoices,
    ProductRow,
} from '@/types/catalog';

type Props = {
    filters: {
        q: string;
        kind: string | null;
        brand: string | null;
        status: string | null;
    };
    paging: PagingData;
    products: ProductRow[];
    /** How many new stones and returned pieces wait to be checked. */
    checks: number;
    choices: ProductChoices;
};

const columns: [string, string][] = [
    ['Product', ''],
    ['Kind', 'w-[11%]'],
    ['Brand', 'w-[14%]'],
    ['Type', 'w-[14%]'],
    ['Details', 'w-[18%]'],
    ['Status', 'w-[170px]'],
    ['', 'w-[148px]'],
];

/** All products: the stones and furniture on the website. */
export default function Products({
    filters,
    paging,
    products,
    checks,
    choices,
}: Props) {
    const { search, find, apply } = useListFilters(productsPage().url, filters);
    const drawer = useDrawer<ProductRow>();
    const archiving = useArchive();

    return (
        <>
            <Head title="All products" />
            <CatalogHead
                title="Products"
                section="products"
                current="all"
                action={
                    <StaffButton onClick={drawer.add}>
                        <Plus aria-hidden={true} className="size-4" />
                        Add product
                    </StaffButton>
                }
            >
                The stones and furniture on the website. Returned furniture and
                supplies are added by Supply Operations.
            </CatalogHead>

            <div className="flex flex-col gap-4">
                {checks > 0 && (
                    <p className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        {checks === 1
                            ? '1 new product waits'
                            : `${checks} new products wait`}{' '}
                        to be checked before{' '}
                        {checks === 1 ? 'it shows' : 'they show'} on the
                        website.{' '}
                        <Link
                            href={checksPage()}
                            className="font-semibold underline underline-offset-2"
                        >
                            Check them
                        </Link>
                    </p>
                )}

                <ListToolbar
                    id="product-search"
                    label="Search by name"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="product-kind"
                        label="Kind"
                        all="All kinds"
                        value={filters.kind}
                        options={[
                            { value: 'stone', label: 'Stones' },
                            { value: 'furniture', label: 'Furniture' },
                        ]}
                        onChange={(kind) => apply({ kind })}
                    />
                    <FilterSelect
                        id="product-brand"
                        label="Brand"
                        all="All brands"
                        value={filters.brand}
                        options={choices.brands}
                        onChange={(brand) => apply({ brand })}
                    />
                    <FilterSelect
                        id="product-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'active', label: 'Active' },
                            { value: 'inactive', label: 'Inactive' },
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                <CatalogTable
                    label="Products"
                    columns={columns}
                    minWidth="min-w-[960px]"
                    empty={
                        products.length > 0
                            ? null
                            : filters.q ||
                                filters.kind ||
                                filters.brand ||
                                filters.status
                              ? 'No product matches. Try another search or filter.'
                              : 'No products yet. Add the first one.'
                    }
                >
                    {products.map((product) => (
                        <tr key={product.id}>
                            <NameCell
                                name={product.name}
                                image={product.thumbnail}
                            />
                            <td className="p-3 text-sm">
                                {product.kind === 'stone'
                                    ? 'Stone'
                                    : 'Furniture'}
                            </td>
                            <td className="p-3 text-sm break-words">
                                {product.brand ?? '—'}
                            </td>
                            <td className="p-3 text-sm break-words">
                                {product.type ?? '—'}
                            </td>
                            <td className="p-3 text-sm break-words">
                                {product.details}
                            </td>
                            <td className="p-3">
                                <span className="flex items-center gap-2">
                                    <RowSwitch
                                        name={product.name}
                                        on={product.active}
                                        route={switchMethod(product.id)}
                                    />
                                    <Badge
                                        label={
                                            product.active
                                                ? 'On website'
                                                : 'Hidden'
                                        }
                                        tone={
                                            product.active ? 'green' : 'slate'
                                        }
                                    />
                                </span>
                            </td>
                            <td className="py-3 pr-5 pl-3">
                                <RowActions
                                    name={product.name}
                                    onView={() => drawer.view(product)}
                                    onEdit={() => drawer.edit(product)}
                                    onArchive={() =>
                                        archiving.ask(
                                            product.name,
                                            archive(product.id),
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
                <ProductDrawer
                    key={drawer.state.item?.id ?? 'new'}
                    mode={drawer.state.mode}
                    product={drawer.state.item}
                    choices={choices}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                />
            )}
            {archiving.dialog}
        </>
    );
}

Products.layout = {
    breadcrumbs: catalogCrumbs('All products', productsPage().url),
};
