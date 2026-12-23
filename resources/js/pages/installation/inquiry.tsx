import { Link } from '@inertiajs/react';
import { FileText, HardHat } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { Badge, labelClass, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/installation';
import { show } from '@/routes/installation/inquiries';
import type { AssignedInstaller } from '@/types/installation';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { JobOrderFile } from '@/types/operations';
import type { InquiryProgress } from '@/types/sales';

type Installation = {
    url: string;
    job_order: { number: string; file: JobOrderFile | null } | null;
    listed: boolean;
    projects: {
        name: string;
        installers: AssignedInstaller[];
        supplies: number;
    }[];
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    installation: Installation;
};

/** An inquiry as the Installation Coordinator reads it. They change only its installers and materials list. */
export default function InstallationInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    installation,
}: Props) {
    const { reference } = inquiry;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });
    const button = (size: 'base' | 'bar') => (
        <Link
            href={installation.url}
            className={staffButton({ size, className: 'w-full lg:w-auto' })}
        >
            <HardHat aria-hidden={true} className="size-4" />
            {installation.listed ? 'Open installers' : 'Assign installers'}
        </Link>
    );

    return (
        <InquiryPage
            tab={tab}
            inquiry={inquiry}
            progress={progress}
            history={history}
            histories={histories}
            listHref={inquiries()}
            tabHref={tabHref}
            actions={button('base')}
            bar={button('bar')}
            money={<InstallersBox installation={installation} />}
        />
    );
}

/** Who installs each project, and the job order they work from. */
function InstallersBox({ installation }: { installation: Installation }) {
    return (
        <section
            aria-labelledby="installers"
            className="flex flex-col gap-3 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="installers"
                    className="text-xl font-semibold tracking-[-0.02em]"
                >
                    Installers
                </h2>
                {installation.listed ? (
                    <Badge label="List submitted" tone="green" />
                ) : (
                    <Badge label="Being assigned" tone="amber" />
                )}
            </div>
            {installation.projects.map((project) => (
                <div key={project.name}>
                    <p className={labelClass}>{project.name}</p>
                    <p className="mt-1 text-sm">
                        {project.installers
                            .map(
                                (one) =>
                                    `${one.name}${one.lead ? ' (lead)' : ''}`,
                            )
                            .join(', ') || 'No installers yet.'}
                    </p>
                    {project.supplies > 0 && (
                        <p className="text-[13px] text-quiet">
                            {project.supplies === 1
                                ? '1 supply'
                                : `${project.supplies} supplies`}{' '}
                            on the materials list
                        </p>
                    )}
                </div>
            ))}
            {installation.job_order?.file && (
                <a
                    href={installation.job_order.file.url}
                    target="_blank"
                    rel="noreferrer"
                    className="flex items-center gap-2 text-sm font-semibold underline underline-offset-4"
                >
                    <FileText aria-hidden={true} className="size-4 shrink-0" />
                    <span className="truncate">
                        Job order {installation.job_order.number}
                    </span>
                </a>
            )}
        </section>
    );
}
