import { Head, useForm } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import {
    DataList,
    LabelledFilter,
    ListBar,
    ListFoot,
    Tick,
    Two,
} from '@/components/admin/data-list';
import { firstName, SearchField, useListFilters } from '@/components/admin/ui';
import { ViewWindow } from '@/components/admin/view-window';
import { dangerItem, RowMenu } from '@/components/staff/row-actions';
import { FormDialog } from '@/components/staff/supply-window';
import { Avatar, PageHead, TabCount, tabClass } from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useWindows } from '@/hooks/use-windows';
import { cn } from '@/lib/utils';
import { signIns as signInsPage } from '@/routes/admin';
import { destroy } from '@/routes/admin/sign-ins';
import type { Paging } from '@/types/marketing';

type Device = {
    /** Names the session without telling its id. */
    key: string;
    user_id: number;
    name: string;
    role: string;
    device: string;
    ip: string | null;
    /** Null for a session from before this was kept. */
    signed_in: string | null;
    active: string;
    current: boolean;
    others: string[];
};

type Failed = {
    id: number;
    name: string;
    role: string;
    why: string;
    device: string;
    ip: string | null;
    when: string;
};

type Props = {
    filters: {
        q: string;
        person: string | null;
        sort: string;
        tab: string | null;
    };
    counts: { open: number; failed: number };
    /** Whether the server keeps a list of who is signed in. */
    is_kept: boolean;
    keep_days: number;
    devices: { paging: Paging; rows: Device[] } | null;
    failed: { paging: Paging; rows: Failed[] } | null;
};

type Opened =
    | { window: 'view' | 'out'; device: Device }
    | { window: 'failed'; attempt: Failed };

const people = [
    { value: '', label: 'Everyone' },
    { value: 'staff', label: 'Staff' },
    { value: 'clients', label: 'Clients' },
];

const sorts = [
    { value: 'newest', label: 'Newest first' },
    { value: 'name', label: 'Name' },
];

