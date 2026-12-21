import { useForm } from '@inertiajs/react';
import { FieldError, inputClass, StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';

export type LeadNote = {
    key: string;
    body: string;
    by: string | null;
    when: string;
    /** Written for Sales and the draftsman when the inquiry was qualified. */
    team: boolean;
};

/** Follow-up notes. Only staff see them. */
export function LeadNotes({
    action,
    notes,
    canAdd,
}: {
    /** Where a new note goes. Only needed when one can be added. */
    action?: { url: string; method: 'post' };
    notes: LeadNote[];
    canAdd: boolean;
}) {
    const form = useForm({ body: '' });

    return (
        <div className="flex flex-col gap-4">
            {canAdd && action && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(action, {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }}
                    className="flex flex-col gap-2"
                >
                    <textarea
                        rows={2}
                        required
                        maxLength={2000}
                        aria-label="Add a note"
                        placeholder="Add a note. Only staff see it."
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        className={inputClass}
                    />
                    <FieldError message={form.errors.body} />
                    <StaffButton
                        type="submit"
                        variant="outline"
                        size="small"
                        disabled={
                            form.processing || form.data.body.trim() === ''
                        }
                        className="self-start max-lg:min-h-11"
                    >
                        Add note
                    </StaffButton>
                </form>
            )}
            {notes.length === 0 && !canAdd && (
                <p className="text-[13px] text-quiet">No notes.</p>
            )}
            {notes.length > 0 && (
                <ul className="flex flex-col gap-3">
                    {notes.map((note) => (
                        <li
                            key={note.key}
                            className={cn(
                                'rounded-md bg-neutral-100 px-3.5 py-2.5',
                                note.team && 'bg-sky-50',
                            )}
                        >
                            <p className="break-words whitespace-pre-line">
                                {note.body}
                            </p>
                            <p className="mt-0.5 text-xs text-quiet">
                                {note.by ?? 'Someone'}, {note.when}
                                {note.team && '. For the team'}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
