import { useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useState } from 'react';
import { Select } from '@/components/staff/select';
import { FormDialog, WhatHappens } from '@/components/staff/supply-window';
import { Field, inputClass } from '@/components/staff/ui';
import { team as changeTeam } from '@/routes/admin/inquiries';
import { move } from '@/routes/admin/leads';
import type { StaffOption } from '@/types/marketing';
import type { OwnerInquiryRow } from '@/types/owner';

type Person = { id: number; name: string };

/** The width of a window that asks before a change. */
export const askClass = 'sm:max-w-[432px]';

const first = (name: string) => name.split(' ')[0];

/** Two or more things in a sentence: "A, B and C". */
export const list = (items: string[]) =>
    items.length < 2
        ? items.join('')
        : `${items.slice(0, -1).join(', ')} and ${items[items.length - 1]}`;

function Reason({
    value,
    hint,
    error,
    onChange,
}: {
    value: string;
    hint: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field id="reason" label="Reason (required)" hint={hint} error={error}>
            <textarea
                id="reason"
                required
                rows={2}
                maxLength={500}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={!!error}
                className={inputClass}
            />
        </Field>
    );
}

/** Gives a lead another owner. Its inquiries and chats go with it. */
export function MoveOwner({
    leadId,
    client,
    owner,
    references,
    owners,
    word,
    since,
    onClose,
}: {
    leadId: number;
    client: string;
    owner: Person;
    references: string[];
    owners: Person[];
    /** What the page calls it. */
    word: 'lead' | 'client';
    /** The day the owner claimed the lead. */
    since?: string | null;
    onClose: () => void;
}) {
    const form = useForm({ owner_id: '', reason: '' });
    const [asks, setAsks] = useState(false);
    const next = owners.find((one) => String(one.id) === form.data.owner_id);

    if (asks && next) {
        return (
            <FormDialog
                className={askClass}
                title={`Move ${client} to ${next.name}?`}
                confirm={`Move ${word}`}
                back="Cancel"
                processing={form.processing}
                onOpenChange={onClose}
                onBack={() => setAsks(false)}
                onSubmit={() =>
                    form.submit(move(leadId), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                        onError: () => setAsks(false),
                    })
                }
            >
                <WhatHappens
                    items={[
                        references.length > 0
                            ? `${list(references)} and the chats move too.`
                            : 'The chats move too.',
                        ...(word === 'lead'
                            ? [
                                  `${first(owner.name)} leaves the chats and ${first(next.name)} joins them.`,
                              ]
                            : []),
                        'Both are notified.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            title={`Move ${client} to another owner`}
            description={
                since
                    ? `${owner.name} has owned this lead since ${since}`
                    : `${owner.name} is the lead owner now`
            }
            confirm={`Move ${word}`}
            back="Cancel"
            processing={form.processing}
            onOpenChange={onClose}
            onSubmit={() => setAsks(true)}
        >
            <Field
                id="new-owner"
                label="New lead owner (required)"
                error={form.errors.owner_id}
            >
                <Select
                    id="new-owner"
                    required
                    value={form.data.owner_id}
                    onChange={(event) =>
                        form.setData('owner_id', event.target.value)
                    }
                    aria-invalid={!!form.errors.owner_id}
                >
                    <option value="" disabled>
                        Pick one
                    </option>
                    {owners
                        .filter((one) => one.id !== owner.id)
                        .map((one) => (
                            <option key={one.id} value={one.id}>
                                {one.name}
                            </option>
                        ))}
                </Select>
            </Field>
            <Reason
                value={form.data.reason}
                hint="Kept in the audit log. The client never sees it."
                error={form.errors.reason}
                onChange={(reason) => form.setData('reason', reason)}
            />
        </FormDialog>
    );
}

/** Gives an inquiry another sales person, another draftsman, or both. */
export function ChangeTeam({
    row,
    team,
    people,
    onClose,
}: {
    row: OwnerInquiryRow;
    team: NonNullable<OwnerInquiryRow['team']>;
    people: { sales: StaffOption[]; draftsmen: StaffOption[] };
    onClose: () => void;
}) {
    const form = useForm({
        sales_id: String(team.sales.id),
        draftsman_id: String(team.draftsman.id),
        reason: '',
    });
    const [asks, setAsks] = useState(false);
    const parts = [
        {
            id: 'sales_id' as const,
            label: 'Sales person',
            now: team.sales,
            people: people.sales,
        },
        {
            id: 'draftsman_id' as const,
            label: 'Draftsman',
            now: team.draftsman,
            people: people.draftsmen,
        },
    ];
    const changes = parts.flatMap((part) => {
        const next = part.people.find(
            (one) => String(one.id) === form.data[part.id],
        );

        return next && next.id !== part.now.id ? [{ ...part, next }] : [];
    });

    if (asks && changes.length > 0) {
        return (
            <FormDialog
                className={askClass}
                title={`Change the ${changes.map((one) => one.label.toLowerCase()).join(' and the ')} of ${row.reference}?`}
                confirm="Change team"
                back="Cancel"
                processing={form.processing}
                onOpenChange={onClose}
                onBack={() => setAsks(false)}
                onSubmit={() => {
                    // Only who changes is sent.
                    form.transform((data) => ({
                        reason: data.reason,
                        ...Object.fromEntries(
                            changes.map((one) => [one.id, one.next.id]),
                        ),
                    }));
                    form.submit(changeTeam(row.reference), {
                        preserveScroll: true,
                        onSuccess: unlessBlocked(onClose),
                        onError: () => setAsks(false),
                    });
                }}
            >
                <WhatHappens
                    items={[
                        ...(row.chat_id === null
                            ? changes.map(
                                  (one) =>
                                      `${first(one.next.name)} takes over from ${first(one.now.name)}.`,
                              )
                            : [
                                  ...changes.map(
                                      (one) =>
                                          `${first(one.next.name)} joins the group chat and ${first(one.now.name)} leaves it.`,
                                  ),
                                  `The client sees the new ${changes.length > 1 ? 'names' : 'name'} in the chat.`,
                              ]),
                        'Files, notes and history stay.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            title={`Change the team of ${row.reference}`}
            description={`${row.client}, ${row.title}`}
            confirm="Change team"
            back="Cancel"
            processing={form.processing}
            disabled={changes.length === 0}
            onOpenChange={onClose}
            onSubmit={() => setAsks(true)}
        >
            {parts.map((part) => (
                <Field
                    key={part.id}
                    id={part.id}
                    label={part.label}
                    error={form.errors[part.id]}
                >
                    <Select
                        id={part.id}
                        value={form.data[part.id]}
                        onChange={(event) =>
                            form.setData(part.id, event.target.value)
                        }
                        aria-invalid={!!form.errors[part.id]}
                    >
                        {/* Someone who left Regray is not in the list. */}
                        {!part.people.some((one) => one.id === part.now.id) && (
                            <option value={part.now.id}>
                                {part.now.name} (now)
                            </option>
                        )}
                        {part.people.map((one) => (
                            <option key={one.id} value={one.id}>
                                {one.name}
                                {one.id === part.now.id && ' (now)'}
                            </option>
                        ))}
                    </Select>
                </Field>
            ))}
            <Reason
                value={form.data.reason}
                hint="Kept in the audit log."
                error={form.errors.reason}
                onChange={(reason) => form.setData('reason', reason)}
            />
        </FormDialog>
    );
}
