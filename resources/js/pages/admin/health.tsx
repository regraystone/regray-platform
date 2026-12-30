import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { DataList, ListHead } from '@/components/admin/data-list';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import { health as healthPage } from '@/routes/admin';
import { backup as backUp, check } from '@/routes/admin/health';
import type { StatusBadge } from '@/types/marketing';

type Props = {
    checked: string | null;
    parts: {
        key: string;
        name: string;
        does: string;
        badge: StatusBadge;
        note: string | null;
        checked: string | null;
    }[];
    jobs: {
        name: string;
        runs: string;
        last: string | null;
        badge: StatusBadge;
    }[];
    backup: {
        last: string | null;
        /** What went wrong the last time. */
        problem: string | null;
        running: boolean;
        keep: number;
    };
};

/** Whether every part of the system works. */
export default function Health({ checked, parts, jobs, backup }: Props) {
    const [isChecking, setIsChecking] = useState(false);
    const [asks, setAsks] = useState(false);

    return (
        <>
            <Head title="System health" />
            <PageHead
                title="System health"
                keepAction
                wideText
                action={
                    <StaffButton
                        variant="outline"
                        disabled={isChecking}
                        onClick={() =>
                            router.post(
                                check().url,
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setIsChecking(true),
                                    onFinish: () => setIsChecking(false),
                                },
                            )
                        }
                    >
                        {isChecking ? 'Checking' : 'Check again'}
                    </StaffButton>
                }
            >
                {checked ? `Checked ${checked}.` : 'Not checked yet.'} A problem
                here also sends you a notification.
            </PageHead>

            <div className="flex flex-col gap-8">
                <section className="flex flex-col gap-3">
                    <ListHead title="Services" />
                    <DataList
                        label="Services"
                        columns={[
                            ['Part', 'w-[26%]'],
                            ['What it does', 'w-[44%]'],
                            ['State', 'w-[14%]'],
                            ['Last checked'],
                        ]}
                        empty=""
                        rows={parts.map((part) => ({
                            key: part.key,
                            name: part.name,
                            cells: [
                                part.name,
                                part.does,
                                <span key="state">
                                    <Badge {...part.badge} />
                                    {part.note && (
                                        <span className="mt-1 block text-[13px] text-quiet">
                                            {part.note}
                                        </span>
                                    )}
                                </span>,
                                part.checked ?? 'Not yet',
                            ],
                        }))}
                    />
                </section>

                <section className="flex flex-col gap-3">
                    <ListHead title="Automatic jobs" />
                    <DataList
                        label="Automatic jobs"
                        columns={[
                            ['Job', 'w-[42%]'],
                            ['Runs', 'w-[20%]'],
                            ['Last run', 'w-[20%]'],
                            ['State'],
                        ]}
                        empty=""
                        rows={jobs.map((job) => ({
                            key: job.name,
                            name: job.name,
                            cells: [
                                job.name,
                                job.runs,
                                job.last ?? 'Not yet',
                                <Badge key="state" {...job.badge} />,
                            ],
                        }))}
                    />
                </section>

                <section className="flex flex-col gap-3">
                    <ListHead title="Backup" />
                    <div className="flex flex-col gap-3 rounded-md bg-neutral-100 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p>
                                <strong>Last backup:</strong>{' '}
                                {backup.last ?? 'None yet'}. One is made every
                                day and kept for {backup.keep} days.
                            </p>
                            {backup.running && (
                                <p role="status">A backup is being made now.</p>
                            )}
                            {backup.problem && !backup.running && (
                                <p className="font-semibold text-red-700">
                                    The last try failed. {backup.problem}
                                </p>
                            )}
                        </div>
                        <StaffButton
                            variant="outline"
                            size="tap"
                            className="shrink-0"
                            disabled={backup.running}
                            onClick={() => setAsks(true)}
                        >
                            Back up now
                        </StaffButton>
                    </div>
                </section>
            </div>

            <ConfirmDialog
                open={asks}
                title="Back up the database now?"
                description="It takes a few minutes, and people can keep working. The daily backup still runs at 2:00 AM."
                confirm="Back up now"
                tone="solid"
                onClose={() => setAsks(false)}
                onConfirm={() => {
                    router.post(backUp().url, {}, { preserveScroll: true });
                    setAsks(false);
                }}
            />
        </>
    );
}

Health.layout = {
    breadcrumbs: [{ title: 'System health', href: healthPage() }],
};
