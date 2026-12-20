import { Form, Head } from '@inertiajs/react';
import {
    Field,
    errorProps,
    inputClass,
    primaryButtonClass,
} from '@/components/auth/fields';
import {
    MarketingEmailsBox,
    TermsAgreement,
} from '@/components/auth/terms-agreement';
import type { Terms } from '@/components/auth/terms-agreement';
import { Spinner } from '@/components/ui/spinner';
import finish from '@/routes/auth/google/finish';

type Props = {
    name: string;
    email: string;
    terms: Terms | null;
};

/** A visitor new from Google checks their name, gives a phone number and agrees to the Terms. */
export default function GoogleFinish({ name, email, terms }: Props) {
    return (
        <>
            <Head title="Finish signing up" />
            <div className="flex flex-col gap-7">
                <div className="flex flex-col gap-1.5 border-y border-line py-5">
                    <span className="text-[0.9375rem] font-semibold text-ink-soft">
                        Signing up with Google as
                    </span>
                    <span className="text-lg break-all">{email}</span>
                </div>
                <Form
                    {...finish.store.form()}
                    noValidate
                    disableWhileProcessing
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
                                    defaultValue={name}
                                    className={inputClass}
                                    {...errorProps('name', errors.name)}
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
                            <div className="flex flex-col gap-3.5">
                                <TermsAgreement
                                    terms={terms}
                                    error={errors.terms}
                                />
                                <MarketingEmailsBox />
                            </div>
                            <button
                                type="submit"
                                className={primaryButtonClass}
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Create account
                            </button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

GoogleFinish.layout = {
    eyebrow: 'Join Regray',
    title: 'Finish signing up',
    description:
        'Google has told us who you are. Check your name, add your phone number and agree to the terms to create your account.',
};
