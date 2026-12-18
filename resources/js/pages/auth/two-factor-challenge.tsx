import { Form, Head, Link, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import {
    Field,
    FieldError,
    errorProps,
    inputClass,
    primaryButtonClass,
    textLinkClass,
} from '@/components/auth/fields';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { login } from '@/routes';
import { store } from '@/routes/two-factor/login';

const screens = {
    code: {
        title: 'Authentication code',
        description:
            'Enter the authentication code provided by your authenticator application.',
        toggle: 'Use a recovery code instead',
    },
    recovery: {
        title: 'Recovery code',
        description:
            'Please confirm access to your account by entering one of your emergency recovery codes.',
        toggle: 'Use an authentication code instead',
    },
};

export default function TwoFactorChallenge() {
    const [useRecovery, setUseRecovery] = useState(false);
    const [code, setCode] = useState('');
    const screen = screens[useRecovery ? 'recovery' : 'code'];

    setLayoutProps({
        eyebrow: 'Two-factor authentication',
        title: screen.title,
        description: screen.description,
    });

    return (
        <>
            <Head title="Two-factor authentication" />
            <Form
                {...store.form()}
                className="flex flex-col gap-7"
                resetOnError
                resetOnSuccess={!useRecovery}
            >
                {({ errors, processing, clearErrors }) => (
                    <>
                        {useRecovery ? (
                            <Field
                                id="recovery_code"
                                label="Recovery code"
                                error={errors.recovery_code}
                            >
                                <input
                                    id="recovery_code"
                                    name="recovery_code"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="one-time-code"
                                    spellCheck={false}
                                    placeholder="xxxxxxxxxx-xxxxxxxxxx"
                                    className={inputClass}
                                    {...errorProps(
                                        'recovery_code',
                                        errors.recovery_code,
                                    )}
                                />
                                <p className="mt-2.5 text-[0.8125rem] leading-relaxed text-ink-muted">
                                    Enter one of the emergency codes you saved
                                    when you set up two-factor authentication.
                                    Each code works once.
                                </p>
                            </Field>
                        ) : (
                            <div>
                                <label
                                    htmlFor="code"
                                    className="block text-[0.9375rem] font-semibold text-ink"
                                >
                                    Authentication code
                                </label>
                                <InputOTP
                                    id="code"
                                    name="code"
                                    maxLength={OTP_MAX_LENGTH}
                                    value={code}
                                    onChange={setCode}
                                    disabled={processing}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    autoFocus
                                    {...errorProps('code', errors.code)}
                                >
                                    <InputOTPGroup className="mt-2 w-full gap-1.5 sm:gap-2">
                                        {Array.from(
                                            { length: OTP_MAX_LENGTH },
                                            (_, index) => (
                                                <InputOTPSlot
                                                    key={index}
                                                    index={index}
                                                    className="h-12 w-auto min-w-0 flex-1 rounded-none border border-field-line bg-transparent text-lg font-bold text-ink shadow-none first:rounded-none last:rounded-none data-[active=true]:border-2 data-[active=true]:border-ink data-[active=true]:ring-0"
                                                />
                                            ),
                                        )}
                                    </InputOTPGroup>
                                </InputOTP>
                                <FieldError
                                    id="code-error"
                                    message={errors.code}
                                />
                            </div>
                        )}
                        <button
                            type="submit"
                            className={primaryButtonClass}
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Continue
                        </button>
                        <div className="flex flex-col gap-3">
                            <p className="text-[1.0625rem] text-ink-soft">
                                <button
                                    type="button"
                                    className={textLinkClass}
                                    onClick={() => {
                                        setUseRecovery((value) => !value);
                                        clearErrors();
                                        setCode('');
                                    }}
                                >
                                    {screen.toggle}
                                </button>
                            </p>
                            <p className="text-[1.0625rem] text-ink-soft">
                                Not you?{' '}
                                <Link href={login()} className={textLinkClass}>
                                    Back to sign in
                                </Link>
                            </p>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
