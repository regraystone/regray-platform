import { Head, router } from '@inertiajs/react';
import { RotateCcw, X } from 'lucide-react';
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
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useWindows } from '@/hooks/use-windows';
import { failed as failedPage } from '@/routes/admin';
import { destroy, retry } from '@/routes/admin/failed';
import type { Option, Paging, StatusBadge } from '@/types/marketing';

type Type = 'email' | 'payment' | 'notice' | 'other';

type Task = {
    id: string;
    name: string;
    to: string | null;
    about: string | null;
    note: string;
    type: Type;
    badge: StatusBadge;
    why: string;
    failed: string;
    exact: string;
    tried: string | null;
    /** What trying it again does. Null when it cannot be tried again. */
    again: string | null;
    /** What is lost when it is dismissed. */
    drop: string;
};

type Props = {
    filters: { q: string; type: string | null; sort: string };
    types: Option[];
    /** The tasks that can be tried again. */
    counts: Partial<Record<Type, number>>;
    keep_days: number;
    paging: Paging;
    tasks: Task[];
};

type Opened =
    | { window: 'all' }
    | { window: 'view' | 'again' | 'drop'; task: Task };

const sorts = [
    { value: 'newest', label: 'Newest first' },
    { value: 'oldest', label: 'Oldest first' },
];

const does: [Type, string, string][] = [
    ['email', 'email is sent', 'emails are sent'],
    ['payment', 'payment task runs again', 'payment tasks run again'],
    ['notice', 'notification is sent', 'notifications are sent'],
    ['other', 'other task runs again', 'other tasks run again'],
];

/** "One email is sent, and 2 payment tasks run again." */
function whatRuns(counts: Props['counts']): string {
    const parts = does.flatMap(([type, one, many]) => {
        const count = counts[type] ?? 0;

        return count === 0
            ? []
            : [count === 1 ? `one ${one}` : `${count} ${many}`];
    });
    const last = parts.pop();

    const text = `${parts.length ? `${parts.join(', ')}, and ` : ''}${last}.`;

    return `${text.charAt(0).toUpperCase()}${text.slice(1)}${counts.payment ? ' A payment is never counted twice.' : ''}`;
}

/** Emails and messages that did not go through. */
export default function FailedTasks({
    filters,
    types,
    counts,
    keep_days,
    paging,
    tasks,
}: Props) {
    const { search, find, apply } = useListFilters(failedPage().url, filters);
    const windows = useWindows<Opened>();
    const { opened } = windows;
    const close = () => windows.close(false);
    const total = Object.values(counts).reduce((sum, count) => sum + count, 0);
    const again = (id?: string) => {
        router.post(retry(id).url, {}, { preserveScroll: true });
        close();
    };

    return (
        <>
            <Head title="Failed tasks" />
            <PageHead
                title="Failed tasks"
                keepAction
                wideText
                action={
                    total > 0 && (
                        <StaffButton
                            variant="outline"
                            onClick={() => windows.open({ window: 'all' })}
                        >
                            Try all again
                        </StaffButton>
                    )
                }
            >
                Emails, payment messages and reminders that did not go through
                after the automatic tries.
            </PageHead>

            <div className="flex flex-col gap-4 lg:-mt-2">
                <ListBar
                    search={
                        <SearchField
                            id="failed-search"
                            label="Search by task or inquiry"
                            value={search}
                            onChange={find}
                        />
                    }
                >
                    <LabelledFilter
                        id="failed-type"
                        label="Type"
                        value={filters.type ?? ''}
                        options={[{ value: '', label: 'All types' }, ...types]}
                        onChange={(type) => apply({ type })}
                    />
                    <LabelledFilter
                        id="failed-sort"
                        label="Sort by"
                        value={filters.sort}
                        options={sorts}
                        onChange={(sort) => apply({ sort })}
                    />
                </ListBar>
                <DataList
                    id="failed"
                    label="Failed tasks"
                    columns={[
                        ['Task', 'w-[32%]'],
                        ['Type', 'w-[18%]'],
                        ['Why', 'w-[24%]'],
                        ['Failed'],
                    ]}
                    empty={
                        filters.q || filters.type
                            ? 'No failed task matches.'
                            : 'Nothing failed. Everything went through.'
                    }
                    rows={tasks.map((task) => {
                        const open = (window: 'view' | 'again' | 'drop') =>
                            windows.open({ window, task });

                        return {
                            key: task.id,
                            name: task.name,
                            onView: () => open('view'),
                            cells: [
                                <Two
                                    key="task"
                                    text={task.name}
                                    sub={task.note}
                                />,
                                <Badge key="type" {...task.badge} />,
                                task.why,
                                task.failed,
                            ],
                            menu: (
                                <RowMenu name={task.name}>
                                    {task.again && (
                                        <DropdownMenuItem
                                            onSelect={() => open('again')}
                                        >
                                            <RotateCcw aria-hidden={true} /> Try
                                            again
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuItem
                                        onSelect={() => open('drop')}
                                        className={dangerItem}
                                    >
                                        <X aria-hidden={true} /> Dismiss
                                    </DropdownMenuItem>
                                </RowMenu>
                            ),
                        };
                    })}
                />
                <ListFoot
                    paging={paging}
                    list="failed"
                    note={`Kept for ${keep_days} days.`}
                />
            </div>

            {opened?.window === 'view' && (
                <ViewWindow
                    title={opened.task.name}
                    description={
                        opened.task.to
                            ? `${opened.task.badge.label} to ${opened.task.to}`
                            : opened.task.badge.label
                    }
                    rows={[
                        ['About', opened.task.about],
                        ['Failed', opened.task.exact],
                        ['Tried', opened.task.tried],
                        ['Why', opened.task.why],
                    ]}
                    onClose={close}
                />
            )}
            <ConfirmDialog
                open={opened?.window === 'again'}
                title="Try this task again?"
                description={
                    opened?.window === 'again' ? opened.task.again : ''
                }
                confirm="Try again"
                tone="solid"
                onClose={close}
                onConfirm={() =>
                    opened?.window === 'again' && again(opened.task.id)
                }
            />
            <ConfirmDialog
                open={opened?.window === 'all'}
                title={
                    total === 1
                        ? 'Try this task again?'
                        : total === 2
                          ? 'Try both tasks again?'
                          : `Try all ${total} tasks again?`
                }
                description={whatRuns(counts)}
                confirm="Try again"
                tone="solid"
                onClose={close}
                onConfirm={() => again()}
            />
            <ConfirmDialog
                open={opened?.window === 'drop'}
                title="Dismiss this task?"
                description={opened?.window === 'drop' ? opened.task.drop : ''}
                confirm="Dismiss"
                onClose={close}
                onConfirm={() => {
                    if (opened?.window === 'drop') {
                        router.delete(destroy(opened.task.id).url, {
                            preserveScroll: true,
                        });
                    }

                    close();
                }}
            />
        </>
    );
}

FailedTasks.layout = {
    breadcrumbs: [{ title: 'Failed tasks', href: failedPage() }],
};
