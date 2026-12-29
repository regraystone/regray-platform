import { Head, router, useForm } from '@inertiajs/react';
import { Archive, Plus, RotateCcw } from 'lucide-react';
import { RestoreDialog } from '@/components/admin/catalog/list-parts';
import {
    DataList,
    LabelledFilter,
    ListBar,
    ListFoot,
    Two,
} from '@/components/admin/data-list';
import { SearchField, useListFilters } from '@/components/admin/ui';
import { ViewWindow } from '@/components/admin/view-window';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { dangerItem, RowMenu } from '@/components/staff/row-actions';
import { FormDialog } from '@/components/staff/supply-window';
import {
    Badge,
    Field,
    inputClass,
    PageHead,
    StaffButton,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useWindows } from '@/hooks/use-windows';
import { cn } from '@/lib/utils';
import { holidays as holidaysPage } from '@/routes/admin';
import { destroy, restore, store } from '@/routes/admin/holidays';
import type { Paging } from '@/types/marketing';

type Visits = { showroom: number; site: number };

type Holiday = {
    id: number;
    name: string;
    /** "Wed, Dec 30, 2026", and "Dec 30". */
    day: string;
    short: string;
    past: boolean;
    visits: Visits;
    projects: number;
    added_by: string;
    archived: { by: string; on: string } | null;
};

type Props = {
    filters: { q: string; status: string | null };
    paging: Paging;
    holidays: Holiday[];
    /** What is booked on each coming day. */
    visits: Record<string, Visits>;
    today: string;
};

type Opened =
    | { window: 'add' }
    | { window: 'view' | 'archive' | 'restore'; holiday: Holiday };

const statuses = [
    { value: '', label: 'All statuses' },
    { value: 'current', label: 'Current' },
    { value: 'archived', label: 'Archived' },
];

const archivedBadge = <Badge label="Archived" tone="slate" />;

const count = (number: number, one: string, many: string) =>
    `${number} ${number === 1 ? one : many}`;

/** The days nobody works. Visits cannot be booked on them, and project days skip them. */
export default function Holidays({
    filters,
    paging,
    holidays,
    visits,
    today,
}: Props) {
    const { search, find, apply } = useListFilters(holidaysPage().url, filters);
    const windows = useWindows<Opened>();
    const { opened } = windows;
    const close = () => windows.close(false);
    const isArchived = filters.status === 'archived';

    const rows = holidays.map((holiday) => {
        const open = (window: 'view' | 'archive' | 'restore') =>
            windows.open({ window, holiday });
        const quiet = holiday.past && !isArchived && 'text-quiet';

        return {
            key: holiday.id,
            name: holiday.name,
            onView: () => open('view'),
            cells: holiday.archived
                ? [
                      <Two key="item" text={holiday.name} sub={holiday.day} />,
                      <Two
                          key="by"
                          text={<strong>{holiday.archived.by}</strong>}
                          sub={holiday.archived.on}
                      />,
                      archivedBadge,
                  ]
                : [
                      <span key="day" className={cn(quiet)}>
                          {holiday.day}
                      </span>,
                      <span key="name" className={cn(quiet)}>
                          {holiday.name}
                      </span>,
                  ],
            menu: holiday.archived ? (
                <RowMenu name={holiday.name}>
                    <DropdownMenuItem onSelect={() => open('restore')}>
                        <RotateCcw aria-hidden={true} /> Restore
                    </DropdownMenuItem>
                </RowMenu>
            ) : holiday.past ? undefined : (
                <RowMenu name={holiday.name}>
                    <DropdownMenuItem
                        onSelect={() => open('archive')}
                        className={dangerItem}
                    >
                        <Archive aria-hidden={true} /> Archive
                    </DropdownMenuItem>
                </RowMenu>
            ),
        };
    });

    return (
        <>
            <Head title="Holidays" />
            <PageHead
                title="Holidays"
                keepAction
                wideText
                action={
                    !isArchived && (
                        <StaffButton
                            onClick={() => windows.open({ window: 'add' })}
                        >
                            <Plus aria-hidden={true} className="size-4" />
                            Add holiday
                        </StaffButton>
                    )
                }
            >
                Nobody can book a showroom or site visit on these days, and
                project days skip them.
            </PageHead>

            <div className="flex flex-col gap-4 lg:-mt-2">
                <ListBar
                    search={
                        <SearchField
                            id="holiday-search"
                            label="Search by name"
                            value={search}
                            onChange={find}
                        />
                    }
                >
                    <LabelledFilter
                        id="holiday-status"
                        label="Status"
                        value={filters.status ?? ''}
                        options={statuses}
                        onChange={(status) => apply({ status })}
                    />
                </ListBar>
                <DataList
                    id="holidays"
                    label="Holidays"
                    columns={
                        isArchived
                            ? [
                                  ['Item'],
                                  ['Archived by', 'w-[30%]'],
                                  ['Status', 'w-[20%]'],
                              ]
                            : [['Date', 'w-[30%]'], ['Holiday']]
                    }
                    rows={rows}
                    empty={
                        filters.q
                            ? 'No holiday matches. Try another name.'
                            : isArchived
                              ? 'Nothing is archived here.'
                              : 'No holidays from this year on. Add the first one.'
                    }
                />
                <ListFoot
                    paging={paging}
                    list="holidays"
                    note={
                        isArchived
                            ? undefined
                            : 'The dates of Eid’l Fitr and Eid’l Adha are announced each year. Add them once they are proclaimed.'
                    }
                />
            </div>

            {opened?.window === 'add' && (
                <AddHoliday visits={visits} today={today} onClose={close} />
            )}
            {opened?.window === 'view' && (
                <ViewHoliday
                    holiday={opened.holiday}
                    onRestore={() =>
                        windows.open({ ...opened, window: 'restore' })
                    }
                    onClose={close}
                />
            )}
            {opened?.window === 'archive' && (
                <ConfirmDialog
                    open
                    title={`Archive ${opened.holiday.name}?`}
                    description={`Visits can be booked on ${opened.holiday.short} again, and project days count it as a working day. You can restore it: choose Archived in the status filter.`}
                    confirm="Archive holiday"
                    onClose={close}
                    onConfirm={() => {
                        router.delete(destroy(opened.holiday.id).url, {
                            preserveScroll: true,
                        });
                        close();
                    }}
                />
            )}
            <RestoreDialog
                name={opened?.window === 'restore' ? opened.holiday.name : null}
                description="It returns to this page, and nobody can book a visit on that day."
                url={
                    opened?.window === 'restore'
                        ? restore(opened.holiday.id).url
                        : ''
                }
                onClose={close}
            />
        </>
    );
}

