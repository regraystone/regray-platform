import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import {
    FieldError,
    errorProps,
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
import { parseLegal } from '@/lib/legal-markdown';

/** The Terms in force, as LegalPresenter sends them. */
export type Terms = {
    id: number;
    title: string;
    version: number;
    updated_at: string | null;
    body: string;
    changes: string | null;
};

/**
 * "I agree to the Terms & Conditions", sent as `terms`. The Terms open in a
 * dialog over the form, so reading them keeps what was typed, and its
 * "I agree" ticks the box.
 */
export function TermsAgreement({
    terms,
    error,
    dated = false,
}: {
    terms: Terms | null;
    error?: string;
    /** Name the version: "… Terms & Conditions of 16 December 2026". */
    dated?: boolean;
}) {
    const [agreed, setAgreed] = useState(false);
    const [open, setOpen] = useState(false);
    const opener = useRef<HTMLButtonElement>(null);

    return (
        <div>
            <div className="flex items-start gap-3">
                <input
                    type="checkbox"
                    id="terms"
                    name="terms"
                    value="1"
                    required
                    checked={agreed}
                    onChange={(event) => setAgreed(event.target.checked)}
                    className="tick-box mt-0.5"
                    {...errorProps('terms', error)}
                />
                <p className="text-[0.9375rem] leading-normal text-ink-soft">
                    <label htmlFor="terms" className="cursor-pointer">
                        I agree to the
                    </label>{' '}
                    {terms ? (
                        <button
                            ref={opener}
                            type="button"
                            className={textLinkClass}
                            onClick={() => setOpen(true)}
                        >
                            Terms & Conditions
                        </button>
                    ) : (
                        'Terms & Conditions'
                    )}
                    {dated && terms?.updated_at && ` of ${terms.updated_at}`}
                </p>
            </div>
            <FieldError id="terms-error" message={error} />
            {terms && (
                <TermsDialog
                    terms={terms}
                    open={open}
                    onOpenChange={setOpen}
                    returnFocusTo={opener}
                    onAgree={() => {
                        setAgreed(true);
                        setOpen(false);
                    }}
                />
            )}
        </div>
    );
}

/** "Email me about new updates (optional)", sent as `marketing_emails`. */
export function MarketingEmailsBox() {
    return (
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
    );
}

/** The Terms in a dialog. "I agree" ticks the box; closing leaves it as it was. */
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
