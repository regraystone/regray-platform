import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronLeft, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { Select } from '@/components/staff/select';
import { SiteVisitTimeFields } from '@/components/staff/site-visit-time-fields';
import {
    ActionBar,
    EmptyRow,
    Field,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { visits } from '@/routes/sales';
import { create, store } from '@/routes/sales/site-visits';
import { edit } from '@/routes/staff/inquiries';
import type { Option } from '@/types/marketing';

type Choice = {
    reference: string;
    title: string;
    client: string;
    has_account: boolean;
    address: string | null;
    landmark: string | null;
    pin: { lat: number; lng: number } | null;
    blocked: string | null;
};

type Props = {
    inquiries: Choice[];
    picked: string | null;
    times: Option[];
    durations: Option[];
};

export default function BookSiteVisit({
    inquiries,
    picked,
    times,
    durations,
}: Props) {
    const [reference, setReference] = useState(
        inquiries.some((row) => row.reference === picked) && picked
            ? picked
            : '',
    );
    const inquiry = inquiries.find((row) => row.reference === reference);
    const form = useForm({ date: '', time: '', minutes: '120' });
    const canBook = inquiry !== undefined && inquiry.blocked === null;

    return (
        <>
            <Head title="Book a site visit" />
            <Link
                href={visits()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Calendar
            </Link>
            <PageHead
                title="Book a site visit"
                plain
                action={
                    <Link
                        href={visits()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to calendar
                    </Link>
                }
            >
                You and the draftsman go to the site to measure it. The visit
                goes ahead once the client confirms it.
            </PageHead>

            {inquiries.length === 0 ? (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        None of your inquiries needs a site visit now.
                    </EmptyRow>
                </div>
            ) : (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (inquiry) {
                            form.submit(store(inquiry.reference), {
                                preserveScroll: 'errors',
                            });
                        }
                    }}
                    className="flex flex-col gap-6 lg:flex-row lg:items-start"
                >
                    <Panel
                        title="The visit"
                        className="min-w-0 lg:flex-1"
                        bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
                    >
                        <Field id="inquiry" label="Inquiry">
                            <Select
                                id="inquiry"
                                required
                                value={reference}
                                onChange={(event) =>
                                    setReference(event.target.value)
                                }
                            >
                                <option value="" disabled>
                                    Pick the inquiry
                                </option>
                                {inquiries.map((row) => (
                                    <option
                                        key={row.reference}
                                        value={row.reference}
                                    >
                                        {row.reference}, {row.client},{' '}
                                        {row.title}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <SiteVisitTimeFields
                            values={form.data}
                            times={times}
                            durations={durations}
                            errors={form.errors}
                            onChange={(changes) => {
                                form.clearErrors();
                                form.setData((current) => ({
                                    ...current,
                                    ...changes,
                                }));
                            }}
                        />
                        <StaffButton
                            type="submit"
                            disabled={!canBook || form.processing}
                            className="self-start max-lg:hidden"
                        >
                            Book the visit
                        </StaffButton>
                    </Panel>

                    {inquiry && (
                        <Panel
                            title="Where"
                            className="lg:w-[360px] lg:shrink-0"
                            bodyClassName="flex flex-col gap-4 p-4 lg:p-5"
                        >
                            {inquiry.blocked && (
                                <p
                                    role="alert"
                                    className="rounded-md border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-amber-800"
                                >
                                    {inquiry.blocked}
                                </p>
                            )}
                            <Details
                                rows={[
                                    ['Client', inquiry.client],
                                    ['Address', inquiry.address],
                                    ['Landmark', inquiry.landmark],
                                ]}
                            />
                            {inquiry.address === null && (
                                <Link
                                    href={edit(inquiry.reference)}
                                    className={staffButton({
                                        variant: 'outline',
                                        size: 'tap',
                                    })}
                                >
                                    Add the address
                                </Link>
                            )}
                            {inquiry.pin && (
                                <a
                                    href={`https://www.google.com/maps/search/?api=1&query=${inquiry.pin.lat},${inquiry.pin.lng}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={staffButton({
                                        variant: 'outline',
                                        size: 'tap',
                                    })}
                                >
                                    <ExternalLink
                                        aria-hidden={true}
                                        className="size-4"
                                    />
                                    Open the map
                                </a>
                            )}
                            <p className="text-[13px] text-quiet">
                                {inquiry.has_account
                                    ? 'The client gets a notification and confirms it in their account.'
                                    : 'This client has no account. Tell them by phone, and the Records Coordinator records their answer.'}
                            </p>
                        </Panel>
                    )}

                    <ActionBar>
                        <StaffButton
                            type="submit"
                            size="bar"
                            disabled={!canBook || form.processing}
                        >
                            Book the visit
                        </StaffButton>
                    </ActionBar>
                </form>
            )}
        </>
    );
}

BookSiteVisit.layout = {
    breadcrumbs: [
        { title: 'Calendar', href: visits() },
        { title: 'Book a site visit', href: create() },
    ],
};
