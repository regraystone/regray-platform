import { useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Select } from '@/components/staff/select';
import { FormDialog } from '@/components/staff/supply-window';
import { Field } from '@/components/staff/ui';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import { assign, store } from '@/routes/marketing/visits';
import type { Option, SelectedVisit } from '@/types/marketing';

type Person = { id: number; name: string; declined?: boolean };

function SalesPerson({
    value,
    people,
    error,
    onChange,
}: {
    value: string;
    people: Person[];
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field
            id="sales_id"
            label="Sales person"
            hint="They approve the visit."
            error={error}
        >
            <Select
                id="sales_id"
                required
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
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
                        {person.name}
                        {person.declined && ', declined'}
                    </option>
                ))}
            </Select>
        </Field>
    );
}

/** Asks a sales person to take a visit nobody has yet. */
export function AssignVisit({
    visit,
    onClose,
}: {
    visit: SelectedVisit;
    onClose: () => void;
}) {
    const form = useForm({ sales_id: '' });

    return (
        <FormDialog
            title={`Choose a sales person for ${visit.client}`}
            description={`${visit.day} at ${visit.time}.${visit.declined ? ` ${visit.declined.split('. ')[0]}.` : ''}`}
            confirm="Assign"
            back="Cancel"
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() =>
                form.submit(assign(visit.id), { preserveScroll: true })
            }
        >
            <SalesPerson
                value={form.data.sales_id}
                people={visit.people}
                error={form.errors.sales_id}
                onChange={(id) => form.setData('sales_id', id)}
            />
        </FormDialog>
    );
}

export type Booking = {
    clients: { id: number; name: string }[];
    salesPeople: Person[];
    /** Whom the window opens for. */
    client: number | null;
};

/** Books a showroom visit for a client, and asks a sales person at once. */
export function BookVisitWindow({
    booking,
    times,
    today,
    onClose,
}: {
    booking: Booking;
    times: Option[];
    today: string;
    onClose: () => void;
}) {
    const form = useForm({
        client_id: String(booking.client ?? ''),
        date: '',
        time: '',
        sales_id: '',
    });
    const { data, setData, errors } = form;

    return (
        <FormDialog
            title="Book a showroom visit"
            confirm="Book visit"
            back="Cancel"
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() =>
                form.submit(store(), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            <Field id="client_id" label="Client" error={errors.client_id}>
                <Select
                    id="client_id"
                    required
                    value={data.client_id}
                    onChange={(event) =>
                        setData('client_id', event.target.value)
                    }
                    aria-invalid={!!errors.client_id}
                >
                    <option value="" disabled>
                        Pick one
                    </option>
                    {booking.clients.map((client) => (
                        <option key={client.id} value={client.id}>
                            {client.name}
                        </option>
                    ))}
                </Select>
            </Field>
            <VisitTimeFields
                date={data.date}
                time={data.time}
                times={times}
                today={today}
                errors={errors}
                onChange={(changes) =>
                    setData((now) => ({ ...now, ...changes }))
                }
            />
            <SalesPerson
                value={data.sales_id}
                people={booking.salesPeople}
                error={errors.sales_id}
                onChange={(id) => setData('sales_id', id)}
            />
        </FormDialog>
    );
}
