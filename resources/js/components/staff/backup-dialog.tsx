import { router, useForm } from '@inertiajs/react';
import { UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { Select } from '@/components/staff/select';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { destroy, store } from '@/routes/owner/backup';
import type { Option } from '@/types/marketing';
import type { Backup } from '@/types/owner';

/** Names who approves while the owner is away. */
export function BackupDialog({
    backup,
    colleagues,
    today,
    className,
}: {
    backup: Backup | null;
    colleagues: Option[];
    today: string;
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        backup_id: backup ? String(backup.id) : '',
        from: backup && backup.from > today ? backup.from : today,
        to: backup?.to ?? '',
    });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <StaffButton variant="outline" className={className}>
                    <UserRoundCheck aria-hidden={true} className="size-4" />
                    {backup ? 'Change backup' : 'Name a backup'}
                </StaffButton>
            </DialogTrigger>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    Name a backup
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    They approve or return quotations for you on these days, and
                    get the notices. You can still decide yourself. Nobody
                    approves a quotation they sent.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(store(), {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        });
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field
                        id="backup"
                        label="Who approves for you"
                        error={form.errors.backup_id}
                    >
                        <Select
                            id="backup"
                            required
                            value={form.data.backup_id}
                            onChange={(event) =>
                                form.setData('backup_id', event.target.value)
                            }
                            aria-invalid={!!form.errors.backup_id}
                        >
                            <option value="">Choose a person</option>
                            {colleagues.map((person) => (
                                <option key={person.value} value={person.value}>
                                    {person.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="backup-from"
                            label="First day"
                            error={form.errors.from}
                        >
                            <input
                                id="backup-from"
                                type="date"
                                required
                                min={today}
                                value={form.data.from}
                                onChange={(event) =>
                                    form.setData('from', event.target.value)
                                }
                                aria-invalid={!!form.errors.from}
                                className={inputClass}
                            />
                        </Field>
                        <Field
                            id="backup-to"
                            label="Last day"
                            error={form.errors.to}
                        >
                            <input
                                id="backup-to"
                                type="date"
                                required
                                min={form.data.from || today}
                                value={form.data.to}
                                onChange={(event) =>
                                    form.setData('to', event.target.value)
                                }
                                aria-invalid={!!form.errors.to}
                                className={inputClass}
                            />
                        </Field>
                    </div>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <StaffButton
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Back
                        </StaffButton>
                        <StaffButton type="submit" disabled={form.processing}>
                            Name backup
                        </StaffButton>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Who the backup is, with a way to stop it early. */
export function BackupNotice({
    backup,
    className,
}: {
    backup: Backup;
    className?: string;
}) {
    return (
        <section
            aria-label="Your backup"
            className={cn(
                'flex flex-wrap items-center justify-between gap-3 rounded-md border border-sky-200 bg-sky-50 p-4 text-sky-800',
                className,
            )}
        >
            <p>
                <strong>{backup.name}</strong>{' '}
                {backup.started ? 'approves' : 'will approve'} for you,{' '}
                {backup.days}.
            </p>
            <StaffButton
                variant="outline"
                size="tap"
                onClick={() =>
                    router.delete(destroy(), { preserveScroll: true })
                }
            >
                {backup.started ? 'End now' : 'Remove'}
            </StaffButton>
        </section>
    );
}
