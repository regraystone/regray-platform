import { Form, Head } from '@inertiajs/react';
import {
    Field,
    PasswordField,
    errorProps,
    primaryButtonClass,
} from '@/components/auth/fields';
import PasswordLink from '@/components/password-link';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="Confirm your password" />
            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-7"
            >
                {({ processing, errors }) => (
                    <>
                        <Field
                            id="password"
                            label="Password"
                            error={errors.password}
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
                            data-test="confirm-password-button"
                        >
                            {processing && <Spinner />}
                            Confirm password
                        </button>
                        <PasswordLink />
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    eyebrow: 'Account',
    title: 'Confirm your password',
    description:
        'This is a secure area of your account. Please confirm your password to continue.',
};
