import type { ComponentProps, ReactNode } from 'react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

/** An underlined field of the sign-in screens. */
export const inputClass =
    'mt-2.5 h-12 w-full rounded-none border-0 border-b border-field-line bg-transparent px-0 text-[1.0625rem] text-ink outline-none transition-colors placeholder:text-ink-faint focus:border-ink read-only:border-line read-only:text-ink-muted aria-invalid:border-ink [&:-webkit-autofill]:shadow-[inset_0_0_0_40px_var(--paper)]';

export const primaryButtonClass =
    'inline-flex h-14 w-full items-center justify-center gap-2 rounded-md border border-ink bg-ink px-5 py-3 text-base font-semibold text-paper transition-opacity hover:bg-black focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60';

export const outlineButtonClass =
    'inline-flex h-14 w-full items-center justify-center gap-3 rounded-md border border-ink bg-transparent px-5 py-3 text-base font-semibold text-ink transition-colors hover:bg-ink hover:text-paper focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60';

/** A link inside a sentence, such as "Sign up". */
export const textLinkClass =
    'cursor-pointer border-b border-ink text-ink transition-colors hover:border-ink-muted hover:text-ink-muted';

/** A quieter link beside a label, such as "Forgot password?". */
export const quietLinkClass =
    'border-b border-field-line text-[0.9375rem] text-ink-soft transition-colors hover:text-ink';

export function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} className="mt-2 text-[0.9375rem] text-[#b42318]">
            {message}
        </p>
    ) : null;
}

/** A label, an optional link on its right, the field and its error. */
export function Field({
    id,
    label,
    aside,
    error,
    children,
}: {
    id: string;
    label: string;
    aside?: ReactNode;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div>
            <div className="flex items-baseline justify-between gap-3">
                <label
                    htmlFor={id}
                    className="block text-[0.9375rem] font-semibold text-ink"
                >
                    {label}
                </label>
                {aside}
            </div>
            {children}
            <FieldError id={`${id}-error`} message={error} />
        </div>
    );
}

/** The props that tie a field to its error message. */
export function errorProps(id: string, error?: string) {
    return error
        ? { 'aria-invalid': true, 'aria-describedby': `${id}-error` }
        : {};
}

/** A password field with a Show / Hide button. */
export function PasswordField({
    className,
    ...props
}: Omit<ComponentProps<'input'>, 'type'>) {
    const [shown, setShown] = useState(false);

    return (
        <div className="relative">
            <input
                type={shown ? 'text' : 'password'}
                className={cn(inputClass, 'pr-14', className)}
                {...props}
            />
            <button
                type="button"
                aria-label="Show password"
                aria-pressed={shown}
                onClick={() => setShown((value) => !value)}
                className="absolute right-0 bottom-0 h-12 min-w-11 cursor-pointer text-right text-[0.9375rem] font-medium text-ink-soft transition-colors hover:text-ink focus-visible:text-ink"
            >
                {shown ? 'Hide' : 'Show'}
            </button>
        </div>
    );
}

/** The password rule, which turns dark once the password meets it. */
export function PasswordHint({ password }: { password: string }) {
    const met =
        password.length >= 12 &&
        /[a-z]/.test(password) &&
        /[A-Z]/.test(password) &&
        /\d/.test(password) &&
        /[^A-Za-z0-9]/.test(password);

    return (
        <p
            aria-live="polite"
            className={cn(
                'text-[0.8125rem] transition-colors',
                met ? 'text-ink' : 'text-ink-muted',
            )}
        >
            {met
                ? 'This password meets the rule.'
                : 'Use 12+ characters, mixed case, a number and a symbol.'}
        </p>
    );
}

/** A notice from the server, such as "We sent you a link". */
export function StatusMessage({ children }: { children?: ReactNode }) {
    return children ? (
        <p
            role="status"
            className="border-l-2 border-ink bg-line/40 px-4 py-3 text-[0.9375rem] text-ink"
        >
            {children}
        </p>
    ) : null;
}

/** "or", between the main button and Continue with Google. */
export function OrSeparator() {
    return (
        <div
            role="separator"
            className="flex items-center gap-4 text-[0.9375rem] text-ink-muted"
        >
            <span aria-hidden className="h-px flex-1 bg-line" />
            or
            <span aria-hidden className="h-px flex-1 bg-line" />
        </div>
    );
}

/** An error from the server that is not about one field, such as a failed Google sign-in. */
export function ErrorMessage({ children }: { children?: ReactNode }) {
    return children ? (
        <p
            role="alert"
            className="border-l-2 border-[#b42318] bg-[#b42318]/8 px-4 py-3 text-[0.9375rem] text-[#7a1a12]"
        >
            {children}
        </p>
    ) : null;
}

/**
 * Continue with Google. A plain link, not an Inertia one: the browser must
 * leave the site for Google's page.
 */
export function GoogleButton({ href }: { href: string }) {
    return (
        <a href={href} className={outlineButtonClass}>
            <svg className="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden>
                <path
                    d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
                    fill="#4285F4"
                />
                <path
                    d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                    fill="#34A853"
                />
                <path
                    d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"
                    fill="#FBBC05"
                />
                <path
                    d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"
                    fill="#EA4335"
                />
            </svg>
            Continue with Google
        </a>
    );
}
