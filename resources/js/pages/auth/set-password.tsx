import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    PasswordField,
    PasswordHint,
    errorProps,
    primaryButtonClass,
    textLinkClass,
} from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import set from '@/routes/password/set';

/** A new or reset account has a password made for it, and chooses its own. */
export default function SetPassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Set your password" />
            <div className="flex flex-col gap-7">
                <Form
                    {...set.store.form()}
                    resetOnSuccess
                    resetOnError
                    onError={() => setPassword('')}
                    className="flex flex-col gap-7"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="flex flex-col gap-3">
                                <div className="flex flex-col gap-7">
                                    <Field
                                        id="password"
                                        label="New password"
                                        error={errors.password}
                                    >
                                        <PasswordField
                                            id="password"
                                            name="password"
                                            required
                                            autoFocus
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                            onChange={(event) =>
                                                setPassword(event.target.value)
                                            }
                                            {...errorProps(
                                                'password',
                                                errors.password,
                                            )}
                                        />
                                    </Field>
                                    <Field
                                        id="password_confirmation"
                                        label="Confirm password"
                                    >
                                        <PasswordField
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                        />
                                    </Field>
                                </div>
                                <PasswordHint password={password} />
                            </div>
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Set password
                            </button>
                        </>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    Not now?{' '}
                    <Link href={logout()} as="button" className={textLinkClass}>
                        Log out
                    </Link>
                </p>
            </div>
        </>
    );
}

SetPassword.layout = {
    eyebrow: 'Account',
    title: 'Set your password',
    description:
        'You signed in with a password made for you. Choose your own to continue.',
};