/** Who is signed in, and on what. */
export default function SignIns({
    filters,
    counts,
    is_kept,
    keep_days,
    devices,
    failed,
}: Props) {
    const { search, find, apply } = useListFilters(signInsPage().url, filters);
    const windows = useWindows<Opened>();
    const { opened } = windows;
    const close = () => windows.close(false);

    const person = (name: string, role: string) => (
        <span className="flex items-center gap-3">
            <Avatar name={name} />
            <span className="min-w-0">
                <Two text={name} sub={role} />
            </span>
        </span>
    );

    return (
        <>
            <Head title="Sign-ins" />
            <PageHead title="Sign-ins">
                Who is signed in, and on what. Sign out a device nobody should
                be using.
            </PageHead>

            <div className="flex flex-col gap-4">
                <div
                    role="tablist"
                    aria-label="Sign-ins"
                    className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:gap-0 lg:overflow-visible lg:border-b lg:border-neutral-200 lg:px-0"
                >
                    {(
                        [
                            [null, 'Signed in now', counts.open],
                            ['failed', 'Failed attempts', counts.failed],
                        ] as const
                    ).map(([tab, label, count]) => (
                        <button
                            key={label}
                            type="button"
                            role="tab"
                            aria-selected={filters.tab === tab}
                            onClick={() => apply({ tab })}
                            className={cn(
                                tabClass(filters.tab === tab),
                                'cursor-pointer',
                            )}
                        >
                            {label}
                            <TabCount count={count} />
                        </button>
                    ))}
                </div>

                <ListBar
                    search={
                        <SearchField
                            id="sign-in-search"
                            label="Search by name or email"
                            value={search}
                            onChange={find}
                        />
                    }
                >
                    <LabelledFilter
                        id="sign-in-person"
                        label="Person"
                        value={filters.person ?? ''}
                        options={people}
                        onChange={(value) => apply({ person: value })}
                    />
                    <LabelledFilter
                        id="sign-in-sort"
                        label="Sort by"
                        value={filters.sort}
                        options={sorts}
                        onChange={(sort) => apply({ sort })}
                    />
                </ListBar>

                {devices && (
                    <>
                        <DataList
                            id="sign-ins"
                            label="Signed in now"
                            columns={[
                                ['Person', 'w-[28%]'],
                                ['Device', 'w-[24%]'],
                                ['IP address', 'w-[16%]'],
                                ['Last active'],
                            ]}
                            empty={
                                is_kept
                                    ? 'Nobody matches. Try another name or email.'
                                    : 'This server does not keep a list of who is signed in.'
                            }
                            rows={devices.rows.map((device) => ({
                                key: device.key,
                                name: `${device.name} on ${device.device}`,
                                onView: () =>
                                    windows.open({ window: 'view', device }),
                                cells: [
                                    person(device.name, device.role),
                                    device.device,
                                    device.ip,
                                    device.active,
                                ],
                                menu: !device.current && (
                                    <RowMenu
                                        name={`${device.name} on ${device.device}`}
                                    >
                                        <DropdownMenuItem
                                            onSelect={() =>
                                                windows.open({
                                                    window: 'out',
                                                    device,
                                                })
                                            }
                                            className={dangerItem}
                                        >
                                            <LogOut aria-hidden={true} /> Sign
                                            out
                                        </DropdownMenuItem>
                                    </RowMenu>
                                ),
                            }))}
                        />
                        <ListFoot paging={devices.paging} list="sign-ins" />
                    </>
                )}
                {failed && (
                    <>
                        <DataList
                            id="sign-ins"
                            label="Failed attempts"
                            columns={[
                                ['Person', 'w-[28%]'],
                                ['Why', 'w-[20%]'],
                                ['Device', 'w-[17%]'],
                                ['When'],
                            ]}
                            empty="No failed attempts here."
                            rows={failed.rows.map((attempt) => ({
                                key: attempt.id,
                                name: attempt.name,
                                onView: () =>
                                    windows.open({ window: 'failed', attempt }),
                                cells: [
                                    person(attempt.name, attempt.role),
                                    attempt.why,
                                    attempt.device,
                                    attempt.when,
                                ],
                            }))}
                        />
                        <ListFoot
                            paging={failed.paging}
                            list="sign-ins"
                            note={`Kept for ${keep_days} days.`}
                        />
                    </>
                )}
            </div>

            {opened?.window === 'view' && (
                <ViewWindow
                    title={opened.device.name}
                    description={opened.device.role}
                    rows={[
                        ['Device', opened.device.device],
                        ['IP address', opened.device.ip],
                        ['Signed in', opened.device.signed_in],
                        ['Last active', opened.device.active],
                        [
                            'Other devices',
                            opened.device.others.length === 0 ? (
                                'None'
                            ) : (
                                <ul key="others">
                                    {opened.device.others.map(
                                        (other, index) => (
                                            <li key={index}>{other}</li>
                                        ),
                                    )}
                                </ul>
                            ),
                        ],
                    ]}
                    onClose={close}
                />
            )}
            {opened?.window === 'failed' && (
                <ViewWindow
                    title={opened.attempt.name}
                    description={opened.attempt.role}
                    rows={[
                        ['Why', opened.attempt.why],
                        ['Device', opened.attempt.device],
                        ['IP address', opened.attempt.ip],
                        ['When', opened.attempt.when],
                    ]}
                    onClose={close}
                />
            )}
            {opened?.window === 'out' && (
                <SignOutDevice device={opened.device} onClose={close} />
            )}
        </>
    );
}

function SignOutDevice({
    device,
    onClose,
}: {
    device: Device;
    onClose: () => void;
}) {
    const form = useForm({ key: device.key, everywhere: false });

    return (
        <FormDialog
            onOpenChange={(open) => !open && onClose()}
            title={`Sign out ${device.name}?`}
            confirm="Sign out"
            back="Cancel"
            danger
            className="sm:max-w-[432px]"
            processing={form.processing}
            onSubmit={() =>
                form.submit(destroy(device.user_id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <Tick
                checked={form.data.everywhere}
                onChange={(everywhere) =>
                    form.setData('everywhere', everywhere)
                }
            >
                Sign out every device, not only this one
            </Tick>
            <p className="text-sm">
                {firstName(device.name)} can sign in again with the same
                password. To stop that, reset the password on the Accounts page.
            </p>
        </FormDialog>
    );
}

SignIns.layout = {
    breadcrumbs: [{ title: 'Sign-ins', href: signInsPage() }],
};
