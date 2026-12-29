import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { AdminGrid, SideCard } from '@/components/admin/ui';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { iconButton } from '@/components/staff/row-actions';
import {
    EmptyRow,
    Field,
    inputClass,
    PageHead,
    StaffButton,
} from '@/components/staff/ui';
import { holidays as holidaysPage } from '@/routes/admin';
import { destroy, store } from '@/routes/admin/holidays';

type Day = {
    id: number;
    date: string;
    day: string;
    name: string;
    past: boolean;
};

type Props = {
    years: { year: number; left: number | null; days: Day[] }[];
    visits: Record<string, number>;
    today: string;
};

/** The days nobody works. Visits cannot be booked on them, and project days skip them. */
export default function Holidays({ years, visits, today }: Props) {
    const [removing, setRemoving] = useState<Day | null>(null);

    return (
        <>
            <Head title="Holidays" />
            <PageHead title="Holidays">
                Nobody can book a showroom or site visit on these days, and
                project days skip them unless the Project Coordinator adds one.
            </PageHead>

            <AdminGrid side={<AddHoliday visits={visits} today={today} />}>
                {years.length === 0 && (
                    <div className="rounded-md border border-neutral-200">
                        <EmptyRow>
                            No holidays from this year on. Add the first one.
                        </EmptyRow>
                    </div>
                )}
                {years.map((year) => (
                    <section
                        key={year.year}
                        aria-label={String(year.year)}
                        className="rounded-md border border-neutral-200"
                    >
                        <div className="flex min-h-[54px] items-center justify-between border-b border-neutral-200 px-5 py-2">
                            <h2 className="font-semibold">{year.year}</h2>
                            <span className="text-[13px] text-quiet">
                                {year.left === null
                                    ? `${year.days.length} ${year.days.length === 1 ? 'day' : 'days'}`
                                    : `${year.left} left this year`}
                            </span>
                        </div>
                        <ul className="divide-y divide-neutral-200">
                            {year.days.map((day) => (
                                <li
                                    key={day.id}
                                    className="flex items-center gap-3 py-2 pr-2 pl-5"
                                >
                                    <span
                                        className={
                                            day.past
                                                ? 'w-28 shrink-0 text-sm text-quiet'
                                                : 'w-28 shrink-0 text-sm font-semibold'
                                        }
                                    >
                                        {day.day}
                                    </span>
                                    <span
                                        className={
                                            day.past
                                                ? 'min-w-0 flex-1 text-sm text-quiet'
                                                : 'min-w-0 flex-1 text-sm'
                                        }
                                    >
                                        {day.name}
                                    </span>
                                    {!day.past && (
                                        <button
                                            type="button"
                                            aria-label={`Remove ${day.name}`}
                                            className={iconButton}
                                            onClick={() => setRemoving(day)}
                                        >
                                            <Trash2
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
                <p className="text-[13px] text-quiet">
                    The dates of Eid’l Fitr and Eid’l Adha are announced each
                    year. Add them once they are proclaimed.
                </p>
            </AdminGrid>

            <ConfirmDialog
                open={removing !== null}
                title={`Remove ${removing?.name ?? 'this holiday'}?`}
                description="Visits can be booked that day again, and project days count it as a working day."
                confirm="Remove holiday"
                onClose={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(destroy(removing.id).url, {
                            preserveScroll: true,
                            onFinish: () => setRemoving(null),
                        });
                    }
                }}
            />
        </>
    );
}

function AddHoliday({
    visits,
    today,
}: {
    visits: Record<string, number>;
    today: string;
}) {
    const form = useForm({ date: '', name: '' });
    const booked = form.data.date ? (visits[form.data.date] ?? 0) : 0;

    return (
        <SideCard title="Add a holiday">
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(store(), {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }}
                className="flex flex-col gap-4"
            >
                <Field id="holiday-date" label="Date" error={form.errors.date}>
                    <input
                        id="holiday-date"
                        type="date"
                        required
                        min={today}
                        value={form.data.date}
                        onChange={(event) =>
                            form.setData('date', event.target.value)
                        }
                        aria-invalid={!!form.errors.date}
                        className={inputClass}
                    />
                </Field>
                <Field id="holiday-name" label="Name" error={form.errors.name}>
                    <input
                        id="holiday-name"
                        required
                        maxLength={120}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        aria-invalid={!!form.errors.name}
                        className={inputClass}
                    />
                </Field>
                {booked > 0 && (
                    <p
                        role="status"
                        className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                    >
                        {booked} {booked === 1 ? 'visit is' : 'visits are'}{' '}
                        booked that day. The lead owners are told to move them.
                    </p>
                )}
                <StaffButton type="submit" disabled={form.processing}>
                    Add holiday
                </StaffButton>
            </form>
        </SideCard>
    );
}

Holidays.layout = {
    breadcrumbs: [{ title: 'Holidays', href: holidaysPage() }],
};
