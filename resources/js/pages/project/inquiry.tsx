import { Link } from '@inertiajs/react';
import { CalendarRange } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { labelClass, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/project';
import { show } from '@/routes/project/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { InquiryProgress } from '@/types/sales';

type Project = {
    url: string;
    action: string;
    target: string;
    note: string | null;
    finished: number;
    projects: number;
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    project: Project;
};

/** An inquiry as the Project Coordinator reads it. They change its dates and progress on Projects. */
export default function ProjectInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    project,
}: Props) {
    const { reference } = inquiry;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });
    const button = (size: 'base' | 'bar') => (
        <Link
            href={project.url}
            className={staffButton({ size, className: 'w-full lg:w-auto' })}
        >
            <CalendarRange aria-hidden={true} className="size-4" />
            {project.action}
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
            money={
                <section
                    aria-labelledby="schedule"
                    className="flex flex-col gap-3 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
                >
                    <h2
                        id="schedule"
                        className="text-xl font-semibold tracking-[-0.02em]"
                    >
                        Schedule
                    </h2>
                    <div>
                        <p className={labelClass}>Target completion</p>
                        <p className="mt-1 text-sm font-semibold">
                            {project.target}
                        </p>
                        {project.note && (
                            <p className="text-[13px] text-quiet">
                                {project.note}
                            </p>
                        )}
                    </div>
                    <div>
                        <p className={labelClass}>Finished</p>
                        <p className="mt-1 text-sm">
                            {project.finished} of {project.projects}{' '}
                            {project.projects === 1 ? 'project' : 'projects'}
                        </p>
                    </div>
                </section>
            }
        />
    );
}
