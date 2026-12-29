import { Truck } from 'lucide-react';
import type { ReactNode } from 'react';
import { Panel } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import {
    addDays,
    daysBetween,
    isSunday,
    range,
    shortDay,
    toDate,
} from '@/lib/working-days';
import type { TimelineData } from '@/types/project';

const part = (day: string, options: Intl.DateTimeFormatOptions) =>
    toDate(day).toLocaleDateString('en-US', { timeZone: 'UTC', ...options });

/** The delivery, each project and the installer as bars over whole weeks. */
export function Timeline({
    timeline,
    pickup,
    className,
}: {
    timeline: TimelineData;
    pickup: boolean;
    className?: string;
}) {
    const { delivery, projects, installer } = timeline;
    const bars = [delivery, ...projects, ...(installer ? [installer] : [])];
    const first = bars.map((bar) => bar.from).sort()[0];
    const last = bars
        .map((bar) => bar.to)
        .sort()
        .at(-1)!;
    // From the Monday of the first week to the Sunday of the last.
    const start = addDays(first, -((toDate(first).getUTCDay() + 6) % 7));
    const end = addDays(last, (7 - toDate(last).getUTCDay()) % 7);
    const days = Array.from(
        { length: daysBetween(start, end) + 1 },
        (_, index) => addDays(start, index),
    );
    const holidays = new Map(
        timeline.holidays.map((day) => [day.date, day.name]),
    );
    const isDaily = days.length <= 14;
    const months = [start, end].map((day) => part(day, { month: 'short' }));
    const name = pickup ? 'Pickup' : 'Delivery';

    const row = (
        title: string,
        detail: string,
        bar: { from: string; to: string },
        color: string,
        label?: ReactNode,
    ) => {
        const length = daysBetween(bar.from, bar.to) + 1;
        const text = range(bar.from, bar.to);

        return (
            <div className="flex border-b border-neutral-100">
                <RowHead title={title} detail={detail} />
                <div className="relative flex min-w-0 flex-1">
                    {days.map((day) => (
                        <span
                            key={day}
                            title={holidays.get(day)}
                            className={cn(
                                'flex-1 border-l border-neutral-100',
                                (isSunday(day) || holidays.has(day)) &&
                                    'bg-neutral-100',
                            )}
                        />
                    ))}
                    <span
                        title={text}
                        style={{
                            left: `${(daysBetween(start, bar.from) / days.length) * 100}%`,
                            width: `${(length / days.length) * 100}%`,
                        }}
                        className={cn(
                            'absolute top-1/2 flex h-7 -translate-y-1/2 items-center justify-center overflow-hidden rounded-md text-xs font-semibold whitespace-nowrap',
                            color,
                        )}
                    >
                        {label}
                        <span
                            className={cn(
                                // Only where the dates fit in the bar.
                                (label || length / days.length < 0.35) &&
                                    'sr-only',
                            )}
                        >
                            {text}
                        </span>
                    </span>
                </div>
            </div>
        );
    };

    return (
        <Panel boxed title="Timeline" className={className}>
            <div className="overflow-x-auto">
                {/* A long schedule scrolls sideways, so its weeks stay readable. */}
                <div style={{ minWidth: 104 + (days.length / 7) * 48 }}>
                    <div className="flex border-b border-neutral-200">
                        <p className="w-[104px] shrink-0 py-2.5 pr-2 pl-5 text-xs font-bold uppercase sm:w-[132px]">
                            {[...new Set(months)].join(' to ')}
                        </p>
                        <div className="flex min-w-0 flex-1 py-2.5 text-[11px] leading-tight font-semibold">
                            {isDaily
                                ? days.map((day) => (
                                      <span
                                          key={day}
                                          title={holidays.get(day)}
                                          className={cn(
                                              'flex-1 text-center',
                                              (isSunday(day) ||
                                                  holidays.has(day)) &&
                                                  'text-quiet',
                                          )}
                                      >
                                          <span className="block">
                                              {part(day, {
                                                  weekday: 'narrow',
                                              })}
                                          </span>
                                          <span className="block">
                                              {toDate(day).getUTCDate()}
                                          </span>
                                      </span>
                                  ))
                                : days
                                      .filter((_, index) => index % 7 === 0)
                                      .map((day) => (
                                          <span
                                              key={day}
                                              className="flex-1 pl-1 whitespace-nowrap"
                                          >
                                              {shortDay(day)}
                                          </span>
                                      ))}
                        </div>
                    </div>
                    {row(
                        name,
                        delivery.text,
                        delivery,
                        'bg-sky-700 text-white',
                        <Truck
                            aria-hidden={true}
                            className={cn(
                                'size-4 shrink-0',
                                days.length > 21 &&
                                    delivery.from === delivery.to &&
                                    'hidden',
                            )}
                        />,
                    )}
                    {projects.map((project, index) => (
                        <div key={index}>
                            {row(
                                project.name,
                                `${project.days} working ${project.days === 1 ? 'day' : 'days'}`,
                                project,
                                'bg-neutral-900 text-white',
                            )}
                        </div>
                    ))}
                    {installer &&
                        row(
                            installer.name,
                            range(installer.from, installer.to),
                            installer,
                            'bg-neutral-200 text-neutral-950',
                        )}
                </div>
            </div>
            <p className="px-5 py-2.5 text-[13px] text-quiet">
                Grey days are Sundays and holidays. The team works only on those
                you added.
            </p>
        </Panel>
    );
}

function RowHead({ title, detail }: { title: string; detail: string }) {
    return (
        <div className="w-[104px] shrink-0 py-[9px] pr-2 pl-5 sm:w-[132px]">
            <p className="text-[13px] leading-tight font-semibold break-words">
                {title}
            </p>
            <p className="text-xs text-quiet">{detail}</p>
        </div>
    );
}
