import { Form, Head, Link, setLayoutProps } from '@inertiajs/react';
import { primaryButtonClass, textLinkClass } from '@/components/auth/fields';
import { TermsAgreement } from '@/components/auth/terms-agreement';
import type { Terms } from '@/components/auth/terms-agreement';
import { LegalBlockView } from '@/components/public/legal-body';
import { Spinner } from '@/components/ui/spinner';
import { parseLegal } from '@/lib/legal-markdown';
import { logout } from '@/routes';
import legal from '@/routes/legal';
import update from '@/routes/terms/update';

/**
 * A signed-in user agrees to the Terms in force: what changed for someone who
 * agreed to an older version, or the Terms themselves for someone who never
 * agreed (an account moved over from the old site).
 */
export default function TermsUpdate({
    terms,
    agreedBefore,
}: {
    terms: Terms;
    agreedBefore: boolean;
}) {
    const changes =
        agreedBefore && terms.changes ? parseLegal(terms.changes).intro : [];

    setLayoutProps(
        agreedBefore
            ? {
                  eyebrow: 'Updated terms',
                  title: 'We updated our Terms & Conditions',
                  description:
                      'Please read what changed and agree to keep using your account. Nothing you have already approved changes.',
              }
            : {
                  eyebrow: 'Terms & Conditions',
                  title: 'Agree to our Terms & Conditions',
                  description:
                      'Please read our Terms & Conditions and agree to keep using your account.',
              },
    );

    return (
        <>
            <Head title="Terms & Conditions" />
            <div className="flex flex-col gap-7">
                {changes.length > 0 && (
                    <div className="flex flex-col gap-3 border-y border-line py-5 text-ink-soft">
                        {changes.map((block, index) => (
                            <LegalBlockView key={index} block={block} />
                        ))}
                    </div>
                )}
                <Form
                    {...update.store.form()}
                    noValidate
                    className="flex flex-col gap-7"
                >
                    {({ processing, errors }) => (
                        <>
                            <TermsAgreement
                                terms={terms}
                                error={errors.terms}
                                dated
                            />
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Agree and continue
                            </button>
                        </>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    <Link href={legal.terms()} className={textLinkClass}>
                        Read the full Terms
                    </Link>{' '}
                    · Not now?{' '}
                    <Link href={logout()} as="button" className={textLinkClass}>
                        Log out
                    </Link>
                </p>
            </div>
        </>
    );
}
