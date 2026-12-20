import { Form, Head, Link, usePage } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useState } from 'react';
import EmailPreferencesController from '@/actions/App/Http/Controllers/Settings/EmailPreferencesController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeactivateAccount from '@/components/deactivate-account';
import {
    BackLink,
    HubRow,
    HubSection,
    SettingsCard,
} from '@/components/settings/ui';
import {
    Field,
    FieldError,
    inputClass,
    StaffButton,
} from '@/components/staff/ui';
import { Checkbox } from '@/components/ui/checkbox';
import { terms } from '@/routes/legal';
import { edit, settings, show } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { send } from '@/routes/verification';

type EmailPreferences = {
    on: boolean;
    /** When the user last agreed to the Terms; null for an account that never did. */
    termsAcceptedAt: string | null;
};

/**
 * Account & Security, as in Regray: the way to the password and two-factor
 * page first, then the profile, the email switch and deactivating the account.
 */
export default function AccountSecurity({
    mustVerifyEmail,
    status,
    phone,
    emailPreferences,
    closingRefusal,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    /** A client's; a staff number is not theirs to change. */
    phone: string | null;
    emailPreferences: EmailPreferences;
    /** Why the account cannot be deactivated; null when it can be. */
    closingRefusal: string | null;
}) {
    const { auth, staff } = usePage().props;
    const [emails, setEmails] = useState(emailPreferences.on);

    return (
        <>
            <Head title="Account & Security" />
            <h1 className="sr-only">Account &amp; Security</h1>

            <div className="mx-auto w-full max-w-2xl">
                <BackLink href={settings().url}>Back to settings</BackLink>

                <div className="flex flex-col gap-6">
                    {/* The forms stay on the Security page, behind the password confirmation. */}
                    <HubSection title="Security options">
                        <HubRow
                            icon={KeyRound}
                            title="Password & two-factor authentication"
                            description="Change your password and turn two-factor authentication on or off"
                            href={editSecurity().url}
                        />
                    </HubSection>

                    <SettingsCard
                        title="Profile"
                        description={
                            staff
                                ? 'Update your name and email address'
                                : 'Update your name, email address and phone number'
                        }
                    >
                        <Form
                            {...ProfileController.update.form()}
                            options={{ preserveScroll: true }}
                            className="flex flex-col gap-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Field
                                        id="name"
                                        label="Name"
                                        error={errors.name}
                                    >
                                        <input
                                            id="name"
                                            name="name"
                                            defaultValue={auth.user.name}
                                            required
                                            autoComplete="name"
                                            placeholder="Full name"
                                            aria-invalid={!!errors.name}
                                            className={inputClass}
                                        />
                                    </Field>

                                    <Field
                                        id="email"
                                        label="Email"
                                        error={errors.email}
                                    >
                                        <input
                                            id="email"
                                            type="email"
                                            inputMode="email"
                                            name="email"
                                            defaultValue={auth.user.email}
                                            required
                                            autoComplete="email"
                                            placeholder="Email address"
                                            aria-invalid={!!errors.email}
                                            className={inputClass}
                                        />
                                    </Field>

                                    {!staff && (
                                        <Field
                                            id="phone"
                                            label="Phone number"
                                            error={errors.phone}
                                        >
                                            <input
                                                id="phone"
                                                type="tel"
                                                name="phone"
                                                defaultValue={phone ?? ''}
                                                required
                                                autoComplete="tel"
                                                placeholder="0917 555 0142"
                                                aria-invalid={!!errors.phone}
                                                className={inputClass}
                                            />
                                        </Field>
                                    )}

                                    {mustVerifyEmail &&
                                        auth.user.email_verified_at ===
                                            null && (
                                            <div className="space-y-1.5 rounded-md border border-neutral-200 bg-neutral-50 p-3 sm:p-4">
                                                <p className="text-sm">
                                                    Your email address is
                                                    unverified.{' '}
                                                    <Link
                                                        href={send()}
                                                        as="button"
                                                        className="cursor-pointer font-medium underline decoration-neutral-300 underline-offset-4 hover:decoration-current"
                                                    >
                                                        Click here to re-send
                                                        the verification email.
                                                    </Link>
                                                </p>
                                                {status ===
                                                    'verification-link-sent' && (
                                                    <p className="text-sm font-medium">
                                                        A new verification link
                                                        has been sent to your
                                                        email address.
                                                    </p>
                                                )}
                                            </div>
                                        )}

                                    <div>
                                        <StaffButton
                                            type="submit"
                                            variant="solid"
                                            disabled={processing}
                                            data-test="update-profile-button"
                                            className="w-full sm:w-auto"
                                        >
                                            Save
                                        </StaffButton>
                                    </div>
                                </>
                            )}
                        </Form>
                    </SettingsCard>

                    <SettingsCard
                        title="Email preferences"
                        description="Choose whether we email you. Emails about your account itself, such as verifying your address or resetting your password, and about your inquiries, such as their confirmation and status updates, are always sent."
                    >
                        <Form
                            {...EmailPreferencesController.update.form()}
                            options={{ preserveScroll: true }}
                            className="flex flex-col gap-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    {/* The box's state, sent as a value either way. */}
                                    <input
                                        type="hidden"
                                        name="marketing_emails"
                                        value={emails ? '1' : '0'}
                                    />
                                    <div>
                                        <div className="flex items-start gap-2">
                                            <Checkbox
                                                id="marketing_emails"
                                                className="mt-0.5"
                                                checked={emails}
                                                onCheckedChange={(checked) =>
                                                    setEmails(checked === true)
                                                }
                                            />
                                            <label
                                                htmlFor="marketing_emails"
                                                className="text-sm"
                                            >
                                                Email me about new messages and
                                                updates (optional)
                                            </label>
                                        </div>
                                        <FieldError
                                            message={errors.marketing_emails}
                                        />
                                    </div>

                                    {emailPreferences.termsAcceptedAt && (
                                        <p className="text-xs text-quiet">
                                            You agreed to the{' '}
                                            <a
                                                href={terms().url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="underline underline-offset-4"
                                            >
                                                Terms &amp; Conditions
                                            </a>{' '}
                                            on{' '}
                                            {new Date(
                                                emailPreferences.termsAcceptedAt,
                                            ).toLocaleDateString('en-PH', {
                                                dateStyle: 'long',
                                                timeZone: 'Asia/Manila',
                                            })}
                                            .
                                        </p>
                                    )}

                                    <div>
                                        <StaffButton
                                            type="submit"
                                            variant="solid"
                                            disabled={processing}
                                            data-test="update-email-preferences-button"
                                            className="w-full sm:w-auto"
                                        >
                                            Save
                                        </StaffButton>
                                    </div>
                                </>
                            )}
                        </Form>
                    </SettingsCard>

                    <SettingsCard
                        title="Deactivate account"
                        description="Close your account. You can take it back within 30 days."
                    >
                        <DeactivateAccount refusal={closingRefusal} />
                    </SettingsCard>
                </div>
            </div>
        </>
    );
}

AccountSecurity.layout = {
    breadcrumbs: [
        { title: 'Profile', href: show() },
        { title: 'Settings', href: settings() },
        { title: 'Account & Security', href: edit() },
    ],
};
