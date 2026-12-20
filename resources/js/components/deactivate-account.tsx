import { Form, usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PasswordLink from '@/components/password-link';
import { company } from '@/components/public/contact-details';
import { StaffButton, staffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

/** Why the account cannot be deactivated, laid out as in Regray. A client is offered our email. */
function DeactivationUnavailable({ refusal }: { refusal: string }) {
    const { staff } = usePage().props;

    return (
        <div
            role="status"
            className="space-y-3 rounded-md border border-neutral-200 bg-neutral-50 p-4"
        >
            <div className="flex gap-3">
                <CircleAlert
                    aria-hidden={true}
                    className="mt-0.5 size-5 shrink-0"
                />
                <div className="space-y-2 text-sm">
                    <p className="font-semibold">
                        Account deactivation is unavailable
                    </p>
                    <p>{refusal}</p>
                </div>
            </div>
            {!staff && (
                <div className="pl-8">
                    <a
                        href={`mailto:${company.email}?subject=Account%20deactivation`}
                        className={staffButton({ variant: 'outline' })}
                    >
                        Contact support
                    </a>
                </div>
            )}
        </div>
    );
}

export default function DeactivateAccount({
    refusal,
}: {
    refusal: string | null;
}) {
    const passwordInput = useRef<HTMLInputElement>(null);

    if (refusal !== null) {
        return <DeactivationUnavailable refusal={refusal} />;
    }

    return (
        <div>
            <div className="space-y-4 rounded-md border border-red-100 bg-red-50 p-4">
                <div className="relative space-y-0.5 text-red-700">
                    <p className="font-medium">Warning</p>
                    <p className="text-sm">
                        You have 30 days to change your mind. After that, your
                        account is deleted and this cannot be undone.
                    </p>
                </div>

                <Dialog>
                    <DialogTrigger asChild>
                        <StaffButton
                            variant="danger"
                            data-test="deactivate-account-button"
                        >
                            Deactivate account
                        </StaffButton>
                    </DialogTrigger>
                    <DialogContent className="bg-white text-neutral-950 scheme-light">
                        <DialogTitle>Deactivate your account?</DialogTitle>
                        <DialogDescription>
                            You will be signed out everywhere. Sign in again
                            within 30 days to reactivate your account. After
                            that, your name, email, phone number and password
                            are permanently erased, and we keep only the records
                            of your agreement to our Terms, your email choices
                            and your account activity. Please enter your
                            password to confirm.
                        </DialogDescription>

                        <Form
                            {...ProfileController.destroy.form()}
                            options={{
                                preserveScroll: true,
                            }}
                            onError={() => passwordInput.current?.focus()}
                            resetOnSuccess
                            className="space-y-6"
                        >
                            {({ resetAndClearErrors, processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="password"
                                            className="sr-only"
                                        >
                                            Password
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            ref={passwordInput}
                                            placeholder="Password"
                                            autoComplete="current-password"
                                        />

                                        <InputError
                                            message={
                                                errors.password ??
                                                errors.account
                                            }
                                        />
                                        <PasswordLink />
                                    </div>

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <StaffButton
                                                variant="outline"
                                                onClick={() =>
                                                    resetAndClearErrors()
                                                }
                                            >
                                                Cancel
                                            </StaffButton>
                                        </DialogClose>

                                        <StaffButton
                                            type="submit"
                                            variant="danger"
                                            disabled={processing}
                                            data-test="confirm-deactivate-account-button"
                                        >
                                            Deactivate account
                                        </StaffButton>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
