import { router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useState } from 'react';
import { firstName } from '@/components/admin/ui';
import { ConfirmDialog } from '@/components/staff/confirm-dialog';
import { Options } from '@/components/staff/inquiry-table';
import { Select } from '@/components/staff/select';
import { FormDialog } from '@/components/staff/supply-window';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import { destroy, store } from '@/routes/admin/backup';
import type { Option } from '@/types/marketing';

export type BackedUpOwner = {
    id: number;
    name: string;
    /** Who approves for them now or later. */
    backup: { id: number; name: string; from: string; to: string } | null;
};

/** The Administrator names who approves while the owner is away, or ends it. */
export function BackupButton({
    owners,
    colleagues,
    today,
}: {
    owners: BackedUpOwner[];
    colleagues: Option[];
    today: string;
}) {
    const [ownerId, setOwnerId] = useState(owners[0]?.id);
    const [opened, setOpened] = useState<'edit' | 'end' | null>(null);
    const owner = owners.find((one) => one.id === ownerId) ?? owners[0];

    if (!owner) {
        return null;
    }

    return (
        <>
            <StaffButton
                variant="outline"
                onClick={() => setOpened('edit')}
                className="max-lg:px-3.5 max-lg:text-xs"
            >
                Owner’s backup
            </StaffButton>
            {opened === 'edit' && (
                <BackupWindow
                    key={owner.id}
                    owner={owner}
                    owners={owners}
                    onOwner={setOwnerId}
                    colleagues={colleagues}
                    today={today}
                    onClose={() => setOpened(null)}
                    onEnd={() => setOpened('end')}
                />
            )}
            <ConfirmDialog
                open={opened === 'end' && owner.backup !== null}
                title={`End ${firstName(owner.backup?.name ?? '')}’s backup?`}
                description={`${firstName(owner.backup?.name ?? '')} can no longer approve for ${owner.name}. Quotations and refunds wait for ${firstName(owner.name)} or for you.`}
                confirm="End backup"
                onClose={() => setOpened(null)}
                onConfirm={() =>
                    router.delete(destroy(owner.id).url, {
                        preserveScroll: true,
                        onFinish: () => setOpened(null),
                    })
                }
            />
        </>
    );
}

function BackupWindow({
    owner,
    owners,
    onOwner,
    colleagues,
    today,
    onClose,
    onEnd,
}: {
    owner: BackedUpOwner;
    owners: BackedUpOwner[];
    onOwner: (id: number) => void;
    colleagues: Option[];
    today: string;
    onClose: () => void;
    onEnd: () => void;
}) {
    const { backup } = owner;
    const form = useForm({
        owner_id: owner.id,
        backup_id: backup ? String(backup.id) : '',
        from: backup && backup.from > today ? backup.from : today,
        to: backup?.to ?? '',
    });
    const day = (id: 'from' | 'to', label: string, min: string) => (
        <Field id={`backup-${id}`} label={label} error={form.errors[id]}>
            <input
                id={`backup-${id}`}
                type="date"
                required
                min={min}
                value={form.data[id]}
                onChange={(event) => form.setData(id, event.target.value)}
                aria-invalid={!!form.errors[id]}
                className={inputClass}
            />
        </Field>
    );

    return (
        <FormDialog
            onOpenChange={onClose}
            title="The owner’s backup"
            description={`Approves for ${owner.name} while they are away`}
            back="Cancel"
            another={
                backup
                    ? { label: 'End backup', danger: true, onClick: onEnd }
                    : undefined
            }
            confirm="Save backup"
            processing={form.processing}
            onSubmit={() =>
                form.submit(store(), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                })
            }
        >
            {owners.length > 1 && (
                <Field
                    id="backup-owner"
                    label="Owner"
                    error={form.errors.owner_id}
                >
                    <Select
                        id="backup-owner"
                        value={owner.id}
                        onChange={(event) =>
                            onOwner(Number(event.target.value))
                        }
                    >
                        {owners.map((one) => (
                            <option key={one.id} value={one.id}>
                                {one.name}
                            </option>
                        ))}
                    </Select>
                </Field>
            )}
            <Field id="backup" label="Who" error={form.errors.backup_id}>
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
                    <Options options={colleagues} />
                </Select>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                {day('from', 'From', today)}
                {day('to', 'Until', form.data.from || today)}
            </div>
        </FormDialog>
    );
}
