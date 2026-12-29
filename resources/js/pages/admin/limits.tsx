import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { TextField } from '@/components/admin/catalog/fields';
import { DataList, ListHead, Two } from '@/components/admin/data-list';
import { Details } from '@/components/staff/details';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { labelClass, PageHead, StaffButton } from '@/components/staff/ui';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { limits as limitsPage } from '@/routes/admin';
import { update } from '@/routes/admin/limits';
import { auditLog } from '@/routes/owner';

type Name = 'per_project' | 'largest_mb' | 'message_mb';
type Limits = Record<Name, number>;

type Props = {
    limits: Limits;
    /** The most each can be on this server. */
    most: Limits;
    /** Places with a limit of their own. */
    fixed: { mb: number; stock: number; project: number };
    changes: {
        id: number;
        limit: Name;
        from: number;
        to: number;
        by: string;
        when: string;
    }[];
};

const names: Record<Name, string> = {
    per_project: 'Number of files',
    largest_mb: 'Largest file',
    message_mb: 'One chat message',
};

const keys = Object.keys(names) as Name[];

const amount = (name: Name, value: number) =>
    name === 'per_project' ? String(value) : `${value} MB`;

const widths: [string, string?][] = [
    ['Where', 'w-[30%]'],
    ['Who adds them', 'w-[24%]'],
    ['File types', 'w-[18%]'],
    ['How many', 'w-[14%]'],
    ['Largest file'],
];

/** How many files people can upload, how large, and where that counts. */
export default function LimitsPage({ limits, most, fixed, changes }: Props) {
    const [isChanging, setIsChanging] = useState(false);
    const { per_project, largest_mb, message_mb } = limits;

    const about: Record<Name, string> = {
        per_project: 'For each project or chat message',
        largest_mb: 'For each file',
        message_mb: 'All its files together',
    };
    const places = (
        rows: [string, string | null, string, string, string][],
        mb: number,
    ) =>
        rows.map(([where, sub, who, types, many]) => ({
            key: where,
            name: where,
            cells: [
                <Two key="where" text={where} sub={sub} />,
                who,
                types,
                many,
                `${mb} MB`,
            ],
        }));

    return (
        <>
            <Head title="File limits" />
            <PageHead
                title="File limits"
                keepAction
                wideText
                action={
                    <StaffButton onClick={() => setIsChanging(true)}>
                        Change limits
                    </StaffButton>
                }
            >
                How many files people can upload, how large, and where each
                limit applies.
            </PageHead>

            <div className="flex flex-col gap-8">
                <div className="grid gap-4 sm:grid-cols-3">
                    {keys.map((name) => (
                        <div
                            key={name}
                            className="rounded-md border border-neutral-200 px-5 py-4"
                        >
                            <h2 className={labelClass}>{names[name]}</h2>
                            <p className="mt-1 font-display text-[34px] leading-tight font-semibold tracking-[-0.02em]">
                                {amount(name, limits[name])}
                            </p>
                            <p className="mt-1 text-sm">{about[name]}</p>
                            <p className="mt-1 text-[13px] text-quiet">
                                Can be 1 to {amount(name, most[name])}
                            </p>
                        </div>
                    ))}
                </div>

                <section className="flex flex-col gap-3">
                    <ListHead title="Follow these limits">
                        A change here applies to new files in these places.
                        Files already uploaded stay.
                    </ListHead>
                    <DataList
                        label="Follow these limits"
                        columns={widths}
                        empty=""
                        rows={places(
                            [
                                [
                                    'Project files',
                                    'Drawings and photos of an inquiry',
                                    'Clients, Marketing and Sales',
                                    'PDF, PNG, JPG',
                                    `${per_project} a project`,
                                ],
                                [
                                    'Chat messages',
                                    `Up to ${message_mb} MB in one message`,
                                    'Everyone in the chat',
                                    'PDF, PNG, JPG',
                                    `${per_project} a message`,
                                ],
                                [
                                    'Completion photos',
                                    `Up to ${message_mb} MB together`,
                                    'Project Coordinator',
                                    'PNG, JPG',
                                    `${per_project}`,
                                ],
                                [
                                    'Job orders',
                                    'The finished job order',
                                    'Operations Coordinator',
                                    'PDF, PNG, JPG',
                                    '1',
                                ],
                                [
                                    'Payments and refunds',
                                    'Invoices, receipts and proof',
                                    'Accounting',
                                    'PDF, PNG, JPG',
                                    '1 of each',
                                ],
                                [
                                    'Client’s answer',
                                    'Proof of a yes given outside the app',
                                    'Records Coordinator',
                                    'PDF, PNG, JPG',
                                    '1',
                                ],
                            ],
                            largest_mb,
                        )}
                    />
                </section>

                <section className="flex flex-col gap-3">
                    <ListHead title="Have their own limits">
                        These stay the same when you change the limits above.
                    </ListHead>
                    <DataList
                        label="Have their own limits"
                        columns={widths}
                        empty=""
                        rows={places(
                            [
                                [
                                    'Quotation letters',
                                    null,
                                    'Sales',
                                    'PDF',
                                    '1',
                                ],
                                [
                                    'Stone and furniture photos',
                                    null,
                                    'Supply Operations, Administrator',
                                    'JPG, PNG, WebP',
                                    `${fixed.stock} an item`,
                                ],
                                [
                                    'Finished project photos',
                                    null,
                                    'Administrator',
                                    'JPG, PNG, WebP',
                                    `${fixed.project} a project`,
                                ],
                                [
                                    'Other website pictures',
                                    'Brands, services and specifications',
                                    'Administrator',
                                    'JPG, PNG, WebP',
                                    '1 of each',
                                ],
                            ],
                            fixed.mb,
                        )}
                    />
                </section>

                <section className="flex flex-col gap-3">
                    <ListHead
                        title="Last changes"
                        aside={
                            <Link
                                href={auditLog({
                                    query: { history: 'account' },
                                })}
                                className="shrink-0 text-sm font-semibold underline underline-offset-4"
                            >
                                See the audit log
                            </Link>
                        }
                    >
                        Who changed a limit, and when.
                    </ListHead>
                    <DataList
                        label="Last changes"
                        columns={[
                            ['Limit', 'w-[30%]'],
                            ['From', 'w-[12%]'],
                            ['To', 'w-[12%]'],
                            ['Changed by', 'w-[24%]'],
                            ['When'],
                        ]}
                        empty="Nobody has changed a limit yet."
                        rows={changes.map((change) => ({
                            key: change.id,
                            name: names[change.limit],
                            cells: [
                                names[change.limit],
                                amount(change.limit, change.from),
                                amount(change.limit, change.to),
                                change.by,
                                change.when,
                            ],
                        }))}
                    />
                </section>
            </div>

            {isChanging && (
                <ChangeLimits
                    limits={limits}
                    most={most}
                    fixed={fixed.mb}
                    onClose={() => setIsChanging(false)}
                />
            )}
        </>
    );
}

