import {
    Calendar,
    Check,
    FileText,
    MessageCircleMore,
    Package,
    PenLine,
    RefreshCw,
    Stamp,
    Wallet,
} from 'lucide-react';
import type { HistoryEntry } from '@/types/inquiry';

export const historyIcons: Record<string, typeof Check> = {
    status: RefreshCw,
    approval: Check,
    quotation: Stamp,
    payment: Wallet,
    schedule: Calendar,
    inquiry: PenLine,
    file: FileText,
    chat: MessageCircleMore,
    inventory: Package,
};

/** What an edit changed, from what to what. */
export function HistoryChanges({
    changes,
}: {
    changes: HistoryEntry['changes'];
}) {
    if (changes.length === 0) {
        return null;
    }

    return (
        <details className="mt-1 text-[13px]">
            <summary className="cursor-pointer py-1 font-semibold underline underline-offset-4">
                See what changed
            </summary>
            <dl className="mt-1 flex flex-col gap-2.5">
                {changes.map((change, index) => (
                    <div
                        key={index}
                        className="rounded-md bg-neutral-100 px-3 py-2"
                    >
                        <dt className="font-semibold">{change.label}</dt>
                        <dd>
                            <span className="text-quiet">Before:</span>{' '}
                            {change.old ?? 'Nothing'}
                        </dd>
                        <dd>
                            <span className="text-quiet">After:</span>{' '}
                            {change.new ?? 'Nothing'}
                        </dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}
