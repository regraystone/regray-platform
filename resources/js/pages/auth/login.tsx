import { Form, Head, Link } from '@inertiajs/react';
import {
    Field,
    PasswordField,
    StatusMessage,
    errorProps,
    inputClass,
    primaryButtonClass,
    quietLinkClass,
    textLinkClass,
} from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Sign in" />
            <div className="flex flex-col gap-7">
                <StatusMessage>{status}</StatusMessage>
                <Form
                    {...store.form()}
                    resetOnSuccess={['password']}
                    noValidate
                    className="flex flex-col gap-7"
                >
                    {({ processing, errors }) => (
                        <>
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
                                    autoFocus
                                    autoComplete="email"
                                    placeholder="you@example.com"
                                    className={inputClass}
                                    {...errorProps('email', errors.email)}
                                />
                            </Field>
                            <Field
                                id="password"
                                label="Password"
                                error={errors.password}
                                aside={
                                    canResetPassword && (
                                        <Link
                                            href={request()}
                                            className={quietLinkClass}
                                        >
                                            Forgot password?
                                        </Link>
                                    )
                                }
                            >
                                <PasswordField
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    {...errorProps('password', errors.password)}
                                />
                            </Field>
                            <div className="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    id="remember"
                                    name="remember"
                                    className="tick-box"
                                />
                                <label
                                    htmlFor="remember"
                                    className="cursor-pointer text-[0.9375rem] text-ink-soft"
                                >
                                    Remember me
                                </label>
                            </div>
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                Sign in
                            </button>
                        </>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    Don’t have an account?{' '}
                    <Link href={register()} className={textLinkClass}>
                        Sign up
                    </Link>
                </p>
            </div>
        </>
    );
}

Login.layout = {
    eyebrow: 'Welcome back',
    title: 'Sign in',
    description:
        'Pick up your saved stones, inquiries and messages where you left them.',
};
