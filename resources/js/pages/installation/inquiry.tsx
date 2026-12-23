import { Link } from '@inertiajs/react';
import { MessageCircleMore } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { Avatar, Badge, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/installation';
import { show } from '@/routes/installation/inquiries';
import { inbox } from '@/routes/staff';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type {
    InstallationJobOrder,
    OrderInstaller,
} from '@/types/installation';
import type { InquiryProgress } from '@/types/sales';

type Installation = {
    url: string;
    job_order: InstallationJobOrder | null;
    installer: OrderInstaller | null;
    projects: { name: string; checked: boolean; materials: number }[];
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    installation: Installation;
};

/** An inquiry as the Installation Coordinator reads it. They change only its installer and materials list. */
export default function InstallationInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    installation,
}: Props) {
    const { reference, group_chat_id } = inquiry;
    const openChat = (className?: string) =>
        group_chat_id !== null && (
            <Link
                href={inbox({ query: { chat: group_chat_id } })}
                className={staffButton({ variant: 'outline', className })}
            >
                <MessageCircleMore aria-hidden={true} className="size-4" />
                Open chat
            </Link>
        );
    const openAssignment = (size: 'tap' | 'bar', className?: string) => (
        <Link
            href={installation.url}
            className={staffButton({ size, className })}
        >
            Open assignment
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
            actions={openChat()}
            nextActions={openAssignment('tap', 'max-lg:hidden')}
            bar={
                <>
                    {openChat('min-h-12 shrink-0')}
                    {openAssignment('bar')}
                </>
            }
            money={<InstallerBox installation={installation} />}
        />
    );
}

/** Who installs it, what they checked, and the job order they work from. */
function InstallerBox({ installation }: { installation: Installation }) {
    const { installer, projects, job_order } = installation;

    return (
        <section
            aria-labelledby="installer"
            className="rounded-md border border-neutral-900 text-sm ring-1 ring-neutral-900"
        >
            <div className="flex min-h-[60px] items-center justify-between gap-3 border-b border-neutral-200 px-5 py-2">
                <h2
                    id="installer"
                    className="font-sans text-base font-semibold"
                >
                    Installer
                </h2>
                <Badge
                    label={installer ? 'Assigned' : 'Not assigned'}
                    tone={installer ? 'green' : 'amber'}
                />
            </div>
            <div className="flex flex-col divide-y divide-dashed divide-neutral-300 px-5 py-1.5">
                {installer && (
                    <div className="flex items-center gap-3 py-2">
                        <Avatar name={installer.name} className="size-11" />
                        <div className="min-w-0">
                            <p className="font-semibold break-words">
                                {installer.name}
                            </p>
                            <p className="text-[13px] text-quiet">
                                {installer.phone}
                            </p>
                        </div>
                    </div>
                )}
                {projects.map((project, index) => (
                    <div key={index} className="py-2.5">
                        <p className="font-semibold break-words">
                            {project.name}
                        </p>
                        <p className="text-[13px] text-quiet">
                            {project.checked ? 'Checked' : 'Not checked yet'},{' '}
                            {project.materials === 0
                                ? 'no materials'
                                : project.materials === 1
                                  ? '1 material'
                                  : `${project.materials} materials`}
                        </p>
                    </div>
                ))}
            </div>
            {job_order?.file && (
                <a
                    href={job_order.file.url}
                    target="_blank"
                    rel="noreferrer"
                    className="mx-5 mb-3 inline-flex min-h-11 items-center text-[13px] font-semibold underline underline-offset-4"
                >
                    Open job order {job_order.number}
                </a>
            )}
        </section>
    );
}
