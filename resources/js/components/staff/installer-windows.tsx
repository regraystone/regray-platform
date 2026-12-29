import { Link, router, useForm } from '@inertiajs/react';
import { Ban, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { LeaveDialog } from '@/components/staff/confirm-dialog';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    inputClass,
    StaffButton,
    stickyBottom,
} from '@/components/staff/ui';
import {
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { show } from '@/routes/installation/assignments';
import { store, update } from '@/routes/installation/installers';
import type { InstallerRow } from '@/types/installation';

type WindowProps = { open: boolean; onOpenChange: (open: boolean) => void };

/** Adds an installer, or changes one's details. */
export function InstallerForm({
    installer,
    open,
    onOpenChange,
}: WindowProps & { installer?: InstallerRow }) {
    const form = useForm({
        name: installer?.name ?? '',
        phone: installer?.phone_display ?? '',
        ...(installer ? { active: installer.active } : {}),
    });
    const change = (next: boolean) => {
        if (!next) {
            form.resetAndClearErrors();
        }

        onOpenChange(next);
    };

    return (
        <LeaveDialog open={open} onOpenChange={change}>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    {installer ? `Edit ${installer.name}` : 'Add installer'}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    Installers do not sign in. You assign them to inquiries.
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(
                            installer ? update(installer.id) : store(),
                            {
                                preserveScroll: true,
                                onSuccess: () => change(false),
                            },
                        );
                    }}
                    className="flex flex-col gap-4"
                >
                    <Field
                        id="installer-name"
                        label="Full name"
                        error={form.errors.name}
                    >
                        <input
                            id="installer-name"
                            required
                            maxLength={120}
                            autoComplete="off"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            aria-invalid={!!form.errors.name}
                            className={inputClass}
                        />
                    </Field>
                    <Field
                        id="installer-phone"
                        label="Cell phone"
                        error={form.errors.phone}
                    >
                        <input
                            id="installer-phone"
                            type="tel"
                            required
                            maxLength={30}
                            autoComplete="off"
                            placeholder="0917 555 0181"
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                            aria-invalid={!!form.errors.phone}
                            className={inputClass}
                        />
                    </Field>
                    <WindowButtons
                        confirm={installer ? 'Save changes' : 'Add installer'}
                        disabled={form.processing}
                        onBack={() => change(false)}
                    />
                </form>
            </DialogContent>
        </LeaveDialog>
    );
}

/** Back and the action of a window with a form. */
export function WindowButtons({
    confirm,
    disabled,
    onBack,
}: {
    confirm: string;
    disabled: boolean;
    onBack: () => void;
}) {
    return (
        <div
            className={cn(
                stickyBottom,
                'flex flex-col-reverse gap-2 sm:flex-row sm:justify-end',
            )}
        >
            <StaffButton variant="outline" onClick={onBack}>
                Back
            </StaffButton>
            <StaffButton type="submit" disabled={disabled}>
                {confirm}
            </StaffButton>
        </div>
    );
}

/** The icon and word that turn an installer off or on again. */
export function ActiveLabel({ active }: { active: boolean }) {
    const Icon = active ? Ban : UserCheck;

    return (
        <>
            <Icon aria-hidden={true} className="size-4" />
            {active ? 'Deactivate' : 'Reactivate'}
        </>
    );
}

/** Asks before an installer is deactivated or reactivated. One with open work has to give it away first. */
export function ActiveWindow({
    installer,
    open,
    onOpenChange,
}: WindowProps & { installer: InstallerRow }) {
    const [isSaving, setIsSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const { name, active, work } = installer;
    const isBlocked = active && work.length > 0;

    return (
        <LeaveDialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={dialogClass}>
                <DialogTitle className={dialogTitleClass}>
                    {isBlocked
                        ? `${name} is still on open work`
                        : `${active ? 'Deactivate' : 'Reactivate'} ${name}?`}
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    {isBlocked
                        ? 'Give this work to someone else first.'
                        : active
                          ? 'You cannot assign them to an inquiry after this.'
                          : 'You can assign them to an inquiry again.'}
                </DialogDescription>
                {isBlocked && (
                    <ul className="divide-y divide-neutral-200 rounded-md border border-neutral-200 px-3.5 text-sm">
                        {work.map((one) => (
                            <li
                                key={one.reference}
                                className="flex items-center justify-between gap-3 py-2"
                            >
                                <span className="min-w-0">
                                    <span className="block font-semibold break-words">
                                        {one.reference}, {one.title}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {one.when}
                                    </span>
                                </span>
                                <Link
                                    href={show(one.reference)}
                                    className="inline-flex min-h-11 shrink-0 items-center text-[13px] font-semibold underline underline-offset-4"
                                >
                                    Open assignment
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                {active && !isBlocked && (
                    <p className="rounded-md bg-neutral-100 px-3.5 py-3 text-sm">
                        Their details and past work stay. If they come back,
                        choose <strong>Reactivate</strong> on the Installers
                        page.
                    </p>
                )}
                {error && (
                    <p role="alert" className="text-sm text-rose-700">
                        {error}
                    </p>
                )}
                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <StaffButton
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Back
                    </StaffButton>
                    {!isBlocked && (
                        <StaffButton
                            variant={active ? 'danger' : 'solid'}
                            disabled={isSaving}
                            onClick={() =>
                                router.patch(
                                    update(installer.id),
                                    {
                                        name,
                                        phone: installer.phone,
                                        active: !active,
                                    },
                                    {
                                        preserveScroll: true,
                                        onStart: () => {
                                            setIsSaving(true);
                                            setError(null);
                                        },
                                        onSuccess: () => onOpenChange(false),
                                        onError: (errors) =>
                                            setError(
                                                Object.values(errors)[0] ??
                                                    null,
                                            ),
                                        onFinish: () => setIsSaving(false),
                                    },
                                )
                            }
                        >
                            {active ? 'Deactivate' : 'Reactivate'}
                        </StaffButton>
                    )}
                </div>
            </DialogContent>
        </LeaveDialog>
    );
}
