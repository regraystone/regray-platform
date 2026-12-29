import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Fact, firstName, SideCard } from '@/components/admin/ui';
import { SearchBox } from '@/components/staff/search-box';
import { Select } from '@/components/staff/select';
import {
    Badge,
    Field,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
} from '@/components/staff/ui';
import { people as peoplePage } from '@/routes/admin';
import {
    dismiss,
    inquiries as findInquiries,
    leads as findLeads,
    link,
    move,
    replace,
} from '@/routes/admin/people';

type Person = { value: number; label: string; open: number };

type Match = {
    record: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        added: string;
        holds: string;
    };
    account: {
        id: number;
        name: string;
        email: string;
        verified: boolean;
        phone: string | null;
        added: string | null;
    };
    by: string[];
};

type LeadOption = { id: number; label: string; note: string; owner_id: number };

type InquiryOption = {
    id: string;
    label: string;
    note: string;
    sales: { id: number; name: string } | null;
    draftsman: { id: number; name: string } | null;
};

type Props = {
    links: Match[];
    marketing: Person[];
    sales: Person[];
    draftsmen: Person[];
};

const json = <T,>(url: string, signal: AbortSignal): Promise<T[]> =>
    fetch(url, { signal, headers: { Accept: 'application/json' } }).then(
        (response) => (response.ok ? response.json() : []),
    );

const searchLeads = (q: string, signal: AbortSignal) =>
    json<LeadOption>(findLeads({ query: { q } }).url, signal);

const searchInquiries = (q: string, signal: AbortSignal) =>
    json<InquiryOption>(findInquiries({ query: { q } }).url, signal);

/** Link a client to their new account, or change who looks after a client. */
export default function People({ links, marketing, sales, draftsmen }: Props) {
    return (
        <>
            <Head title="Leads and staff" />
            <PageHead title="Leads and staff">
                Link a client to their new account, or change who looks after a
                client.
            </PageHead>

            <div className="flex flex-col gap-6 pb-10">
                {links.map((match) => (
                    <LinkCard
                        key={`${match.record.id}-${match.account.id}`}
                        match={match}
                    />
                ))}
                {links.length === 0 && (
                    <p className="rounded-md border border-neutral-200 px-5 py-4 text-sm text-quiet">
                        No new account matches a client already on file.
                    </p>
                )}

                <div className="grid gap-6 lg:grid-cols-2 lg:items-start">
                    <MoveLead marketing={marketing} />
                    <ReplaceStaff sales={sales} draftsmen={draftsmen} />
                </div>
            </div>
        </>
    );
}

