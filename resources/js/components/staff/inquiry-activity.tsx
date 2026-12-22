import { useState } from 'react';
import { PenLine } from 'lucide-react';
import { HistoryChanges, historyIcons } from '@/components/staff/inquiry-parts';
import { cn } from '@/lib/utils';
import type { HistoryEntry } from '@/types/inquiry';

/** Everything that happened to an inquiry, day by day: one kind at a time, or all of it. */
export function InquiryActivity({
    history,
    kinds,
}: {
    history: HistoryEntry[];
    kinds: Record<string, string>;
}) {
    const [kind, setKind] = useState<string | null>(null);
    const count = (name: string | null) =>
        history.filter((entry) => name === null || entry.kind === name).length;
    const shown = history.filter(
        (entry) => kind === null || entry.kind === kind,
    );
    const days = [...new Set(shown.map((entry) => entry.day))];

    return (
        <div className="max-w-[860px]">
            <div
                role="group"
                aria-label="Show only"
                className="mb-5 flex flex-wrap gap-1.5"
            >
                {[null, ...Object.keys(kinds)]
                    .filter((name) => name === null || count(name) > 0)
                    .map((name) => (
                        <button
                            key={name ?? 'all'}
                            type="button"
                            aria-pressed={kind === name}
                            onClick={() => setKind(name)}
                            className={cn(
                                'min-h-11 cursor-pointer rounded-md border px-3.5 text-[13px] font-semibold outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2',
                                kind === name
                                    ? 'border-neutral-900 bg-neutral-900 text-neutral-50'
                                    : 'border-neutral-300 bg-white hover:bg-neutral-100',
                            )}
                        >
                            {name === null ? 'All' : kinds[name]} {count(name)}
                        </button>
                    ))}
            </div>
            {days.map((day) => (
                <section key={day} className="mb-5">
                    <h2 className="mb-2 font-sans text-sm font-bold">{day}</h2>
                    <ol className="divide-y divide-dashed divide-neutral-300 rounded-md border border-neutral-200 px-5">
                        {shown
                            .filter((entry) => entry.day === day)
                            .map((entry) => (
                                <Entry key={entry.id} entry={entry} />
                            ))}
                    </ol>
                </section>
            ))}
        </div>
    );
}

function Entry({ entry }: { entry: HistoryEntry }) {
    const Icon = historyIcons[entry.kind] ?? PenLine;

    return (
        <li className="flex gap-3.5 py-3.5">
            <span className="grid size-[34px] shrink-0 place-items-center rounded-full bg-neutral-100">
                <Icon aria-hidden={true} className="size-4" />
            </span>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap justify-between gap-x-4">
                    <p className="font-semibold break-words">{entry.title}</p>
                    <p className="text-[13px] text-quiet">{entry.time}</p>
                </div>
                <p className="text-[13px] break-words text-quiet">
                    {[entry.by, entry.detail].filter(Boolean).join('. ')}
                </p>
                {entry.reason && (
                    <p className="mt-2 rounded-md bg-neutral-100 px-3.5 py-2.5 break-words whitespace-pre-line">
                        {entry.reason}
                    </p>
                )}
                <HistoryChanges changes={entry.changes} />
            </div>
        </li>
    );
}
