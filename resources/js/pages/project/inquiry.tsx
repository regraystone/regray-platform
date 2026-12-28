import { Link } from '@inertiajs/react';
import { CalendarRange, FolderKanban, MessageCircleMore } from 'lucide-react';
import type { ReactNode } from 'react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { Badge, labelClass, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/project';
import { show } from '@/routes/project/inquiries';
import { show as showProject } from '@/routes/project/projects';
import { inbox } from '@/routes/staff';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { StatusBadge } from '@/types/marketing';
import type { InquiryProgress } from '@/types/sales';

type Schedule = {
    needs_dates: boolean;
    /** The date the client asked for. */
    wanted: string | null;
    finish: string | null;
    state: StatusBadge;
    finished: number;
    projects: { id: number; name: string; dates: string; state: StatusBadge }[];
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    schedule: Schedule;
};

/** An inquiry as the Project Coordinator reads it. They change its dates and progress on Projects. */
export default function ProjectInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    schedule,
}: Props) {
    const { reference, group_chat_id } = inquiry;
    const Icon = schedule.needs_dates ? CalendarRange : FolderKanban;
    const openChat = (label: string, className?: string) =>
        group_chat_id !== null && (
            <Link
                href={inbox({ query: { chat: group_chat_id } })}
                aria-label="Open chat"
                className={staffButton({ variant: 'outline', className })}
            >
                <MessageCircleMore aria-hidden={true} className="size-4" />
                {label}
            </Link>
        );
    const openProject = (size: 'base' | 'bar') => (
        <Link
            href={showProject(reference)}
            className={staffButton({ size, className: 'w-full lg:w-auto' })}
        >
            <Icon aria-hidden={true} className="size-4" />
            {schedule.needs_dates ? 'Set the dates' : 'Open the project'}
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
            tabHref={(name) =>
                show(
                    reference,
                    name === 'overview' ? {} : { query: { tab: name } },
                )
            }
            actions={
                <>
                    {openChat('Open chat')}
                    {openProject('base')}
                </>
            }
            bar={
                <>
                    {openChat('Chat', 'min-h-12 shrink-0')}
                    {openProject('bar')}
                </>
            }
            money={<ScheduleBox schedule={schedule} />}
        />
    );
}

/** When each project is worked on, and when all of them are done. */
function ScheduleBox({ schedule }: { schedule: Schedule }) {
    const { projects, finished, wanted, finish, state } = schedule;

    return (
        <section
            aria-labelledby="schedule"
            className="flex flex-col gap-3 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="schedule"
                    className="text-xl font-semibold tracking-[-0.02em]"
                >
                    Schedule
                </h2>
                <Badge
                    label={`${finished} of ${projects.length} finished`}
                    tone={finished === projects.length ? 'green' : 'sky'}
                />
            </div>
            {projects.map((project) => (
                <Line
                    key={project.id}
                    label={project.name}
                    badge={project.state}
                >
                    {project.dates}
                </Line>
            ))}
            <Line label="Client wants it by">{wanted ?? 'No date given'}</Line>
            <Line label="Planned finish" badge={state}>
                {finish ?? 'No dates yet'}
            </Line>
        </section>
    );
}

function Line({
    label,
    badge,
    children,
}: {
    label: string;
    badge?: StatusBadge;
    children: ReactNode;
}) {
    return (
        <div>
            <p className={`${labelClass} break-words`}>{label}</p>
            <div className="mt-1 flex flex-wrap items-center justify-between gap-2 text-sm">
                <span>{children}</span>
                {badge && <Badge {...badge} />}
            </div>
        </div>
    );
}