function LinkCard({ match }: { match: Match }) {
    const { record, account } = match;
    const same = (a: string | null, b: string | null) =>
        a !== null && b !== null && a === b;

    return (
        <Panel
            boxed
            title={`${account.name} made an account ${account.added ?? ''}`.trim()}
            aside={<Badge label="New" tone="amber" />}
        >
            <div className="grid gap-6 p-5 md:grid-cols-2">
                <div>
                    <p className="mb-2 font-semibold">Client record</p>
                    <dl>
                        <Fact label="Name">{record.name}</Fact>
                        <Fact label="Cell phone">{record.phone ?? '—'}</Fact>
                        <Fact label="Email">{record.email ?? '—'}</Fact>
                        <Fact label="Added">{record.added}</Fact>
                        <Fact label="What it holds">{record.holds}</Fact>
                    </dl>
                </div>
                <div>
                    <p className="mb-2 font-semibold">New account</p>
                    <dl>
                        <Fact label="Name">{account.name}</Fact>
                        <Fact label="Cell phone">
                            {same(record.phone, account.phone) ? (
                                <Badge label="Same" tone="green" />
                            ) : (
                                (account.phone ?? '—')
                            )}
                        </Fact>
                        <Fact label="Email">
                            {match.by.includes('email') ? (
                                <Badge label="Same, verified" tone="green" />
                            ) : (
                                <>
                                    {account.email}
                                    {!account.verified && ' (not verified)'}
                                </>
                            )}
                        </Fact>
                    </dl>
                </div>
            </div>
            <div className="flex flex-col gap-2 border-t border-neutral-200 p-5 sm:flex-row">
                <StaffButton
                    onClick={() =>
                        router.post(
                            link([record.id, account.id]).url,
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Link to this account
                </StaffButton>
                <StaffButton
                    variant="outline"
                    onClick={() =>
                        router.post(
                            dismiss([record.id, account.id]).url,
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Not the same person
                </StaffButton>
            </div>
        </Panel>
    );
}

function MoveLead({ marketing }: { marketing: Person[] }) {
    const [lead, setLead] = useState<LeadOption | null>(null);
    const form = useForm({ owner_id: '', reason: '' });

    return (
        <SideCard title="Move a claimed lead">
            <form
                onSubmit={(event) => {
                    event.preventDefault();

                    if (lead) {
                        form.submit(move(lead.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                setLead(null);
                            },
                        });
                    }
                }}
                className="flex flex-col gap-4"
            >
                <Field id="move-lead" label="Lead" hint={lead?.note}>
                    <SearchBox<LeadOption>
                        id="move-lead"
                        placeholder="Search a client"
                        search={searchLeads}
                        optionKey={(option) => option.id}
                        optionLabel={(option) => option.label}
                        optionNote={(option) => option.note}
                        onPick={setLead}
                        initial={lead?.label}
                    />
                </Field>
                <Field
                    id="move-owner"
                    label="New lead owner"
                    error={form.errors.owner_id}
                >
                    <Select
                        id="move-owner"
                        required
                        value={form.data.owner_id}
                        onChange={(event) =>
                            form.setData('owner_id', event.target.value)
                        }
                        aria-invalid={!!form.errors.owner_id}
                    >
                        <option value="">Choose from Marketing</option>
                        {marketing
                            .filter((person) => person.value !== lead?.owner_id)
                            .map((person) => (
                                <option key={person.value} value={person.value}>
                                    {person.label}
                                </option>
                            ))}
                    </Select>
                </Field>
                <Field
                    id="move-reason"
                    label="Reason"
                    hint="Its inquiries, bookings and chats move with it."
                    error={form.errors.reason}
                >
                    <textarea
                        id="move-reason"
                        required
                        maxLength={500}
                        rows={3}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        aria-invalid={!!form.errors.reason}
                        className={inputClass}
                    />
                </Field>
                <StaffButton type="submit" disabled={!lead || form.processing}>
                    Move lead
                </StaffButton>
            </form>
        </SideCard>
    );
}

function ReplaceStaff({
    sales,
    draftsmen,
}: {
    sales: Person[];
    draftsmen: Person[];
}) {
    const [inquiry, setInquiry] = useState<InquiryOption | null>(null);
    const form = useForm({ role: 'sales', user_id: '', reason: '' });
    const people = form.data.role === 'sales' ? sales : draftsmen;
    const current =
        form.data.role === 'sales' ? inquiry?.sales : inquiry?.draftsman;
    const word = form.data.role === 'sales' ? 'sales person' : 'draftsman';

    return (
        <SideCard title="Replace sales or draftsman">
            <form
                onSubmit={(event) => {
                    event.preventDefault();

                    if (inquiry) {
                        form.submit(replace(inquiry.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                setInquiry(null);
                            },
                        });
                    }
                }}
                className="flex flex-col gap-4"
            >
                <Field
                    id="replace-inquiry"
                    label="Inquiry"
                    hint={inquiry?.note}
                >
                    <SearchBox<InquiryOption>
                        id="replace-inquiry"
                        placeholder="Search a reference or client"
                        search={searchInquiries}
                        optionKey={(option) => option.id}
                        optionLabel={(option) => option.label}
                        optionNote={(option) => option.note}
                        onPick={setInquiry}
                        initial={inquiry?.label}
                    />
                </Field>
                <Field
                    id="replace-role"
                    label="Replace"
                    error={form.errors.role}
                >
                    <Select
                        id="replace-role"
                        value={form.data.role}
                        onChange={(event) =>
                            form.setData({
                                ...form.data,
                                role: event.target.value,
                                user_id: '',
                            })
                        }
                    >
                        <option value="sales">
                            Sales person
                            {inquiry?.sales ? `, ${inquiry.sales.name}` : ''}
                        </option>
                        <option value="draftsman">
                            Draftsman
                            {inquiry?.draftsman
                                ? `, ${inquiry.draftsman.name}`
                                : ''}
                        </option>
                    </Select>
                </Field>
                <Field
                    id="replace-with"
                    label="With"
                    error={form.errors.user_id}
                >
                    <Select
                        id="replace-with"
                        required
                        value={form.data.user_id}
                        onChange={(event) =>
                            form.setData('user_id', event.target.value)
                        }
                        aria-invalid={!!form.errors.user_id}
                    >
                        <option value="">Choose a {word}</option>
                        {people
                            .filter((person) => person.value !== current?.id)
                            .map((person) => (
                                <option key={person.value} value={person.value}>
                                    {person.label}, {person.open} open
                                </option>
                            ))}
                    </Select>
                </Field>
                <Field
                    id="replace-reason"
                    label="Reason"
                    hint="The new person joins the group chat, and the one replaced leaves it."
                    error={form.errors.reason}
                >
                    <textarea
                        id="replace-reason"
                        required
                        maxLength={500}
                        rows={3}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        aria-invalid={!!form.errors.reason}
                        className={inputClass}
                    />
                </Field>
                <StaffButton
                    type="submit"
                    disabled={!inquiry || form.processing}
                >
                    Replace {current ? firstName(current.name) : word}
                </StaffButton>
            </form>
        </SideCard>
    );
}

People.layout = {
    breadcrumbs: [{ title: 'Leads and staff', href: peoplePage() }],
};
