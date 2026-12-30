import { useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Calendar } from 'lucide-react';
import { useState } from 'react';
import {
    ScheduleDialog,
    windowButtons,
} from '@/components/staff/calendar-window';
import { Select } from '@/components/staff/select';
import { Badge, Field, StaffButton } from '@/components/staff/ui';
import { assign } from '@/routes/marketing/visits';
import type { VisitToAssign } from '@/types/marketing';

/** A card of the Needs action section on the Leads page. */
export const actionCard =
    'flex flex-col gap-3 rounded-md border border-neutral-200 p-4';

/** A visit on the Leads page, with the window to pick its sales person. Showroom visits shows each person's day. */
export function AssignVisitCard({ visit }: { visit: VisitToAssign }) {
    const [open, setOpen] = useState(false);
    const { declined, soon } = visit;

    return (
        <li className={actionCard}>
            <div className="flex items-center justify-between gap-2">
                <Badge label="Needs Sales" tone="violet" />
                <p className="flex items-center gap-1.5 text-[13px] font-semibold text-violet-800">
                    <Calendar aria-hidden={true} className="size-4" />
                    Showroom visit
                </p>
            </div>
            <div>
                <h3 className="font-sans font-semibold">{visit.client}</h3>
                <p className="text-[13px] text-quiet">{visit.about}</p>
            </div>
            <div className="flex flex-1 flex-col gap-2.5">
                <div>
                    <p className="font-semibold">
                        {visit.day} at {visit.time}
                    </p>
                    {soon && (
                        <p className="text-[13px] text-quiet first-letter:uppercase">
                            {soon}
                        </p>
                    )}
                </div>
                {declined && (
                    <p className="rounded-md border border-amber-200 bg-amber-50 px-2.5 py-2 text-[13px] text-amber-800">
                        Choose another sales person. {declined.name} declined
                        {declined.reason ? `: “${declined.reason}”` : '.'}
                    </p>
                )}
            </div>
            <StaffButton
                size="tap"
                className="w-full"
                onClick={() => setOpen(true)}
            >
                Assign Sales
                <span className="sr-only">, {visit.client}</span>
            </StaffButton>
            {open && (
                <AssignVisitDialog
                    visit={visit}
                    onClose={() => setOpen(false)}
                />
            )}
        </li>
    );
}

function AssignVisitDialog({
    visit,
    onClose,
}: {
    visit: VisitToAssign;
    onClose: () => void;
}) {
    const { declined, people } = visit;
    const form = useForm({
        sales_id: String(people.find((person) => person.free)?.id ?? ''),
    });

    return (
        <ScheduleDialog
            kind="showroom"
            badge={<Badge label="Needs Sales" tone="violet" />}
            title={`Assign Sales to ${visit.client}’s visit`}
            text={visit.about}
            rows={[
                ['When', visit.hours],
                ['Declined by', declined?.name],
                ['Their reason', declined?.reason],
            ]}
            onClose={onClose}
        >
            <form
                className="flex flex-col gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(assign(visit.id), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                    });
                }}
            >
                <Field
                    id="sales"
                    label="Sales person (required)"
                    error={form.errors.sales_id}
                >
                    <Select
                        id="sales"
                        required
                        value={form.data.sales_id}
                        onChange={(event) =>
                            form.setData('sales_id', event.target.value)
                        }
                    >
                        <option value="" disabled>
                            Pick one
                        </option>
                        {people.map((person) => (
                            <option
                                key={person.id}
                                value={person.id}
                                disabled={person.declined}
                            >
                                {person.name},{' '}
                                {person.declined
                                    ? 'declined'
                                    : person.free
                                      ? 'free at that time'
                                      : 'has a visit about then'}
                            </option>
                        ))}
                    </Select>
                </Field>
                <p className="rounded-md bg-neutral-100 px-3 py-2.5">
                    The sales person gets a notice, then approves or declines
                    the visit.
                </p>
                <div className={windowButtons}>
                    <StaffButton variant="outline" size="tap" onClick={onClose}>
                        Back
                    </StaffButton>
                    <StaffButton
                        type="submit"
                        size="tap"
                        disabled={form.processing || !form.data.sales_id}
                    >
                        Assign visit
                    </StaffButton>
                </div>
            </form>
        </ScheduleDialog>
    );
}
