import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, ChevronLeft, UserRoundSearch } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { leads } from '@/routes/marketing';
import { onFile, store, use } from '@/routes/marketing/clients';
import type { Option } from '@/types/marketing';

type Match = {
    id: number;
    name: string;
    account: string;
    owner: 'you' | 'none' | 'other';
    owner_name: string | null;
};

const ownerText = (match: Match) =>
    match.owner === 'you'
        ? 'You already own this lead.'
        : match.owner === 'other'
          ? `${match.owner_name} owns this lead, so ask them to record it.`
          : 'Nobody owns this lead yet. Using the record claims it for you.';

const steps = [
    'Save the client, then create the inquiry for them.',
    'Sales logs their replies as notes, because there is no group chat.',
    'The Records Coordinator records their approvals, with proof.',
    'If they register later with the same verified phone or email, the Administrator links the record.',
];

export default function RecordClient({
    sources,
    next,
}: {
    sources: Option[];
    next: 'inquiry' | 'visit';
}) {
    const form = useForm({
        full_name: '',
        phone: '',
        email: '',
        company: '',
        source: sources[0]?.value ?? '',
        notes: '',
        different_person: false,
        next,
    });
    const [match, setMatch] = useState<Match | null>(null);
    const { phone, email, different_person: different } = form.data;
    const onFileNow = match !== null && !different;

    useEffect(() => {
        const ready =
            phone.replace(/\D/g, '').length >= 9 || /\S+@\S+\.\S+/.test(email);

        if (!ready) {
            setMatch(null);

            return;
        }

        let current = true;
        const timer = setTimeout(() => {
            void fetch(onFile({ query: { phone, email } }).url, {
                headers: { Accept: 'application/json' },
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((data: { match: Match | null } | null) => {
                    if (current && data) {
                        setMatch(data.match);
                    }
                })
                // The server checks again when the client is saved.
                .catch(() => undefined);
        }, 400);

        return () => {
            current = false;
            clearTimeout(timer);
        };
    }, [phone, email]);

    const change =
        (
            name:
                | 'full_name'
                | 'phone'
                | 'email'
                | 'company'
                | 'source'
                | 'notes',
        ) =>
        (
            event: React.ChangeEvent<
                HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
            >,
        ) =>
            form.setData((data) => ({
                ...data,
                [name]: event.target.value,
                // A new phone or email may belong to someone else again.
                different_person:
                    name === 'phone' || name === 'email'
                        ? false
                        : data.different_person,
            }));

    const useRecord = () =>
        match &&
        router.post(use(match.id), {
            next: form.data.next,
            source: form.data.source,
        });

    return (
        <>
            <Head title="Record a client" />
            <Link
                href={leads()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Leads
            </Link>
            <PageHead
                title="Record a client"
                plain
                action={
                    <Link
                        href={leads()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to leads
                    </Link>
                }
            >
                <span className="lg:hidden">
                    Walk-in, phone, email or social media. No login.
                </span>
                <span className="hidden lg:inline">
                    For a walk-in, phone, email or social media inquiry. The
                    client gets no login, and you become their lead owner.
                </span>
            </PageHead>

            <form
                id="record-client"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (!onFileNow) {
                        form.submit(store());
                    }
                }}
                className="flex flex-col gap-6 lg:flex-row lg:items-start"
            >
                <Panel
                    title="Client"
                    className="min-w-0 max-lg:gap-0 lg:flex-1 max-lg:[&>div:first-child]:sr-only"
                    bodyClassName="flex flex-col gap-4 p-4 lg:gap-3.5 lg:p-5"
                >
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Field
                            id="full_name"
                            label="Name"
                            error={form.errors.full_name}
                        >
                            <input
                                id="full_name"
                                required
                                autoComplete="off"
                                value={form.data.full_name}
                                onChange={change('full_name')}
                                aria-invalid={!!form.errors.full_name}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id="phone"
                            label="Cell phone"
                            error={onFileNow ? undefined : form.errors.phone}
                        >
                            <input
                                id="phone"
                                type="tel"
                                required
                                autoComplete="off"
                                placeholder="0917 555 0142"
                                value={phone}
                                onChange={change('phone')}
                                aria-invalid={!!form.errors.phone}
                                className={inputClass}
                            />
                        </Field>
                    </div>

                    <div aria-live="polite" className="empty:contents">
                        {onFileNow && (
                            <div className="flex flex-col gap-3 rounded-md border border-amber-200 bg-amber-50 p-4 text-amber-800 lg:flex-row lg:items-center lg:justify-between lg:gap-5">
                                <div className="flex items-center gap-3">
                                    <UserRoundSearch
                                        aria-hidden={true}
                                        className="size-5 shrink-0"
                                    />
                                    <p>
                                        <strong>Already on file.</strong> This
                                        phone or email belongs to {match.name},{' '}
                                        {match.account}. {ownerText(match)}
                                        <span className="hidden lg:inline">
                                            {' '}
                                            Use the existing record so the
                                            client never has two leads.
                                        </span>
                                    </p>
                                </div>
                                <div className="hidden shrink-0 gap-2 lg:flex">
                                    {match.owner !== 'other' && (
                                        <StaffButton
                                            size="small"
                                            onClick={useRecord}
                                        >
                                            Use this record
                                        </StaffButton>
                                    )}
                                    <StaffButton
                                        size="small"
                                        variant="outline"
                                        onClick={() =>
                                            form.setData(
                                                'different_person',
                                                true,
                                            )
                                        }
                                    >
                                        Different person
                                    </StaffButton>
                                </div>
                            </div>
                        )}
                        {match !== null && different && (
                            <p className="text-[13px] text-quiet">
                                Saving as a different person from {match.name}.
                            </p>
                        )}
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <Field
                            id="email"
                            label="Email"
                            optional
                            error={form.errors.email}
                        >
                            <input
                                id="email"
                                type="email"
                                autoComplete="off"
                                value={email}
                                onChange={change('email')}
                                aria-invalid={!!form.errors.email}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id="company"
                            label="Company"
                            optional
                            error={form.errors.company}
                        >
                            <input
                                id="company"
                                autoComplete="off"
                                value={form.data.company}
                                onChange={change('company')}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <Field
                        id="source"
                        label="How they reached us"
                        error={form.errors.source}
                    >
                        <Select
                            id="source"
                            value={form.data.source}
                            onChange={change('source')}
                        >
                            {sources.map((source) => (
                                <option key={source.value} value={source.value}>
                                    {source.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field
                        id="notes"
                        label="Notes"
                        optional
                        error={form.errors.notes}
                    >
                        <textarea
                            id="notes"
                            rows={3}
                            maxLength={2000}
                            value={form.data.notes}
                            onChange={change('notes')}
                            className={inputClass}
                        />
                    </Field>
                </Panel>

                <section
                    aria-labelledby="then"
                    className="hidden rounded-md border-2 border-neutral-900 p-6 lg:block lg:w-[360px] lg:shrink-0"
                >
                    <h2 id="then" className="text-xl font-semibold">
                        Then
                    </h2>
                    <ul className="mt-4 flex flex-col gap-2.5">
                        {(next === 'visit'
                            ? [
                                  'Save the client, then pick the day and time of the visit.',
                                  ...steps.slice(1),
                              ]
                            : steps
                        ).map((step) => (
                            <li
                                key={step}
                                className="flex gap-2.5 leading-[1.45]"
                            >
                                <Check
                                    aria-hidden={true}
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                {step}
                            </li>
                        ))}
                    </ul>
                    <StaffButton
                        type="submit"
                        disabled={form.processing || onFileNow}
                        className="mt-4 w-full"
                    >
                        Save client
                    </StaffButton>
                    {onFileNow && (
                        <p className="mt-4 text-[13px] text-quiet">
                            Saving is off while the client may already be on
                            file.
                        </p>
                    )}
                </section>
            </form>

            <ActionBar>
                {onFileNow ? (
                    <div className="flex gap-2">
                        <StaffButton
                            size="bar"
                            variant="outline"
                            className="px-2"
                            onClick={() =>
                                form.setData('different_person', true)
                            }
                        >
                            Different person
                        </StaffButton>
                        {match.owner !== 'other' && (
                            <StaffButton
                                size="bar"
                                className="px-2"
                                onClick={useRecord}
                            >
                                Use record
                            </StaffButton>
                        )}
                    </div>
                ) : (
                    <StaffButton
                        type="submit"
                        form="record-client"
                        size="bar"
                        disabled={form.processing}
                    >
                        Save client
                    </StaffButton>
                )}
            </ActionBar>
        </>
    );
}

RecordClient.layout = {
    breadcrumbs: [
        { title: 'Leads', href: leads() },
        { title: 'Record a client', href: leads() },
    ],
};
