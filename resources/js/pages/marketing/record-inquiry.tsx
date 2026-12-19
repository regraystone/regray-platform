import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { ClientChoice } from '@/components/staff/client-choice';
import { Details } from '@/components/staff/details';
import {
    emptyAddress,
    InquiryFields,
    projectsToSend,
} from '@/components/staff/inquiry-fields';
import type {
    InquiryOptions,
    InquiryValues,
} from '@/components/staff/inquiry-fields';
import { emptyProject } from '@/components/staff/project-fields';
import { Select } from '@/components/staff/select';
import {
    ActionBar,
    Field,
    PageHead,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { inquiries } from '@/routes/marketing';
import { create, store } from '@/routes/marketing/inquiries';
import type { Option } from '@/types/marketing';

type Props = InquiryOptions & {
    client: {
        id: number;
        name: string;
        company: string | null;
        phone: string | null;
        email: string | null;
        has_account: boolean;
        source: string | null;
    } | null;
    clients: { id: number; name: string }[];
    sources: Option[];
};

export default function RecordInquiry(props: Props) {
    const { client } = props;

    return (
        <>
            <Head title="Record an inquiry" />
            <Link
                href={inquiries()}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" /> Inquiries
            </Link>
            <PageHead
                title="Record an inquiry"
                plain
                action={
                    <Link
                        href={inquiries()}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to inquiries
                    </Link>
                }
            >
                {client
                    ? `For ${client.name}. One to five projects at the same site.`
                    : 'For a client who walked in, called, or wrote to you.'}
            </PageHead>

            {client ? (
                <InquiryForm key={client.id} {...props} client={client} />
            ) : (
                <ClientChoice
                    clients={props.clients}
                    next="inquiry"
                    onPick={(picked) =>
                        router.visit(create({ query: { client: picked.id } }))
                    }
                />
            )}
        </>
    );
}

function InquiryForm({
    client,
    sources,
    ...options
}: Props & { client: NonNullable<Props['client']> }) {
    const form = useForm<InquiryValues & { client_id: number; source: string }>(
        {
            client_id: client.id,
            source: client.source ?? '',
            property_type: '',
            delivery_method: 'delivery',
            target_date: '',
            address: emptyAddress,
            projects: [emptyProject()],
        },
    );
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;

    form.transform((values) => ({
        ...values,
        projects: projectsToSend(values.projects),
    }));

    return (
        <form
            id="record-inquiry"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(store(), { preserveScroll: 'errors' });
            }}
            className="flex flex-col gap-6 lg:flex-row lg:items-start"
        >
            <div className="flex min-w-0 flex-col gap-6 lg:flex-1">
                <InquiryFields
                    values={data}
                    onChange={(update) =>
                        setData((current) => ({
                            ...current,
                            ...update(current),
                        }))
                    }
                    errors={errors}
                    onClearErrors={(names) =>
                        form.clearErrors(
                            ...((names ?? []) as (keyof typeof form.errors)[]),
                        )
                    }
                    options={options}
                >
                    <Field
                        id="source"
                        label="How it came in"
                        error={errors.source}
                    >
                        <Select
                            id="source"
                            required
                            value={data.source}
                            onChange={(event) =>
                                setData('source', event.target.value)
                            }
                            aria-invalid={!!errors.source}
                        >
                            <option value="" disabled>
                                Pick one
                            </option>
                            {sources.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                </InquiryFields>
            </div>

            <div className="flex flex-col gap-6 max-lg:order-first lg:sticky lg:top-24 lg:w-[360px] lg:shrink-0">
                <section
                    aria-labelledby="for-client"
                    className="rounded-md border border-neutral-200 p-4 lg:border-2 lg:border-neutral-900 lg:p-6"
                >
                    <h2
                        id="for-client"
                        className="mb-4 text-lg font-semibold lg:text-xl"
                    >
                        {client.name}
                    </h2>
                    <Details
                        rows={[
                            ['Cell phone', client.phone ?? 'None'],
                            ['Email', client.email ?? 'None'],
                            ['Company', client.company],
                            ['Account', client.has_account ? 'Yes' : 'None'],
                        ]}
                    />
                    <p className="mt-4 hidden text-[13px] text-quiet lg:block">
                        The inquiry takes the name of its first project. You can
                        qualify it once it is saved.
                    </p>
                    <StaffButton
                        type="submit"
                        disabled={form.processing}
                        className="mt-4 hidden w-full lg:inline-flex"
                    >
                        {form.processing ? 'Saving…' : 'Save inquiry'}
                    </StaffButton>
                </section>
            </div>

            <ActionBar>
                <StaffButton
                    type="submit"
                    size="bar"
                    disabled={form.processing}
                >
                    {form.processing ? 'Saving…' : 'Save inquiry'}
                </StaffButton>
            </ActionBar>
        </form>
    );
}

RecordInquiry.layout = {
    breadcrumbs: [
        { title: 'Inquiries', href: inquiries() },
        { title: 'Record an inquiry', href: create() },
    ],
};
