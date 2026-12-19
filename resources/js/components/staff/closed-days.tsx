import { Panel } from '@/components/staff/ui';
import type { ClosedDay } from '@/types/marketing';

/** The holidays, when the showroom takes no visits. */
export function ClosedDays({
    title,
    days,
    className,
}: {
    title: string;
    days: ClosedDay[];
    className?: string;
}) {
    return (
        <Panel
            title={title}
            className={className}
            bodyClassName="px-4 py-2 lg:p-5"
        >
            {days.length === 0 ? (
                <p className="text-quiet">No closed days.</p>
            ) : (
                <dl className="divide-y divide-dashed divide-neutral-200">
                    {days.map((day) => (
                        <div
                            key={day.id}
                            className="flex items-baseline justify-between gap-4 py-2"
                        >
                            <dt className="shrink-0 text-[13px] text-quiet">
                                {day.day}
                            </dt>
                            <dd className="text-right font-semibold">
                                {day.name}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </Panel>
    );
}
