import { Form, Head, Link } from '@inertiajs/react';
import {
    Field,
    StatusMessage,
    errorProps,
    inputClass,
    primaryButtonClass,
    textLinkClass,
} from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Forgot password" />
            <div className="flex flex-col gap-7">
                <StatusMessage>{status}</StatusMessage>
                <Form {...email.form()} className="flex flex-col gap-7">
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
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                                data-test="email-password-reset-link-button"
                            >
                                {processing && <Spinner />}
                                Email reset link
                            </button>
                        </>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    Remembered it?{' '}
                    <Link href={login()} className={textLinkClass}>
                        Back to sign in
                    </Link>
                </p>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    eyebrow: 'Account',
    title: 'Forgot password',
    description:
        'Enter the email you signed up with. We will send you a link to choose a new password.',
};
