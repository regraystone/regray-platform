import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useEffect } from 'react';
import {
    emptyAddress,
    InquiryFields,
    projectsToSend,
} from '@/components/staff/inquiry-fields';
import type {
    InquiryOptions,
    InquiryValues,
} from '@/components/staff/inquiry-fields';
import type { Project } from '@/components/staff/project-fields';
import type { City, SiteAddress } from '@/components/staff/site-address-fields';
import {
    ActionBar,
    PageHead,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { edit, update } from '@/routes/staff/inquiries';

type Props = InquiryOptions & {
    back: string;
    inquiry: {
        reference: string;
        title: string;
        client: string;
        property_type: string;
        delivery_method: string;
        target_date: string;
        address: SiteAddress | null;
        city: City | null;
        projects: Omit<Project, 'key' | 'files'>[];
        /** What the details were on opening, so a save over someone else's is refused. */
        version: string;
    };
};

export default function EditInquiry({ inquiry, back, ...options }: Props) {
    const { reference } = inquiry;
    // The version stays the one opened: a reload after a refused save must not make the old edits saveable.
    const form = useForm<InquiryValues & { version: string }>({
        version: inquiry.version,
        property_type: inquiry.property_type,
        delivery_method: inquiry.delivery_method,
        target_date: inquiry.target_date,
        address: inquiry.address ?? emptyAddress,
        projects: inquiry.projects.map((project) => ({
            ...project,
            key: String(project.id),
            files: [],
        })),
    });

    form.transform((values) => ({
        ...values,
        projects: projectsToSend(values.projects),
    }));

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: back.replace(/\/[^/]+$/, '') },
                { title: reference, href: back },
                { title: 'Edit', href: edit(reference) },
            ],
        });
    }, [reference, back]);

    return (
        <>
            <Head title={`Edit ${reference}`} />
            <Link
                href={back}
                className="-mb-2 flex min-h-9 items-center gap-1.5 text-xs font-bold tracking-[0.08em] uppercase lg:hidden"
            >
                <ChevronLeft aria-hidden={true} className="size-4" />
                {reference}
            </Link>
            <PageHead
                title={`Edit ${reference}`}
                plain
                action={
                    <Link
                        href={back}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <ChevronLeft aria-hidden={true} className="size-4" />
                        Back to the inquiry
                    </Link>
                }
            >
                {inquiry.title}, for {inquiry.client}. You can change it until
                the client approves the quotation.
            </PageHead>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(update(reference), {
                        preserveScroll: 'errors',
                    });
                }}
                className="flex max-w-[960px] flex-col gap-6"
            >
                <InquiryFields
                    values={form.data}
                    onChange={(change) =>
                        form.setData((current) => ({
                            ...current,
                            ...change(current),
                        }))
                    }
                    errors={form.errors as Record<string, string | undefined>}
                    onClearErrors={(names) =>
                        form.clearErrors(
                            ...((names ?? []) as (keyof typeof form.errors)[]),
                        )
                    }
                    options={options}
                    city={inquiry.city}
                />
                <div className="hidden items-center gap-3 lg:flex">
                    <StaffButton type="submit" disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Save changes'}
                    </StaffButton>
                    <p className="text-[13px] text-quiet">
                        The history keeps what it was before.
                    </p>
                </div>
                <ActionBar>
                    <StaffButton
                        type="submit"
                        size="bar"
                        disabled={form.processing}
                    >
                        {form.processing ? 'Saving…' : 'Save changes'}
                    </StaffButton>
                </ActionBar>
            </form>
        </>
    );
}
