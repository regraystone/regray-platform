import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    PasswordField,
    PasswordHint,
    errorProps,
    inputClass,
    primaryButtonClass,
} from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Choose a new password" />
            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                className="flex flex-col gap-7"
            >
                {({ processing, errors }) => (
                    <>
                        <Field id="email" label="Email" error={errors.email}>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={email}
                                readOnly
                                className={inputClass}
                                {...errorProps('email', errors.email)}
                            />
                        </Field>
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
                                    label="Confirm new password"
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
                        <button
                            type="submit"
                            className={primaryButtonClass}
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            Reset password
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    eyebrow: 'Account',
    title: 'Choose a new password',
    description: 'Set a new password for your account, then sign in with it.',
};
