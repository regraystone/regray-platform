import { useForm } from '@inertiajs/react';
import { Select } from '@/components/staff/select';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import { qualify } from '@/routes/marketing/inquiries';
import type { StaffOption } from '@/types/marketing';

/** Qualifies an inquiry by giving it a team. */
export function QualifyForm({
    reference,
    hasAccount,
    salesPeople,
    draftsmen,
    onBack,
}: {
    reference: string;
    hasAccount: boolean;
    salesPeople: StaffOption[];
    draftsmen: StaffOption[];
    onBack?: () => void;
}) {
    const form = useForm({ sales_id: '', draftsman_id: '', note: '' });

    const picker = (
        id: 'sales_id' | 'draftsman_id',
        label: string,
        people: StaffOption[],
    ) => (
        <Field id={id} label={label} error={form.errors[id]}>
            <Select
                id={id}
                required
                value={form.data[id]}
                onChange={(event) => form.setData(id, event.target.value)}
                aria-invalid={!!form.errors[id]}
            >
                <option value="" disabled>
                    Pick one
                </option>
                {people.map((person) => (
                    <option key={person.id} value={person.id}>
                        {person.name}, {person.open} open{' '}
                        {person.open === 1 ? 'inquiry' : 'inquiries'}
                    </option>
                ))}
            </Select>
        </Field>
    );

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(qualify(reference), { preserveScroll: true });
            }}
            className="flex flex-col gap-4"
        >
            <p className="text-sm">
                Pick one sales person and one draftsman.{' '}
                {hasAccount
                    ? 'This opens the group chat and moves the inquiry to Negotiation.'
                    : 'This moves the inquiry to Negotiation. The client has no account, so there is no group chat and Sales keeps notes instead.'}
            </p>
            <div className="grid gap-4 sm:grid-cols-2">
                {picker('sales_id', 'Sales person', salesPeople)}
                {picker('draftsman_id', 'Draftsman', draftsmen)}
            </div>
            <Field
                id="note"
                label="Note for the team"
                error={form.errors.note}
                optional
            >
                <textarea
                    id="note"
                    rows={3}
                    maxLength={2000}
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                    className={inputClass}
                />
            </Field>
            <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                {onBack && (
                    <StaffButton variant="outline" onClick={onBack}>
                        Back
                    </StaffButton>
                )}
                <StaffButton type="submit" disabled={form.processing}>
                    {hasAccount ? 'Qualify and create chat' : 'Qualify'}
                </StaffButton>
            </div>
        </form>
    );
}
