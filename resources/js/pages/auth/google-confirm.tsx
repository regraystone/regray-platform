import { Form, Head, Link } from '@inertiajs/react';
import {
    Field,
    PasswordField,
    errorProps,
    primaryButtonClass,
    quietLinkClass,
    textLinkClass,
} from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import confirm from '@/routes/auth/google/confirm';
import { request } from '@/routes/password';

/**
 * The Google email is already an account's: its password, once, before the
 * two are connected.
 */
export default function GoogleConfirm({ email }: { email: string }) {
    return (
        <>
            <Head title="Connect your Google account" />
            <div className="flex flex-col gap-7">
                <div className="flex flex-col gap-1.5 border-y border-line py-5">
                    <span className="text-[0.9375rem] font-semibold text-ink-soft">
                        Your account
                    </span>
                    <span className="text-lg break-all">{email}</span>
                </div>
                <Form
                    {...confirm.store.form()}
                    resetOnError={['password']}
                    className="flex flex-col gap-7"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                id="password"
                                label="Password"
                                error={errors.password}
                                aside={
                                    <Link
                                        href={request()}
                                        className={quietLinkClass}
                                    >
                                        Forgot password?
                                    </Link>
                                }
                            >
                                <PasswordField
                                    id="password"
                                    name="password"
                                    required
                                    autoFocus
                                    autoComplete="current-password"
                                    {...errorProps('password', errors.password)}
                                />
                            </Field>
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Connect and sign in
                            </button>
                        </>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    <Link
                        href={confirm.cancel()}
                        as="button"
                        className={textLinkClass}
                    >
                        Cancel
                    </Link>
                </p>
            </div>
        </>
    );
}

GoogleConfirm.layout = {
    eyebrow: 'Account',
    title: 'Connect your Google account',
    description:
        'You already have an account with this email. Enter its password once to connect Google; after that you can sign in either way.',
};
