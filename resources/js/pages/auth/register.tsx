import { Form, Head, Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import {
    Field,
    FieldError,
    PasswordField,
    PasswordHint,
    errorProps,
    inputClass,
    primaryButtonClass,
    textLinkClass,
} from '@/components/auth/fields';
import { LegalBlockView } from '@/components/public/legal-body';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { parseLegal } from '@/lib/legal-markdown';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Terms = {
    title: string;
    version: number;
    updated_at: string | null;
    body: string;
};

type Props = {
    passwordRules: string;
    terms: Terms | null;
};

export default function Register({ passwordRules, terms }: Props) {
    const [password, setPassword] = useState('');
    const [agreed, setAgreed] = useState(false);
    const [termsOpen, setTermsOpen] = useState(false);
    const termsButton = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title="Sign up" />
            <div className="flex flex-col gap-7">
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
                                <div>
                                    <div className="flex items-start gap-3">
                                        <input
                                            type="checkbox"
                                            id="terms"
                                            name="terms"
                                            value="1"
                                            required
                                            checked={agreed}
                                            onChange={(event) =>
                                                setAgreed(event.target.checked)
                                            }
                                            className="tick-box mt-0.5"
                                            {...errorProps(
                                                'terms',
                                                errors.terms,
                                            )}
                                        />
                                        <p className="text-[0.9375rem] leading-normal text-ink-soft">
                                            <label
                                                htmlFor="terms"
                                                className="cursor-pointer"
                                            >
                                                I agree to the
                                            </label>{' '}
                                            {terms ? (
                                                <button
                                                    ref={termsButton}
                                                    type="button"
                                                    className={textLinkClass}
                                                    onClick={() =>
                                                        setTermsOpen(true)
                                                    }
                                                >
                                                    Terms & Conditions
                                                </button>
                                            ) : (
                                                'Terms & Conditions'
                                            )}
                                        </p>
                                    </div>
                                    <FieldError
                                        id="terms-error"
                                        message={errors.terms}
                                    />
                                </div>
                                <div className="flex items-start gap-3">
                                    <input
                                        type="checkbox"
                                        id="marketing_emails"
                                        name="marketing_emails"
                                        value="1"
                                        className="tick-box mt-0.5"
                                    />
                                    <label
                                        htmlFor="marketing_emails"
                                        className="cursor-pointer text-[0.9375rem] leading-normal text-ink-soft"
                                    >
                                        Email me about new updates (optional)
                                    </label>
                                </div>
                            </div>
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                Sign up
                            </button>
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
            {terms && (
                <TermsDialog
                    terms={terms}
                    open={termsOpen}
                    onOpenChange={setTermsOpen}
                    returnFocusTo={termsButton}
                    onAgree={() => {
                        setAgreed(true);
                        setTermsOpen(false);
                    }}
                />
            )}
        </>
    );
}

/**
 * The Terms in a dialog over the form, so reading them keeps what was typed.
 * "I agree" ticks the box; closing leaves it as it was.
 */
function TermsDialog({
    terms,
    open,
    onOpenChange,
    returnFocusTo,
    onAgree,
}: {
    terms: Terms;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    returnFocusTo: RefObject<HTMLButtonElement | null>;
    onAgree: () => void;
}) {
    const { intro, sections } = parseLegal(terms.body);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    // Opened from state, so the dialog cannot find its opener.
                    event.preventDefault();
                    returnFocusTo.current?.focus();
                }}
                className="light flex max-h-[min(44rem,90svh)] flex-col gap-0 rounded-md border-line bg-paper p-0 text-ink sm:max-w-2xl"
            >
                <div className="border-b border-line px-6 pt-6 pr-12 pb-4">
                    <DialogTitle className="font-display text-2xl font-light">
                        {terms.title}
                    </DialogTitle>
                    {terms.updated_at && (
                        <DialogDescription className="mt-1.5 text-[0.9375rem] text-ink-soft">
                            Last updated {terms.updated_at}
                        </DialogDescription>
                    )}
                </div>
                <div
                    className="flex flex-col gap-6 overflow-y-auto px-6 py-5"
                    tabIndex={0}
                    role="region"
                    aria-label={terms.title}
                >
                    {intro.map((block, index) => (
                        <LegalBlockView
                            key={index}
                            block={block}
                            className="text-[1.0625rem] leading-relaxed text-pretty text-ink-soft"
                        />
                    ))}
                    {sections.map((section) => (
                        <section
                            key={section.title}
                            className="flex flex-col gap-3"
                        >
                            <h3 className="font-display text-xl font-light">
                                {section.title}
                            </h3>
                            {section.blocks.map((block, index) => (
                                <LegalBlockView key={index} block={block} />
                            ))}
                        </section>
                    ))}
                </div>
                <DialogFooter className="border-t border-line px-6 py-4">
                    <button
                        type="button"
                        className="inline-flex h-12 items-center justify-center rounded-md border border-ink px-6 text-base font-semibold text-ink transition-colors hover:bg-ink hover:text-paper"
                        onClick={() => onOpenChange(false)}
                    >
                        Close
                    </button>
                    <button
                        type="button"
                        className="inline-flex h-12 items-center justify-center rounded-md border border-ink bg-ink px-6 text-base font-semibold text-paper transition-opacity hover:bg-black"
                        onClick={onAgree}
                    >
                        I agree
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

Register.layout = {
    eyebrow: 'Join Regray',
    title: 'Sign up',
    description:
        'Save stones and furniture, send inquiries, and follow each one until it is delivered.',
};
