import { addDays, isDay, workingDays } from '@/lib/working-days';
import type { Booking, ScheduleData, ScheduleForm } from '@/types/project';

type Dates = { start: string; end: string };

export type Plan = {
    calendar: ReturnType<typeof workingDays>;
    /** By project id. Null until its start and length are valid. */
    projects: Map<number, Dates | null>;
    /** From the first start to the last end of the projects installed on site. */
    span: (Dates & { extra: string[] }) | null;
    /** The installer's days as the form posts them. */
    installer: ScheduleForm['installer'];
    person: Dates | null;
    /** The installer's other orders on the same days. */
    clashes: Booking[];
    /** The last day of all the projects. */
    done: string | null;
};

/** A date in the past stays valid while it is the saved one. */
export const isKept = (schedule: ScheduleData, id: number, start: string) =>
    start < schedule.today &&
    schedule.form.projects.some(
        (row) => row.id === id && row.starts_on === start,
    );

export const isLength = (value: string, max: number) =>
    /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= max;

/** The dates as they would be, worked out the way the server does. */
export function planOf(
    schedule: ScheduleData,
    data: ScheduleForm,
    /** The installer works on all of the projects' days. */
    follows = false,
): Plan {
    const { holidays, max_days } = schedule;
    const calendar = workingDays(
        holidays.map((day) => day.date),
        max_days,
    );
    const projects = new Map(
        data.projects.map((row) => [
            row.id,
            isDay(row.starts_on) &&
            isLength(row.days, max_days) &&
            (isKept(schedule, row.id, row.starts_on) ||
                // A half-typed year, such as 0002, is no date yet.
                (row.starts_on >= schedule.today &&
                    calendar.isWorking(row.starts_on, row.extra)))
                ? {
                      start: row.starts_on,
                      end: calendar.end(
                          row.starts_on,
                          Number(row.days),
                          row.extra,
                      ),
                  }
                : null,
        ]),
    );
    const installed = schedule.projects
        .filter((project) => project.installed)
        .map((project) => project.id);
    const mine = installed.flatMap((id) => projects.get(id) ?? []);
    const span =
        mine.length > 0 &&
        mine.length === installed.length &&
        // Nothing is left to plan for the installer once their projects are finished.
        schedule.projects.some(
            (project) => project.installed && !project.settled,
        )
            ? {
                  start: mine.map((dates) => dates.start).sort()[0],
                  end: mine
                      .map((dates) => dates.end)
                      .sort()
                      .at(-1)!,
                  // Every Sunday and holiday added to those projects.
                  extra: data.projects
                      .filter((row) => installed.includes(row.id))
                      .flatMap((row) => row.extra),
              }
            : null;

    let { installer } = data;

    if (follows && span && schedule.installer) {
        let days = 0;

        for (let day = span.start; day <= span.end; day = addDays(day, 1)) {
            days += calendar.isWorking(day, span.extra) ? 1 : 0;
        }

        installer = { starts_on: span.start, days: String(days) };
    }

    const person =
        span &&
        installer &&
        isDay(installer.starts_on) &&
        isLength(installer.days, max_days)
            ? {
                  start: installer.starts_on,
                  end: calendar.end(
                      installer.starts_on,
                      Number(installer.days),
                      span.extra,
                  ),
              }
            : null;

    return {
        calendar,
        projects,
        span,
        installer,
        person,
        clashes: person
            ? schedule.bookings.filter(
                  (one) => one.from <= person.end && one.to >= person.start,
              )
            : [],
        done:
            [...projects.values()]
                .flatMap((dates) => dates?.end ?? [])
                .sort()
                .at(-1) ?? null,
    };
}

/** The day the delivery ends, which can be days after it leaves. */
export function arrival(data: ScheduleForm, maxHours: number) {
    if (
        !isDay(data.delivery_date) ||
        !isLength(data.delivery_hours, maxHours)
    ) {
        return null;
    }

    const [hour, minute] = data.delivery_time.split(':').map(Number);

    return addDays(
        data.delivery_date,
        Math.floor((hour + minute / 60 + Number(data.delivery_hours)) / 24),
    );
}
