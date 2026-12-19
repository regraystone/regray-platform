import { useForm } from '@inertiajs/react';
import { Select } from '@/components/staff/select';
import { Field, StaffButton } from '@/components/staff/ui';
import { assign } from '@/routes/marketing/visits';
import type { VisitPerson, VisitRow } from '@/types/marketing';

/** The short form on the Leads page. Showroom visits shows each person's day. */
export function AssignVisitForm({
    visit,
}: {
    visit: VisitRow & { people: VisitPerson[] };
}) {
    const form = useForm({
        sales_id: String(visit.people.find((person) => person.free)?.id ?? ''),
    });
    const id = `visit-sales-${visit.id}`;

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(assign(visit.id), { preserveScroll: true });
            }}
            className="flex flex-col gap-4 p-4 lg:p-5"
        >
            <div>
                <p className="font-semibold">{visit.client}</p>
                <p className="text-[13px] text-quiet">
                    {visit.day}, {visit.time}
                </p>
            </div>
            <Field id={id} label="Assign Sales" error={form.errors.sales_id}>
                <Select
                    id={id}
                    required
                    value={form.data.sales_id}
                    onChange={(event) =>
                        form.setData('sales_id', event.target.value)
                    }
                >
                    <option value="" disabled>
                        Pick one
                    </option>
                    {visit.people.map((person) => (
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
            <StaffButton
                type="submit"
                variant="outline"
                disabled={form.processing}
            >
                Assign visit
            </StaffButton>
        </form>
    );
}
