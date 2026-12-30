import { Head, router, useForm } from '@inertiajs/react';
import { ChevronDown, ChevronUp, Pencil, Plus, Trash2 } from 'lucide-react';
import { DataList } from '@/components/admin/data-list';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { dangerItem, RowMenu } from '@/components/staff/row-actions';
import { FormDialog } from '@/components/staff/supply-window';
import {
    Field,
    inputClass,
    PageHead,
    StaffButton,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useWindows } from '@/hooks/use-windows';
import { cn } from '@/lib/utils';
import { terms as termsPage } from '@/routes/admin';
import { destroy, move, store, update } from '@/routes/admin/terms';

type Term = { id: number; body: string };

type Opened =
    | { window: 'add' }
    | { window: 'view' | 'edit' | 'remove'; term: Term; number: number };

const place = 'Under Other terms in the quotation letter';

/** What every new quotation starts with, under Other terms. */
export default function Terms({
    terms,
    most,
}: {
    terms: Term[];
    /** The most a quotation can have. */
    most: number;
}) {
    const windows = useWindows<Opened>();
    const { opened } = windows;
    const close = () => windows.close(false);

    const rows = terms.map((term, index) => {
        const number = index + 1;
        const open = (window: 'view' | 'edit' | 'remove') =>
            windows.open({ window, term, number });
        const shift = (to: 'up' | 'down') =>
            router.post(move(term.id).url, { to }, { preserveScroll: true });

        return {
            key: term.id,
            name: `term ${number}`,
            onView: () => open('view'),
            cells: [
                <span key="term" className="font-normal whitespace-pre-line">
                    {number}. {term.body}
                </span>,
            ],
            menu: (
                <RowMenu name={`term ${number}`}>
                    <DropdownMenuItem onSelect={() => open('edit')}>
                        <Pencil aria-hidden={true} /> Edit
                    </DropdownMenuItem>
                    {index > 0 && (
                        <DropdownMenuItem onSelect={() => shift('up')}>
                            <ChevronUp aria-hidden={true} /> Move up
                        </DropdownMenuItem>
                    )}
                    {number < terms.length && (
                        <DropdownMenuItem onSelect={() => shift('down')}>
                            <ChevronDown aria-hidden={true} /> Move down
                        </DropdownMenuItem>
                    )}
                    {terms.length > 1 && (
                        <DropdownMenuItem
                            onSelect={() => open('remove')}
                            className={dangerItem}
                        >
                            <Trash2 aria-hidden={true} /> Remove
                        </DropdownMenuItem>
                    )}
                </RowMenu>
            ),
        };
    });

    return (
        <>
            <Head title="Quotation terms" />
            <PageHead
                title="Quotation terms"
                keepAction
                wideText
                action={
                    terms.length < most && (
                        <StaffButton
                            onClick={() => windows.open({ window: 'add' })}
                        >
                            <Plus aria-hidden={true} className="size-4" />
                            Add term
                        </StaffButton>
                    )
                }
            >
                New quotations start with these. Quotations already sent keep
                their own.
            </PageHead>

            <DataList
                label="Quotation terms"
                columns={[['Term']]}
                rows={rows}
                empty="No terms yet. Add the first one."
            />

            {opened?.window === 'view' && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={`Term ${opened.number}`}
                    description={place}
                    processing={false}
                    onClose={close}
                    onSubmit={close}
                >
                    <p className="text-sm break-words whitespace-pre-line">
                        {opened.term.body}
                    </p>
                </CatalogDrawer>
            )}
            {(opened?.window === 'add' || opened?.window === 'edit') && (
                <EditTerm
                    opened={opened.window === 'edit' ? opened : null}
                    onClose={close}
                />
            )}
            {opened?.window === 'remove' && (
                <ConfirmDialog
                    open
                    title={`Remove term ${opened.number}?`}
                    description="New quotations no longer have it. Quotations already sent keep it."
                    confirm="Remove term"
                    onClose={close}
                    onConfirm={() => {
                        router.delete(destroy(opened.term.id).url, {
                            preserveScroll: true,
                        });
                        close();
                    }}
                />
            )}
        </>
    );
}

function EditTerm({
    opened,
    onClose,
}: {
    /** Null for a new one. */
    opened: { term: Term; number: number } | null;
    onClose: () => void;
}) {
    const form = useForm({ body: opened?.term.body ?? '' });

    return (
        <FormDialog
            onOpenChange={(open) => !open && onClose()}
            title={opened ? `Edit term ${opened.number}` : 'Add a term'}
            description={place}
            confirm={opened ? 'Save term' : 'Add term'}
            back="Cancel"
            processing={form.processing}
            onSubmit={() =>
                form.submit(opened ? update(opened.term.id) : store(), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <Field
                id="term-body"
                label="Wording"
                hint="Start a line with “- ” to make it a point under the line above."
                error={form.errors.body}
            >
                <textarea
                    id="term-body"
                    required
                    rows={5}
                    maxLength={2000}
                    value={form.data.body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                    aria-invalid={!!form.errors.body}
                    className={cn(inputClass, 'resize-y')}
                />
            </Field>
        </FormDialog>
    );
}

Terms.layout = {
    breadcrumbs: [{ title: 'Quotation terms', href: termsPage() }],
};
