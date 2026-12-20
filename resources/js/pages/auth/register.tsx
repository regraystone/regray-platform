import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    PasswordField,
    PasswordHint,
    errorProps,
    inputClass,
    primaryButtonClass,
    textLinkClass,
    ErrorMessage,
    GoogleButton,
    OrSeparator,
} from '@/components/auth/fields';
import {
    MarketingEmailsBox,
    TermsAgreement,
} from '@/components/auth/terms-agreement';
import type { Terms } from '@/components/auth/terms-agreement';
import { Spinner } from '@/components/ui/spinner';
import google from '@/routes/auth/google';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    terms: Terms | null;
    googleEnabled: boolean;
    authError?: string;
};

export default function Register({
    passwordRules,
    terms,
    googleEnabled,
    authError,
}: Props) {
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Sign up" />
            <div className="flex flex-col gap-7">
                <ErrorMessage>{authError}</ErrorMessage>
                <Form
                    {...store.form()}
                    resetOnSuccess={['password', 'password_confirmation']}
                    disableWhileProcessing
                    noValidate
                    className="flex flex-col gap-6.5"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field id="name" label="Name" error={errors.name}>
                                <input
                                    id="name"
                                    type="text"
                                    name="name"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    placeholder="Jane Doe"
                                    className={inputClass}
                                    {...errorProps('name', errors.name)}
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
                                    name="email"
                                    required
                                    autoComplete="email"
                                    placeholder="you@example.com"
                                    className={inputClass}
                                    {...errorProps('email', errors.email)}
                                />
                            </Field>
                            <Field
                                id="phone"
                                label="Phone number"
                                error={errors.phone}
                            >
                                <input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    required
                                    autoComplete="tel"
                                    placeholder="0917 555 0142"
                                    className={inputClass}
                                    {...errorProps('phone', errors.phone)}
                                />
                            </Field>
                            <div className="flex flex-col gap-3">
                                <div className="flex flex-col gap-6.5">
                                    <Field
                                        id="password"
                                        label="Password"
                                        error={errors.password}
                                    >
                                        <PasswordField
                                            id="password"
                                            name="password"
                                            required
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
                                        error={errors.password_confirmation}
                                    >
                                        <PasswordField
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                            {...errorProps(
                                                'password_confirmation',
                                                errors.password_confirmation,
                                            )}
                                        />
                                    </Field>
                                </div>
                                <PasswordHint password={password} />
                            </div>
                            <div className="flex flex-col gap-3.5">
                                <TermsAgreement
                                    terms={terms}
                                    error={errors.terms}
                                />
                                <MarketingEmailsBox />
                            </div>
                            <div className="flex flex-col gap-3.5">
                                <button
                                    type="submit"
                                    className={primaryButtonClass}
                                    disabled={processing}
                                    data-test="register-user-button"
                                >
                                    {processing && <Spinner />}
                                    Sign up
                                </button>
                                {googleEnabled && (
                                    <>
                                        <OrSeparator />
                                        <GoogleButton
                                            href={google.redirect().url}
                                        />
                                    </>
                                )}
                            </div>
                        </>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    Already have an account?{' '}
                    <Link href={login()} className={textLinkClass}>
                        Sign in
                    </Link>
                </p>
            </div>
        </>
    );
}

Register.layout = {
    eyebrow: 'Join Regray',
    title: 'Sign up',
    description:
        'Save stones and furniture, send inquiries, and follow each one until it is delivered.',
};
