import { Link } from '@inertiajs/react';
import { MapPin, MessageCircleMore } from 'lucide-react';
import { Badge, staffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { DraftsmanVisit } from '@/types/draftsman';

/** The date of a visit as a small calendar leaf. */
export function DateLeaf({ visit }: { visit: DraftsmanVisit }) {
    return (
        <span className="grid size-14 shrink-0 place-content-center rounded-md border border-neutral-200 text-center">
            <span className="text-[11px] font-semibold tracking-wide">
                {visit.month}
            </span>
            <span className="text-xl leading-none font-bold">{visit.day}</span>
        </span>
    );
}

/** A site visit the draftsman goes to with Sales: when, where and with whom. They cannot change it. */
export function VisitDetails({
    visit,
    showInquiry = true,
}: {
    visit: DraftsmanVisit;
    showInquiry?: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <div className="flex items-start gap-3">
                <DateLeaf visit={visit} />
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold">{visit.when}</p>
                    <p className="text-[13px] text-quiet">
                        {showInquiry && `${visit.reference}, ${visit.client}. `}
                        {visit.state}.
                    </p>
                    {visit.reason && (
                        <p className="mt-1 text-[13px]">“{visit.reason}”</p>
                    )}
                </div>
            </div>
            <dl className="flex flex-col divide-y divide-dashed divide-neutral-200 text-sm">
                {[
                    ['With', visit.sales ? `${visit.sales}, Sales` : 'Sales'],
                    ['Site', visit.address ?? 'No address yet'],
                    ['Projects', visit.projects],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="flex justify-between gap-4 py-2.5"
                    >
                        <dt className="text-quiet">{label}</dt>
                        <dd className="text-right font-semibold">{value}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-col gap-2">
                {showInquiry && visit.chat_url && (
                    <Link
                        href={visit.chat_url}
                        className={staffButton({
                            variant: 'outline',
                            className: 'w-full',
                        })}
                    >
                        <MessageCircleMore
                            aria-hidden={true}
                            className="size-4"
                        />
                        Open group chat
                    </Link>
                )}
                {visit.map && (
                    <a
                        href={visit.map}
                        target="_blank"
                        rel="noreferrer"
                        className="flex items-center justify-center gap-2 py-2 text-sm font-semibold underline underline-offset-4"
                    >
                        <MapPin aria-hidden={true} className="size-4" />
                        {visit.pinned
                            ? 'Open the pin on a map'
                            : 'Find the address on a map'}
                    </a>
                )}
            </div>
        </div>
    );
}

/** One visit in a list: its date, the client and its state. */
export function VisitRow({
    visit,
    className,
}: {
    visit: DraftsmanVisit;
    className?: string;
}) {
    return (
        <div className={cn('flex items-start gap-3', className)}>
            <DateLeaf visit={visit} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2 font-semibold">
                    {visit.reference}, {visit.client}
                    <Badge {...visit.status} />
                </p>
                <p className="text-sm">{visit.when}</p>
                <p className="text-[13px] text-quiet">
                    {visit.address ?? 'No address yet'}.{' '}
                    {visit.sales ? `With ${visit.sales}. ` : ''}
                    {visit.state}.
                </p>
            </div>
        </div>
    );
}
