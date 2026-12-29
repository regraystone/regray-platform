import { Head, Link, router } from '@inertiajs/react';
import { AdminGrid, SideCard } from '@/components/admin/ui';
import { BackupDialog } from '@/components/staff/backup-dialog';
import type { NamedBackup } from '@/components/staff/backup-dialog';
import {
    Badge,
    EmptyRow,
    PageHead,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { approvals } from '@/routes/admin';
import { destroy } from '@/routes/admin/backup';
import type { Option, StatusBadge } from '@/types/marketing';

type Waiting = {
    key: string;
    kind: StatusBadge;
    what: string;
    client: string;
    note: string | null;
    waiting_for: string;
    since: string | null;
    url: string;
};

type Props = {
    waiting: Waiting[];
    owners: { id: number; name: string; backup: NamedBackup | null }[];
    colleagues: Option[];
    today: string;
};

const columns: [string, string][] = [
    ['What', ''],
    ['Kind', 'w-[15%]'],
    ['Waiting for', 'w-[24%]'],
    ['Since', 'w-[15%]'],
    ['', 'w-[96px]'],
];

/** Everything waiting for someone's yes. The Administrator can give any of them. */
export default function Approvals({
    waiting,
    owners,
    colleagues,
    today,
}: Props) {
    return (
        <>
            <Head title="Approvals" />
            <PageHead title="Approvals">
                Everything waiting for someone’s yes. You can give any of them;
                it is recorded under your own name.
            </PageHead>

            <AdminGrid
                side={owners.map((owner) => (
                    <SideCard key={owner.id} title="The owner’s backup">
                        <p className="text-sm">
                            {owner.backup ? (
                                <>
                                    <strong>{owner.backup.name}</strong>{' '}
                                    approves for {owner.name},{' '}
                                    {owner.backup.days}.
                                </>
                            ) : (
                                `Nobody approves for ${owner.name} while they are away. Name a backup for the days they are out.`
                            )}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <BackupDialog
                                owner={owner}
                                backup={owner.backup}
                                colleagues={colleagues}
                                today={today}
                            />
                            {owner.backup && (
                                <StaffButton
                                    variant="danger"
                                    onClick={() =>
                                        router.delete(destroy(owner.id).url, {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    End backup
                                </StaffButton>
                            )}
                        </div>
                    </SideCard>
                ))}
            >
                <section
                    aria-label="Waiting now"
                    className="rounded-md border border-neutral-200"
                >
                    <div className="flex min-h-[54px] items-center justify-between border-b border-neutral-200 px-5 py-2">
                        <h2 className="font-semibold">Waiting now</h2>
                        <span className="text-[13px] text-quiet">
                            {waiting.length}{' '}
                            {waiting.length === 1 ? 'approval' : 'approvals'}
                        </span>
                    </div>
                    {waiting.length === 0 ? (
                        <EmptyRow>Nothing is waiting for a yes.</EmptyRow>
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full min-w-[720px] table-fixed border-collapse">
                                    <thead>
                                        <tr className="border-b border-neutral-200">
                                            {columns.map(([name, width]) => (
                                                <th
                                                    key={name || 'open'}
                                                    scope="col"
                                                    className={cn(
                                                        thClass,
                                                        'first:pl-5 last:pr-5',
                                                        width,
                                                    )}
                                                >
                                                    {name || (
                                                        <span className="sr-only">
                                                            Open
                                                        </span>
                                                    )}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200">
                                        {waiting.map((row) => (
                                            <tr key={row.key}>
                                                <th
                                                    scope="row"
                                                    className="py-3 pr-3 pl-5 text-left font-normal"
                                                >
                                                    <span className="block font-semibold">
                                                        {row.what}
                                                    </span>
                                                    <span className="block text-[13px] text-quiet">
                                                        {row.client}
                                                        {row.note &&
                                                            `, ${row.note}`}
                                                    </span>
                                                </th>
                                                <td className="p-3">
                                                    <Badge {...row.kind} />
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {row.waiting_for}
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {row.since ?? '—'}
                                                </td>
                                                <td className="py-3 pr-5 pl-3 text-right">
                                                    <Link
                                                        href={row.url}
                                                        className={staffButton({
                                                            variant: 'outline',
                                                            size: 'small',
                                                        })}
                                                    >
                                                        Open
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <ul className="divide-y divide-neutral-200 lg:hidden">
                                {waiting.map((row) => (
                                    <li key={row.key}>
                                        <Link
                                            href={row.url}
                                            className="flex flex-col gap-1 px-4 py-3"
                                        >
                                            <span className="flex flex-wrap items-center gap-2 font-semibold">
                                                {row.what}
                                                <Badge {...row.kind} />
                                            </span>
                                            <span className="text-[13px] text-quiet">
                                                {row.client}. Waiting for{' '}
                                                {row.waiting_for.toLowerCase()}
                                                {row.since && `, ${row.since}`}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </section>
            </AdminGrid>
        </>
    );
}

Approvals.layout = {
    breadcrumbs: [{ title: 'Approvals', href: approvals() }],
};
