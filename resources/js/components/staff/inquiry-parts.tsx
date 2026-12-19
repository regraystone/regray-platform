import {
    Calendar,
    Check,
    FileText,
    MessageCircleMore,
    PenLine,
    RefreshCw,
    Stamp,
} from 'lucide-react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { Panel } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { InquiryDetail, HistoryEntry } from '@/types/inquiry';

/** One project of an inquiry: its service, stones or furniture, answers and files. */
export function ProjectPanel({
    project,
    number,
    className,
}: {
    project: InquiryDetail['projects'][number];
    number: number;
    className?: string;
}) {
    return (
        <Panel
            title={`Project ${number}: ${project.name}`}
            className={className}
            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
        >
            <Details
                rows={[
                    ['Service', project.service],
                    ...project.answers.map((row): [string, string] => [
                        row.question,
                        row.answer,
                    ]),
                    ['Preferred brands', project.brands.join(', ')],
                    [
                        'Stone',
                        project.wants_stone_advice
                            ? 'Wants Regray to recommend one'
                            : null,
                    ],
                ]}
            />
            {project.items.length > 0 && (
                <ul className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
                    {project.items.map((item) => (
                        <li
                            key={item.id}
                            className="flex justify-between gap-4 px-4 py-3"
                        >
                            <div>
                                <p className="font-semibold">{item.name}</p>
                                {item.details && (
                                    <p className="text-[13px] text-quiet">
                                        {item.details}
                                    </p>
                                )}
                            </div>
                            <p className="shrink-0">
                                {item.quantity}{' '}
                                {item.quantity === 1 ? 'piece' : 'pieces'}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
            {project.notes && (
                <p className="whitespace-pre-line">{project.notes}</p>
            )}
            {project.files.length > 0 && <FileLinks files={project.files} />}
        </Panel>
    );
}

/** The rows that say where the work is and how it gets there. */
export function siteRows(inquiry: InquiryDetail): [string, string | null][] {
    return [
        ['How they get it', inquiry.delivery_method],
        ['Address', inquiry.address?.line ?? null],
        ['Landmark', inquiry.address?.landmark ?? null],
        [
            'Contact at the site',
            [inquiry.address?.contact_name, inquiry.address?.contact_phone]
                .filter(Boolean)
                .join(', '),
        ],
        ['Property type', inquiry.property_type],
        ['Target date', inquiry.target_date],
        ['How it came in', inquiry.source],
    ];
}

const icons: Record<string, typeof Check> = {
    status: RefreshCw,
    approval: Check,
    quotation: Stamp,
    schedule: Calendar,
    inquiry: PenLine,
    file: FileText,
    chat: MessageCircleMore,
};

/** The history of an inquiry, one kind at a time or all of it. */
export function HistoryPanel({
    entries,
    kinds,
    limit,
    onMore,
    className,
}: {
    entries: HistoryEntry[];
    kinds: Record<string, string>;
    /** Shows only the latest ones, with a way to see the rest. */
    limit?: number;
    onMore?: () => void;
    className?: string;
}) {
    const [kind, setKind] = useState<string | null>(null);
    const used = Object.keys(kinds).filter((name) =>
        entries.some((entry) => entry.kind === name),
    );
    const shown = entries.filter(
        (entry) => kind === null || entry.kind === kind,
    );
    const visible = limit ? shown.slice(0, limit) : shown;

    return (
        <Panel title="History" className={className}>
            {!limit && used.length > 1 && (
                <div
                    role="group"
                    aria-label="Show only"
                    className="flex flex-wrap gap-1.5 border-b border-neutral-200 px-4 py-3 lg:px-5"
                >
                    {[null, ...used].map((name) => (
                        <button
                            key={name ?? 'all'}
                            type="button"
                            aria-pressed={kind === name}
                            onClick={() => setKind(name)}
                            className={cn(
                                'min-h-9 cursor-pointer rounded-md border px-3 text-[13px] font-semibold outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 max-lg:min-h-11',
                                kind === name
                                    ? 'border-neutral-900 bg-neutral-900 text-neutral-50'
                                    : 'border-neutral-300 bg-white hover:bg-neutral-100',
                            )}
                        >
                            {name === null ? 'All' : kinds[name]}
                        </button>
                    ))}
                </div>
            )}
            <ol className="divide-y divide-dashed divide-neutral-300 px-4 lg:px-5">
                {visible.map((entry) => (
                    <HistoryRow key={entry.id} entry={entry} />
                ))}
            </ol>
            {limit && onMore && entries.length > limit && (
                <div className="border-t border-neutral-200 px-4 py-2 lg:px-5">
                    <button
                        type="button"
                        onClick={onMore}
                        className="min-h-11 cursor-pointer text-[13px] font-semibold underline underline-offset-4"
                    >
                        See all {entries.length} entries
                    </button>
                </div>
            )}
        </Panel>
    );
}

function HistoryRow({ entry }: { entry: HistoryEntry }) {
    const Icon = icons[entry.kind] ?? PenLine;

    return (
        <li className="flex gap-3.5 py-4">
            <span className="grid size-[34px] shrink-0 place-items-center rounded-full bg-neutral-100">
                <Icon aria-hidden={true} className="size-4" />
            </span>
            <div className="min-w-0 flex-1">
                <div className="flex flex-col lg:flex-row lg:justify-between lg:gap-6">
                    <p className="font-semibold break-words">{entry.title}</p>
                    <p className="shrink-0 text-[13px] text-quiet max-lg:order-last">
                        {entry.when}
                    </p>
                </div>
                <p className="text-[13px] break-words text-quiet">
                    {[entry.by, entry.detail].filter(Boolean).join('. ')}
                </p>
                {entry.reason && (
                    <p className="mt-0.5 text-[13px] break-words">
                        {entry.reason}
                    </p>
                )}
                {entry.changes.length > 0 && (
                    <details className="mt-1 text-[13px]">
                        <summary className="cursor-pointer py-1 font-semibold underline underline-offset-4">
                            See what changed
                        </summary>
                        <dl className="mt-1 flex flex-col gap-2.5">
                            {entry.changes.map((change, index) => (
                                <div
                                    key={index}
                                    className="rounded-md bg-neutral-100 px-3 py-2"
                                >
                                    <dt className="font-semibold">
                                        {change.label}
                                    </dt>
                                    <dd>
                                        <span className="text-quiet">
                                            Before:
                                        </span>{' '}
                                        {change.old ?? 'Nothing'}
                                    </dd>
                                    <dd>
                                        <span className="text-quiet">
                                            After:
                                        </span>{' '}
                                        {change.new ?? 'Nothing'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </details>
                )}
            </div>
        </li>
    );
}
