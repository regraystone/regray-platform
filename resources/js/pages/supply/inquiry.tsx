import { Link } from '@inertiajs/react';
import { PackageCheck } from 'lucide-react';
import type { InquiryTab } from '@/components/staff/inquiry-overview';
import { InquiryPage } from '@/components/staff/inquiry-page';
import { Badge, labelClass, staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/supply';
import { show } from '@/routes/supply/inquiries';
import type { HistoryEntry, InquiryDetail } from '@/types/inquiry';
import type { StatusBadge } from '@/types/marketing';
import type { InquiryProgress } from '@/types/sales';

type Supply = {
    url: string | null;
    reached: boolean;
    progress: { done: number; total: number };
    lines: {
        key: string;
        name: string;
        project: string;
        need: string;
        state: StatusBadge;
    }[];
};

type Props = {
    tab: InquiryTab;
    inquiry: InquiryDetail;
    progress: InquiryProgress;
    history: HistoryEntry[];
    histories: Record<string, string>;
    supply: Supply;
};

/** An inquiry as Supply Operations reads it. They change only its stock and materials. */
export default function SupplyInquiryPage({
    tab,
    inquiry,
    progress,
    history,
    histories,
    supply,
}: Props) {
    const { reference } = inquiry;
    const tabHref = (name: InquiryTab) =>
        show(reference, name === 'overview' ? {} : { query: { tab: name } });
    const button = (size: 'base' | 'bar') =>
        supply.url && (
            <Link
                href={supply.url}
                className={staffButton({ size, className: 'w-full lg:w-auto' })}
            >
                <PackageCheck aria-hidden={true} className="size-4" />
                Open materials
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
            money={<MaterialsBox supply={supply} />}
        />
    );
}

/** The order's stone, finished furniture and supplies, and how far each is. */
function MaterialsBox({ supply }: { supply: Supply }) {
    return (
        <section
            aria-labelledby="materials"
            className="flex flex-col gap-3 rounded-md border border-neutral-900 p-4 ring-1 ring-neutral-900 lg:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="materials"
                    className="text-xl font-semibold tracking-[-0.02em]"
                >
                    Materials
                </h2>
                {supply.reached ? (
                    <Badge
                        label={`${supply.progress.done} of ${supply.progress.total} ready`}
                        tone="blue"
                    />
                ) : (
                    <Badge label="Before release" tone="slate" />
                )}
            </div>
            {supply.lines.length === 0 ? (
                <p className="text-sm text-quiet">
                    Nothing on this order comes from the inventory.
                </p>
            ) : (
                supply.lines.map((line) => (
                    <div key={line.key}>
                        <p className={labelClass}>{line.project}</p>
                        <div className="mt-1 flex flex-wrap items-center justify-between gap-2">
                            <span className="text-sm">
                                {line.name}
                                <span className="text-quiet">
                                    , {line.need}
                                </span>
                            </span>
                            <Badge {...line.state} />
                        </div>
                    </div>
                ))
            )}
        </section>
    );
}