/** The new numbers, then what they change before they are saved. */
function ChangeLimits({
    limits,
    most,
    fixed,
    onClose,
}: {
    limits: Limits;
    most: Limits;
    fixed: number;
    onClose: () => void;
}) {
    const [asks, setAsks] = useState(false);
    const form = useForm({
        per_project: String(limits.per_project),
        largest_mb: String(limits.largest_mb),
        message_mb: String(limits.message_mb),
    });
    const changed = keys.filter(
        (name) => Number(form.data[name]) !== limits[name],
    );
    const says: Record<Name, string> = {
        per_project: `People can add up to ${form.data.per_project} files to a project or chat message.`,
        largest_mb: `New files can be up to ${form.data.largest_mb} MB, from now on.`,
        message_mb: `One chat message can hold up to ${form.data.message_mb} MB of files.`,
    };
    const fields: [Name, string, string][] = [
        [
            'per_project',
            'Number of files',
            `For each project or chat message. 1 to ${most.per_project}.`,
        ],
        [
            'largest_mb',
            'Largest file (MB)',
            `For each file. 1 to ${most.largest_mb}. Larger files take longer to send on a phone.`,
        ],
        [
            'message_mb',
            'Most in one chat message (MB)',
            `All its files together. 1 to ${most.message_mb}, and never less than the largest file.`,
        ],
    ];

    if (asks) {
        return (
            <FormDialog
                onOpenChange={(open) => !open && onClose()}
                title="Save the new limits?"
                confirm="Save limits"
                back="Cancel"
                onBack={() => setAsks(false)}
                processing={form.processing}
                onSubmit={() =>
                    form.submit(update(), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                        // What is wrong shows beside its field.
                        onError: () => setAsks(false),
                    })
                }
            >
                <Details
                    lined
                    rows={keys.map((name) => [
                        names[name],
                        changed.includes(name)
                            ? `${amount(name, limits[name])} to ${amount(name, Number(form.data[name]))}`
                            : `${amount(name, limits[name])}, no change`,
                    ])}
                />
                <WhatHappens
                    items={[
                        ...changed.map((name) => says[name]),
                        'Files already uploaded stay as they are.',
                        `Quotation letters and website photos keep their own ${fixed} MB limit.`,
                        'The audit log records the change under your name.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            onOpenChange={(open) => !open && onClose()}
            title="Change file limits"
            description="Files already uploaded stay as they are."
            confirm="Save limits"
            back="Cancel"
            processing={false}
            disabled={changed.length === 0}
            onSubmit={() => {
                const wrong = keys.filter((name) => {
                    const value = Number(form.data[name]);

                    return (
                        !Number.isInteger(value) ||
                        value < 1 ||
                        value > most[name]
                    );
                });
                form.clearErrors();
                wrong.forEach((name) =>
                    form.setError(
                        name,
                        `Enter a whole number from 1 to ${most[name]}.`,
                    ),
                );
                setAsks(wrong.length === 0);
            }}
        >
            {fields.map(([name, label, hint]) => (
                <TextField
                    key={name}
                    id={`limit-${name}`}
                    label={label}
                    hint={hint}
                    type="number"
                    required
                    value={form.data[name]}
                    onChange={(value) => form.setData(name, value)}
                    error={form.errors[name]}
                />
            ))}
        </FormDialog>
    );
}

LimitsPage.layout = {
    breadcrumbs: [{ title: 'File limits', href: limitsPage() }],
};
