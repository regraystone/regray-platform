import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { ClientChoice } from '@/components/staff/client-choice';
import { ClosedDays } from '@/components/staff/closed-days';
import {
    ActionBar,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { VisitTimeFields } from '@/components/staff/visit-time-fields';
import { visits } from '@/routes/marketing';
import { create, store } from '@/routes/marketing/visits';
import type { ClosedDay, Option } from '@/types/marketing';

type Props = {
    client: {
        id: number;
        name: string;
        phone: string | null;
        has_account: boolean;
    } | null;
    clients: { id: number; name: string }[];
    times: Option[];
    today: string;
    closed: ClosedDay[];
};

export default function BookVisit({
    client,
    clients,
    times,
    today,
    closed,
}: Props) {
    return (
        <>
            <Head title="Book a visit" />
            <Link
                href={visits()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Showroom
                visits
            </Link>
            <PageHead
                title="Book a visit"
                plain
                action={
                    <Link
                        href={visits()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to visits
                    </Link>
                }
            >
                {client
                    ? `For ${client.name}${client.phone ? `, ${client.phone}` : ''}.`
                    : 'A visit takes one hour, at the Makati showroom.'}
            </PageHead>

            {client ? (
                <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                    <VisitForm client={client} times={times} today={today} />
                    <ClosedDays
                        title="Closed days"
                        days={closed}
                        className="lg:w-[360px] lg:shrink-0"
                    />
                </div>
            ) : (
                <ClientChoice
                    clients={clients}
                    next="visit"
                    onPick={(picked) =>
                        router.visit(create({ query: { client: picked.id } }))
                    }
                />
            )}
        </>
    );
}

function VisitForm({
    client,
    times,
    today,
}: {
    client: NonNullable<Props['client']>;
    times: Option[];
    today: string;
}) {
    const form = useForm({
        client_id: client.id,
        date: '',
        time: '',
        notes: '',
    });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(store(), { preserveScroll: true });
            }}
            className="min-w-0 lg:flex-1"
        >
            <Panel
                title="The visit"
                bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
            >
                <VisitTimeFields
                    date={form.data.date}
                    time={form.data.time}
                    times={times}
                    today={today}
                    errors={form.errors}
                    onChange={(changes) =>
                        form.setData((data) => ({ ...data, ...changes }))
                    }
                />
                <Field
                    id="notes"
                    label="What they want to see"
                    optional
                    error={form.errors.notes}
                >
                    <textarea
                        id="notes"
                        rows={3}
                        maxLength={1000}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        className={inputClass}
                    />
                </Field>
                <p className="text-[13px] text-quiet">
                    A visit takes one hour. Next, you pick the sales person who
                    will meet them.
                    {!client.has_account &&
                        ' They have no account, so tell them the time yourself.'}
                </p>
                <StaffButton
                    type="submit"
                    disabled={form.processing}
                    className="hidden self-start lg:inline-flex"
                >
                    {form.processing ? 'Booking…' : 'Book the visit'}
                </StaffButton>
            </Panel>
            <ActionBar>
                <StaffButton
                    type="submit"
                    size="bar"
                    disabled={form.processing}
                >
                    {form.processing ? 'Booking…' : 'Book the visit'}
                </StaffButton>
            </ActionBar>
        </form>
    );
}

BookVisit.layout = {
    breadcrumbs: [
        { title: 'Showroom visits', href: visits() },
        { title: 'Book a visit', href: create() },
    ],
};