function ViewHoliday({
    holiday,
    onRestore,
    onClose,
}: {
    holiday: Holiday;
    onRestore: () => void;
    onClose: () => void;
}) {
    const { showroom, site } = holiday.visits;

    return holiday.archived ? (
        <ViewWindow
            title={holiday.name}
            description={`Archived by ${holiday.archived.by} on ${holiday.archived.on}`}
            rows={[
                ['Status', archivedBadge],
                ['When restored', 'Back on this page'],
            ]}
            action={<StaffButton onClick={onRestore}>Restore</StaffButton>}
            onClose={onClose}
        />
    ) : (
        <ViewWindow
            title={holiday.name}
            description={holiday.day}
            rows={[
                [
                    'Showroom visits that day',
                    showroom === 0
                        ? 'None'
                        : showroom === 1
                          ? '1, its lead owner is told to move it'
                          : `${showroom}, their lead owners are told to move them`,
                ],
                [
                    'Site visits that day',
                    site === 0
                        ? 'None'
                        : `${site}, ask Sales to move ${site === 1 ? 'it' : 'them'}`,
                ],
                [
                    'Project days moved',
                    holiday.projects === 0
                        ? 'None'
                        : count(
                              holiday.projects,
                              'project skips it',
                              'projects skip it',
                          ),
                ],
                ['Added by', holiday.added_by],
            ]}
            onClose={onClose}
        />
    );
}

function AddHoliday({
    visits,
    today,
    onClose,
}: {
    visits: Record<string, Visits>;
    today: string;
    onClose: () => void;
}) {
    const form = useForm({ date: '', name: '' });
    const { showroom, site } = visits[form.data.date] ?? {
        showroom: 0,
        site: 0,
    };

    return (
        <FormDialog
            onOpenChange={(open) => !open && onClose()}
            title="Add a holiday"
            confirm="Add holiday"
            back="Cancel"
            processing={form.processing}
            onSubmit={() =>
                form.submit(store(), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <Field id="holiday-date" label="Date" error={form.errors.date}>
                    <input
                        id="holiday-date"
                        type="date"
                        required
                        min={today}
                        value={form.data.date}
                        onChange={(event) =>
                            form.setData('date', event.target.value)
                        }
                        aria-invalid={!!form.errors.date}
                        className={inputClass}
                    />
                </Field>
                <Field id="holiday-name" label="Name" error={form.errors.name}>
                    <input
                        id="holiday-name"
                        required
                        maxLength={100}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        aria-invalid={!!form.errors.name}
                        className={inputClass}
                    />
                </Field>
            </div>
            {showroom + site > 0 && (
                <div
                    role="status"
                    className="flex flex-col gap-1 rounded-md bg-neutral-100 px-3.5 py-3 text-sm"
                >
                    {showroom > 0 && (
                        <p>
                            <strong>
                                {count(
                                    showroom,
                                    'showroom visit',
                                    'showroom visits',
                                )}
                            </strong>{' '}
                            {showroom === 1
                                ? 'is booked that day. Its lead owner is told to move it.'
                                : 'are booked that day. Their lead owners are told to move them.'}
                        </p>
                    )}
                    {site > 0 && (
                        <p>
                            <strong>
                                {count(site, 'site visit', 'site visits')}
                            </strong>{' '}
                            {site === 1
                                ? 'is booked that day. Ask Sales to move it.'
                                : 'are booked that day. Ask Sales to move them.'}
                        </p>
                    )}
                </div>
            )}
        </FormDialog>
    );
}

Holidays.layout = {
    breadcrumbs: [{ title: 'Holidays', href: holidaysPage() }],
};
