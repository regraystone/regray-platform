import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import ManageTwoFactor from '@/components/manage-two-factor';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import PasswordInput from '@/components/password-input';
import { BackLink, SettingsCard } from '@/components/settings/ui';
import { Field, inputClass, StaffButton } from '@/components/staff/ui';
import { edit, settings, show } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

// oxfmt-ignore
type Props = {
    passwordRules: string;
    /** The person's role can be used only with two-factor authentication. */
    twoFactorRequired?: boolean;
} & ManageTwoFactorProps;

/** The password and two-factor authentication, as in Regray, behind the password confirmation. */
export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Security settings" />
            <h1 className="sr-only">Security settings</h1>

            <div className="mx-auto w-full max-w-2xl">
                <BackLink href={edit().url}>
                    Back to account &amp; security
                </BackLink>

                <div className="flex flex-col gap-6">
                    {props.twoFactorRequired && !props.twoFactorEnabled && (
                        <p
                            role="alert"
                            className="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800"
                        >
                            <strong>Turn on two-factor authentication.</strong>{' '}
                            Your role needs it before you can open anything
                            else. Get an authenticator app on your phone, such
                            as Google Authenticator, then choose Enable 2FA
                            below.
                        </p>
                    )}
                    <SettingsCard
                        title="Update password"
                        description="Ensure your account is using a long, random password to stay secure"
                    >
                        <Form
                            {...SecurityController.update.form()}
                            options={{ preserveScroll: true }}
                            resetOnError={[
                                'password',
                                'password_confirmation',
                                'current_password',
                            ]}
                            resetOnSuccess
                            onError={(errors) => {
                                if (errors.password) {
                                    passwordInput.current?.focus();
                                }

                                if (errors.current_password) {
                                    currentPasswordInput.current?.focus();
                                }
                            }}
                            className="flex flex-col gap-6"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        id="current_password"
                                        label="Current password"
                                        error={errors.current_password}
                                    >
                                        <PasswordInput
                                            id="current_password"
                                            ref={currentPasswordInput}
                                            name="current_password"
                                            autoComplete="current-password"
                                            placeholder="Current password"
                                            aria-invalid={
                                                !!errors.current_password
                                            }
                                            className={inputClass}
                                        />
                                    </Field>

                                    <Field
                                        id="password"
                                        label="New password"
                                        error={errors.password}
                                    >
                                        <PasswordInput
                                            id="password"
                                            ref={passwordInput}
                                            name="password"
                                            autoComplete="new-password"
                                            placeholder="New password"
                                            passwordrules={props.passwordRules}
                                            aria-invalid={!!errors.password}
                                            className={inputClass}
                                        />
                                    </Field>

                                    <Field
                                        id="password_confirmation"
                                        label="Confirm password"
                                        error={errors.password_confirmation}
                                    >
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            autoComplete="new-password"
                                            placeholder="Confirm password"
                                            passwordrules={props.passwordRules}
                                            aria-invalid={
                                                !!errors.password_confirmation
                                            }
                                            className={inputClass}
                                        />
                                    </Field>

                                    <div>
                                        <StaffButton
                                            type="submit"
                                            variant="solid"
                                            disabled={processing}
                                            data-test="update-password-button"
                                            className="w-full sm:w-auto"
                                        >
                                            Save
                                        </StaffButton>
                                    </div>
                                </>
                            )}
                        </Form>
                    </SettingsCard>

                    {props.canManageTwoFactor && (
                        <SettingsCard
                            title="Two-factor authentication"
                            description="Manage your two-factor authentication settings"
                        >
                            <ManageTwoFactor
                                canManageTwoFactor={props.canManageTwoFactor}
                                requiresConfirmation={
                                    props.requiresConfirmation
                                }
                                twoFactorEnabled={props.twoFactorEnabled}
                                required={props.twoFactorRequired}
                            />
                        </SettingsCard>
                    )}
                </div>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        { title: 'Profile', href: show() },
        { title: 'Settings', href: settings() },
        { title: 'Account & Security', href: edit() },
        { title: 'Security', href: editSecurity() },
    ],
};
