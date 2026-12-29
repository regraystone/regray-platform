import { Head, router } from '@inertiajs/react';
import { CheckCheck } from 'lucide-react';
import { useState } from 'react';
import { useDrawer } from '@/components/admin/catalog/fields';
import {
    CatalogTable,
    NameCell,
    RowActions,
} from '@/components/admin/catalog/list-parts';
import { CatalogHead, catalogCrumbs } from '@/components/admin/catalog/nav';
import { ProductDrawer } from '@/components/admin/catalog/product-drawer';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Paging } from '@/components/staff/paging';
import { Badge, StaffButton } from '@/components/staff/ui';
import { checks as checksPage } from '@/routes/admin/catalog';
import { check } from '@/routes/admin/catalog/checks';
import type {
    Paging as PagingData,
    ProductChoices,
    ProductRow,
} from '@/types/catalog';

type Props = {
    paging: PagingData;
    products: ProductRow[];
    choices: ProductChoices;
};

const columns: [string, string][] = [
    ['Product', ''],
    ['Kind', 'w-[12%]'],
    ['Brand', 'w-[14%]'],
    ['Type', 'w-[14%]'],
    ['Details', 'w-[18%]'],
    ['', 'w-[250px]'],
];

/**
 * New stones and returned furniture that Supply Operations added on the
 * Inventory page. Each stays off the website until it is checked here.
 */
export default function Checks({ paging, products, choices }: Props) {
    const drawer = useDrawer<ProductRow>();
    const [checking, setChecking] = useState<ProductRow | null>(null);

    return (
        <>
            <Head title="New stones to check" />
            <CatalogHead title="New stones to check" section="checks">
                New stones and returned furniture from Supply Operations. Look
                each one over, correct it if needed, and check it to show it on
                the website.
            </CatalogHead>

            <div className="flex flex-col gap-4">
                <CatalogTable
                    label="Products to check"
                    columns={columns}
                    empty={
                        products.length > 0
                            ? null
                            : 'Nothing to check. New stones and returned furniture show up here.'
                    }
                >
                    {products.map((product) => (
                        <tr key={product.id}>
                            <NameCell
                                name={product.name}
                                image={product.thumbnail}
                                note={<Badge label="To check" tone="amber" />}
                            />
                            <td className="p-3 text-sm">
                                {product.kind === 'stone'
                                    ? 'Stone'
                                    : 'Returned furniture'}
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
                            <td className="py-3 pr-5 pl-3">
                                <div className="flex items-center justify-end gap-1">
                                    <StaffButton
                                        size="small"
                                        onClick={() => setChecking(product)}
                                    >
                                        <CheckCheck
                                            aria-hidden={true}
                                            className="size-4"
                                        />
                                        Check
                                    </StaffButton>
                                    <RowActions
                                        name={product.name}
                                        onView={() => drawer.view(product)}
                                        onEdit={() => drawer.edit(product)}
                                    />
                                </div>
                            </td>
                        </tr>
                    ))}
                </CatalogTable>
                <Paging paging={paging} list="catalog-list" />
            </div>

            {drawer.state?.item && (
                <ProductDrawer
                    key={drawer.state.item.id}
                    mode={drawer.state.mode}
                    product={drawer.state.item}
                    choices={choices}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                />
            )}
            <ConfirmDialog
                open={checking !== null}
                title={checking ? `Check ${checking.name}?` : ''}
                description="It goes on the website and the inquiry form as it is now."
                confirm="Check"
                tone="solid"
                onClose={() => setChecking(null)}
                onConfirm={() => {
                    if (checking) {
                        router.post(
                            check(checking.id).url,
                            {},
                            { preserveScroll: true },
                        );
                    }

                    setChecking(null);
                }}
            />
        </>
    );
}

Checks.layout = {
    breadcrumbs: catalogCrumbs('New stones to check', checksPage().url),
};
